import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/offline_data/model/model_offline.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance.dart';

enum JobState { waiting, running, done, failed }

/// Ukuran berkas yang mudah dibaca ("1,2 MB").
String formatBytes(int bytes) {
  if (bytes < 1024 * 1024) return '${(bytes / 1024).ceil()} KB';
  final mb = bytes / (1024 * 1024);
  return '${mb >= 100 ? mb.round() : mb.toStringAsFixed(1).replaceAll('.', ',')} MB';
}

/// Download data (canvas SyncSelect, SyncLargeConfirm, SyncProgress), dari API asli (InformanceApi.instance).
/// Aturan Informance `SyncronizeController`: semua lokasi akses user (tidak ada pilihan lokasi), Employees dan
/// Job history selalu ikut, pilihan diingat, opsi Reload, konfirmasi di atas 300 MB, pesan "tidak ada data baru",
/// foto gagal kalau paketnya gagal, "Last download" hanya diperbarui kalau semua berhasil. Proses tidak bisa dihentikan.
class ControllerDownload extends GetxController {
  static const largeBytes = 300 * 1024 * 1024;

  /// Pilihan awal: semua data, tanpa foto (foto besar, sebaiknya lewat Wi-Fi).
  static final defaultParts = {for (final p in SyncPart.values) if (!p.photos) p};

  InformanceStore get store => InformanceStore.to;

  final loading = true.obs;
  final sizes = <SyncPart, SyncSize>{}.obs;
  late final parts = <SyncPart>{...(store.downloadParts ?? defaultParts), for (final p in SyncPart.values) if (p.always) p}.obs;
  final reload = false.obs;

  final running = false.obs;
  final state = <SyncPart, JobState>{}.obs;
  final progress = <SyncPart, double>{}.obs;

  /// Alasan gagal per paket (pesan server atau koneksi), tampil di baris paketnya.
  final errors = <SyncPart, String>{}.obs;

  @override
  void onInit() {
    prepare();
    super.onInit();
  }

  Future<void> prepare() async {
    loading.value = true;
    await loadSizes();
    loading.value = false;
  }

  Future<void> loadSizes() async {
    try {
      sizes.value = await InformanceApi.instance.sizes(reload: reload.value);
    } catch (e) {
      sizes.value = {};
      CustomToast.error("Can't check the download size: @e".trWith({'e': '$e'}));
    }
  }

  int bytesOf(SyncPart p) => sizes[p]?.bytes ?? 0;

  /// "1,2 MB", "86 photos", atau "Nothing new" kalau server tidak punya data baru untuk paket ini.
  String sizeLabel(SyncPart p) {
    final s = sizes[p];
    if (s == null) return '';
    if (s.bytes == 0 && (s.photos ?? 0) == 0) return 'Nothing new'.tr;
    return p.photos && s.photos != null ? '@n photos'.trWith({'n': '${s.photos}'}) : formatBytes(s.bytes);
  }

  int get total => parts.fold(0, (a, p) => a + bytesOf(p));

  void toggle(SyncPart p) {
    if (p.always) return;
    parts.contains(p) ? parts.remove(p) : parts.add(p);
    store.saveDownloadParts(parts);
  }

  bool get allSelected => parts.length == SyncPart.values.length;

  void toggleAll() {
    if (allSelected) {
      parts.removeWhere((p) => !p.always);
    } else {
      parts.addAll(SyncPart.values);
    }
    store.saveDownloadParts(parts);
  }

  void setReload(bool v) {
    reload.value = v;
    loadSizes();
  }

  /// Cek pilihan; konfirmasi kalau besar. True = boleh mulai.
  Future<bool> confirmStart() async {
    if (parts.isEmpty) {
      CustomToast.warning('Choose the data to download'.tr);
      return false;
    }
    if (total == 0) {
      CustomToast.info('Nothing new to download'.tr);
      return false;
    }
    if (total > largeBytes) {
      return ConfirmDialog.show(
        title: 'Download @value?'.trWith({'value': formatBytes(total)}),
        message: 'This is more than 300 MB. Use Wi-Fi and keep the app open until it finishes.'.tr,
        confirmText: 'Download'.tr,
        icon: Icons.download_rounded,
      );
    }
    return true;
  }

  double get overall {
    final list = state.keys.toList();
    if (list.isEmpty) return 0;
    final weight = list.fold<int>(0, (a, p) => a + bytesOf(p));
    if (weight == 0) return list.fold(0.0, (a, p) => a + (progress[p] ?? 0)) / list.length;
    return list.fold(0.0, (a, p) => a + (progress[p] ?? 0) * bytesOf(p)) / weight;
  }

  bool get hasFailed => state.values.contains(JobState.failed);

  /// Unduh semua yang dipilih, atau hanya yang gagal ([retry], Informance "Try Again").
  Future<void> run({bool retry = false}) async {
    running.value = true;
    final list = retry ? state.keys.where((p) => state[p] == JobState.failed).toList() : SyncPart.values.where(parts.contains).toList();
    if (!retry) {
      state.value = {for (final p in list) p: JobState.waiting};
      progress.value = {for (final p in list) p: 0.0};
      errors.clear();
    }
    for (final p in list) {
      // Foto tanpa paketnya tidak bisa dipasangkan (Informance: Images gagal kalau Employees gagal).
      // RxMap meng-cast kunci ke SyncPart, jadi null tidak boleh dipakai sebagai kunci.
      final needs = p.needs;
      if (needs != null && state[needs] == JobState.failed) {
        state[p] = JobState.failed;
        errors[p] = '@value failed'.trWith({'value': needs.label});
        continue;
      }
      errors.remove(p);
      state[p] = JobState.running;
      progress[p] = 0;
      try {
        final d = await InformanceApi.instance.download(p, reload: reload.value, onProgress: (v) => progress[p] = v);
        await store.applyDownload(p, d);
        state[p] = JobState.done;
      } catch (e) {
        state[p] = JobState.failed;
        errors[p] = '$e';
      }
    }
    running.value = false;
    final failed = state.values.where((s) => s == JobState.failed).length;
    if (failed > 0) {
      CustomToast.error('@failed part@value failed. Tap Try again.'.trWith({'failed': '$failed', 'value': failed == 1 ? '' : 's'}));
    } else {
      await store.finishDownload();
      CustomToast.success('Download complete'.tr);
    }
  }
}

/// Upload (canvas SyncCenter, UploadProgress). Hanya saat user menekan Upload now; tidak ada upload otomatis.
/// Yang ditolak server tetap di HP, alasannya tampil sebagai pesan. Tanpa sinyal, antrean tetap di HP.
class ControllerUpload extends GetxController {
  InformanceStore get store => InformanceStore.to;

  final running = false.obs;
  final done = 0.obs;
  final total = 0.obs;
  final state = <PendingType, JobState>{}.obs;

  Future<void> run() async {
    // Upload hanya di Online mode (keputusan 2026-10-12); di Offline mode simpanan tetap di HP.
    if (!store.onlineMode.value) {
      CustomToast.info('Turn on Online mode in Profile to upload'.tr);
      return;
    }
    // Entri milik user lain (sesinya berakhir) tidak boleh terkirim dengan login user ini.
    if (!store.ownsQueue) return;
    final queue = store.pending.toList();
    if (queue.isEmpty) {
      CustomToast.info('Everything is uploaded'.tr);
      return;
    }
    running.value = true;
    done.value = 0;
    total.value = queue.length;
    state.value = {for (final t in queue.map((p) => p.type).toSet()) t: JobState.waiting};
    final errors = <String>[];
    var offline = false;
    for (final p in queue) {
      state[p.type] = JobState.running;
      String? error;
      try {
        error = await InformanceApi.instance.upload(p, store.payloadOf(p));
      } catch (_) {
        offline = true;
        state[p.type] = JobState.failed;
        break;
      }
      if (error == null) {
        await store.markUploaded(p);
      } else {
        await store.markFailed(p, error);
        errors.add('${p.label}: $error');
        state[p.type] = JobState.failed;
      }
      done.value++;
      if (state[p.type] != JobState.failed && !queue.skip(done.value).any((x) => x.type == p.type)) state[p.type] = JobState.done;
    }
    running.value = false;
    if (done.value > 0) await store.finishUpload();
    if (offline) {
      CustomToast.warning('No signal. @pendingCount entr@value on this phone.'.trWith({'pendingCount': '${store.pendingCount}', 'value': store.pendingCount == 1 ? 'y stays' : 'ies stay'}));
    } else if (errors.isNotEmpty) {
      for (final e in errors) {
        CustomToast.error('Upload failed: @e. The entry stays in Upload.'.trWith({'e': e}));
      }
    } else {
      CustomToast.success('Everything is uploaded'.tr);
    }
  }
}
