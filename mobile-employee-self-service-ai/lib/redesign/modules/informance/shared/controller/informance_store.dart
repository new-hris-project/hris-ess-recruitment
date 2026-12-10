import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:math';

import 'package:flutter/foundation.dart' show listEquals;
import 'package:get/get.dart';
import 'package:hive_flutter/hive_flutter.dart';
import 'package:mobile_employee_self_service/redesign/helper/session.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/face_card/model/model_face_card.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/offline_data/model/model_offline.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_online.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/model/model_informance.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance.dart';

/// Penyimpanan di HP: kunci–nilai untuk info umum (pemilik, antrean upload, waktu download) plus satu tabel per
/// jenis data. Hive di aplikasi, memori di test.
abstract class InformanceKeyValue {
  /// Tabel data hasil download (Informance: satu box Hive per jenis data).
  static const tables = ['employees', 'employee_photos', 'programs', 'targets', 'entries', 'entry_photos'];

  dynamic get(String key);
  Future<void> put(String key, dynamic value);

  /// Hapus semuanya, termasuk semua tabel.
  Future<void> clear();
  InformanceTable table(String name);
}

/// Satu record per kunci (NIK atau ID), jadi menyimpan satu entri tidak menulis ulang yang lain.
/// Urutan record sama dengan urutan dari server.
abstract class InformanceTable {
  /// Semua record, urut seperti saat ditulis.
  Map<String, dynamic> all();
  dynamic get(String key);
  Future<void> putAll(Map<String, dynamic> values);
  Future<void> deleteAll(Iterable<String> keys);

  /// Ganti seluruh isi tabel dengan [values], dalam urutan itu.
  Future<void> replaceAll(Map<String, dynamic> values);
}

class HiveInformanceKeyValue implements InformanceKeyValue {
  static const boxName = 'informance';
  Box get _box => Hive.box(boxName);

  static Future<void> open() async {
    for (final name in [boxName, for (final t in InformanceKeyValue.tables) HiveInformanceTable.boxOf(t)]) {
      if (!Hive.isBoxOpen(name)) await Hive.openBox(name);
    }
    await _moveOldLists();
  }

  /// Versi sebelumnya menyimpan setiap jenis data sebagai satu list besar di box `informance`.
  /// Dipindah sekali ke tabelnya; foto tetap di dalam record sampai simpanan berikutnya memisahkannya.
  static Future<void> _moveOldLists() async {
    final box = Hive.box(boxName);
    const idOf = {'employees': 'nik', 'programs': 'id', 'targets': 'id', 'entries': 'id'};
    for (final MapEntry(key: name, value: id) in idOf.entries) {
      final old = box.get(name);
      if (old is! List) continue;
      await HiveInformanceTable(name).replaceAll({
        for (final r in old)
          if (r is Map && r[id] != null) '${r[id]}': r,
      });
      await box.delete(name);
    }
  }

  @override
  dynamic get(String key) => _box.get(key);
  @override
  Future<void> put(String key, dynamic value) => _box.put(key, value);
  @override
  Future<void> clear() async {
    await _box.clear();
    for (final t in InformanceKeyValue.tables) {
      await Hive.box(HiveInformanceTable.boxOf(t)).clear();
    }
  }

  @override
  InformanceTable table(String name) => HiveInformanceTable(name);
}

/// Box Hive `inf_<name>`. Hive mengurutkan kunci, jadi urutan asli disimpan di kunci [_order].
class HiveInformanceTable implements InformanceTable {
  HiveInformanceTable(this.name);
  final String name;

  static String boxOf(String name) => 'inf_$name';
  static const _order = '__order';

  Box get _box => Hive.box(boxOf(name));
  List<String> get _keys => [for (final k in _box.get(_order) as List? ?? const []) '$k'];

  @override
  Map<String, dynamic> all() {
    final order = _keys;
    final listed = order.toSet();
    return {
      for (final k in order)
        if (_box.containsKey(k)) k: _box.get(k),
      for (final k in _box.keys)
        if (k != _order && !listed.contains('$k')) '$k': _box.get(k),
    };
  }

  @override
  dynamic get(String key) => _box.get(key);

  @override
  Future<void> putAll(Map<String, dynamic> values) {
    final order = _keys;
    final known = order.toSet();
    return _box.putAll({...values, _order: [...order, ...values.keys.where((k) => !known.contains(k))]});
  }

  @override
  Future<void> deleteAll(Iterable<String> keys) async {
    final gone = keys.toSet();
    await _box.deleteAll(gone);
    await _box.put(_order, _keys.where((k) => !gone.contains(k)).toList());
  }

  @override
  Future<void> replaceAll(Map<String, dynamic> values) async {
    await _box.clear();
    await _box.putAll({...values, _order: values.keys.toList()});
  }
}

class MemoryInformanceKeyValue implements InformanceKeyValue {
  final _m = <String, dynamic>{};
  final _tables = <String, MemoryInformanceTable>{};
  @override
  dynamic get(String key) => _m[key];
  @override
  Future<void> put(String key, dynamic value) async => _m[key] = value;
  @override
  Future<void> clear() async {
    _m.clear();
    _tables.clear();
  }

  @override
  InformanceTable table(String name) => _tables[name] ??= MemoryInformanceTable();
}

class MemoryInformanceTable implements InformanceTable {
  final _m = <String, dynamic>{};
  @override
  Map<String, dynamic> all() => Map.of(_m);
  @override
  dynamic get(String key) => _m[key];
  @override
  Future<void> putAll(Map<String, dynamic> values) async => _m.addAll(values);
  @override
  Future<void> deleteAll(Iterable<String> keys) async => keys.toList().forEach(_m.remove);
  @override
  Future<void> replaceAll(Map<String, dynamic> values) async => _m
    ..clear()
    ..addAll(values);
}

/// Hasil menyimpan satu perubahan (Informance: "Data berhasil disimpan ke server", "Gagal simpan ke server,
/// data di simpan di local", "Sukses Save ke Local").
/// [serverRejected]: server menolak (alasannya di [InformanceStore.lastRejection]); simpanan tetap di Upload.
enum SaveResult { server, serverFailed, serverRejected, local }

/// Data Informance yang ada di HP + antrean upload.
/// Online mode (Profile): simpanan langsung dikirim ke server, kalau gagal tetap di HP.
/// Offline mode: simpanan tetap di HP sampai user menekan Upload. Tidak ada upload otomatis.
class InformanceStore extends GetxController {
  InformanceStore({InformanceKeyValue? kv}) : kv = kv ?? HiveInformanceKeyValue();

  static InformanceStore get to => Get.isRegistered<InformanceStore>() ? Get.find<InformanceStore>() : Get.put(InformanceStore(), permanent: true);

  final InformanceKeyValue kv;

  final employees = <InfEmployee>[].obs;
  final programs = <InfProgram>[].obs;
  final targets = <InfTarget>[].obs;
  final entries = <InfEntry>[].obs;
  final pending = <PendingItem>[].obs;
  final downloaded = <String>[].obs;
  final lastDownload = Rxn<DateTime>();
  final lastUpload = Rxn<DateTime>();
  /// Bawaan menyala (pengguna 10-12-2026): My Task IDP/Talent langsung dari server tanpa Download.
  /// Mati hanya kalau user sendiri mematikannya di Profile.
  final onlineMode = true.obs;

  /// Data IDP/Talent baru ada setelah Download: hanya benar di Offline mode yang belum pernah mengunduh.
  /// Dipakai pesan kosong agar tidak menyuruh Download di Online mode atau setelah unduhan.
  bool get needsDownload => !onlineMode.value && lastDownload.value == null;

  /// Antrean upload yang tidak bisa dibaca versi ini (dari versi lama, mis. catatan PDR/memo/inspeksi).
  /// Tidak dibuang diam-diam: tetap di HP sampai user menghapusnya di layar Upload.
  final unreadablePending = <Map>[].obs;

  /// Alasan penolakan server pada simpanan Online mode terakhir.
  String? lastRejection;

  String get me => Session.user?.nik ?? 'me';
  String get myName => Session.user?.nama ?? 'You'.tr;
  String? get myPosition => Session.user?.namaJabatan;

  @override
  void onInit() {
    _load();
    final user = Session.user;
    if (user?.nik != null) bindUser(user!.nik!, user.nama ?? 'You'.tr);
    super.onInit();
  }

  // ---- pemilik data ----
  // Data di HP selalu milik satu user (owner). Log out tidak menghapusnya (Informance), jadi entri yang belum
  // terupload tetap aman sampai pemiliknya login lagi dan mengupload. Owner hanya diganti saat login.

  /// NIK dan nama user pemilik data di HP, atau null kalau HP masih kosong.
  String? get owner => kv.get('owner') as String?;
  String get ownerName => (kv.get('owner_name') as String?) ?? owner ?? '';

  /// Antrean boleh diupload hanya oleh pemiliknya (tanpa owner: test / HP kosong).
  bool get ownsQueue => owner == null || owner == me;

  /// User [nik] login, tapi masih ada entri user lain yang belum terupload.
  bool waitingFromOther(String nik) => owner != null && owner != nik && (pending.isNotEmpty || unreadablePending.isNotEmpty);

  /// Dipanggil saat login (dan saat aplikasi dibuka dengan sesi aktif). Ganti user → data user lama dihapus;
  /// layar login sudah meminta konfirmasi kalau ada entri yang belum terupload.
  Future<void> bindUser(String nik, String name) async {
    if (owner != null && owner != nik) await kv.clear();
    if (owner != nik) InformanceOnline.to.clear();
    await kv.put('owner', nik);
    await kv.put('owner_name', name);
    _load();
  }

  // ---- simpan / baca ----

  /// Data dari versi lama (catatan PDR/memo/inspeksi) dilewati, bukan membuat aplikasi gagal dibuka.
  /// Yang dilewati dikumpulkan di [skipped] kalau diberikan.
  List<T> _read<T>(String key, T Function(Map<String, dynamic>) f, {List<Map>? skipped}) {
    final out = <T>[];
    for (final e in kv.get(key) as List? ?? const []) {
      try {
        out.add(f(Map<String, dynamic>.from(e as Map)));
      } catch (_) {
        if (e is Map) skipped?.add(e);
      }
    }
    return out;
  }

  /// Tanggal yang disimpan, atau null kalau belum ada. Nilai kosong tidak di-parse: DateTime.tryParse melempar
  /// FormatException di dalamnya (lalu menangkapnya), sehingga debugger berhenti di sini setiap start.
  DateTime? _date(String key) {
    final v = kv.get(key);
    return v is String && v.isNotEmpty ? DateTime.tryParse(v) : null;
  }

  List<String> _readStrings(String key) => (kv.get(key) as List? ?? []).map((e) => e.toString()).toList();

  /// Record tabel [name], dengan [photos] (tabel foto) digabung ke field [photoField]. Record rusak dilewati.
  List<T> _readTable<T>(String name, T Function(Map<String, dynamic>) f, {String? photos, String? photoField}) {
    final pics = photos == null ? const <String, dynamic>{} : kv.table(photos).all();
    final out = <T>[];
    for (final MapEntry(:key, :value) in kv.table(name).all().entries) {
      try {
        final j = Map<String, dynamic>.from(value as Map);
        if (photoField != null && pics[key] != null) j[photoField] = pics[key];
        out.add(f(j));
      } catch (_) {}
    }
    return out;
  }

  void _load() {
    employees.value = _readTable('employees', InfEmployee.fromJson, photos: 'employee_photos', photoField: 'photo');
    programs.value = _readTable('programs', InfProgram.fromJson);
    targets.value = _readTable('targets', InfTarget.fromJson);
    entries.value = _readTable('entries', InfEntry.fromJson, photos: 'entry_photos', photoField: 'photos');
    final skipped = <Map>[];
    pending.value = _read('pending', PendingItem.fromJson, skipped: skipped);
    unreadablePending.value = skipped;
    downloaded.value = _readStrings('downloaded');
    lastDownload.value = _date('last_download');
    lastUpload.value = _date('last_upload');
    onlineMode.value = kv.get('online_mode') != false;
  }

  /// Tulis ulang seluruh jenis data (setelah download). Foto hanya ditulis kalau berubah, karena paling besar.
  Future<void> _save(String key) => switch (key) {
        'employees' => _saveAll('employees', {for (final x in employees) x.nik: x.toJson()}, photos: 'employee_photos', photoField: 'photo'),
        'programs' => _saveAll('programs', {for (final x in programs) x.id: x.toJson()}),
        'targets' => _saveAll('targets', {for (final x in targets) x.id: x.toJson()}),
        'entries' => _saveAll('entries', {for (final x in entries) x.id: x.toJson()}, photos: 'entry_photos', photoField: 'photos'),
        'pending' => kv.put('pending', [for (final x in pending) x.toJson(), ...unreadablePending]),
        'downloaded' => kv.put('downloaded', downloaded.toList()),
        _ => throw ArgumentError(key),
      };

  Future<void> _saveAll(String name, Map<String, Map<String, dynamic>> records, {String? photos, String? photoField}) async {
    if (photos != null) {
      final table = kv.table(photos);
      final now = table.all();
      final next = <String, Object>{};
      for (final MapEntry(:key, :value) in records.entries) {
        final pic = value.remove(photoField);
        if (_hasPhoto(pic)) next[key] = pic!;
      }
      final gone = now.keys.where((k) => !next.containsKey(k)).toList();
      final changed = {for (final MapEntry(:key, :value) in next.entries) if (!_same(now[key], value)) key: value};
      if (gone.isNotEmpty) await table.deleteAll(gone);
      if (changed.isNotEmpty) await table.putAll(changed);
    }
    await kv.table(name).replaceAll(records);
  }

  /// Simpan satu record (simpanan di HP). Foto ikut ditulis hanya saat [withPhotos].
  Future<void> _saveOne(String name, String id, Map<String, dynamic> record, {String? photos, String? photoField, bool withPhotos = false}) async {
    if (photos != null) {
      final pic = record.remove(photoField);
      if (withPhotos && _hasPhoto(pic)) await kv.table(photos).putAll({id: pic});
    }
    await kv.table(name).putAll({id: record});
  }

  static bool _hasPhoto(Object? v) => (v is String && v.isNotEmpty) || (v is List && v.isNotEmpty);

  static bool _same(Object? a, Object? b) => a is List && b is List ? listEquals(a, b) : a == b;

  Future<void> setOnlineMode(bool on) async {
    // Data online tidak disimpan: dimatikan lalu dinyalakan lagi = dimuat ulang dari server.
    if (!on) InformanceOnline.to.clear();
    onlineMode.value = on;
    await kv.put('online_mode', on);
  }

  /// Simpan hasil unduhan satu paket. Data yang masih menunggu upload tidak ditimpa.
  Future<void> applyDownload(SyncPart part, InformanceDownload d) async {
    final keepEntries = {for (final p in pending) if (p.action != 'rating') p.refId};
    final keepRatings = {for (final p in pending) if (p.action == 'rating') p.refId};
    if (d.employees != null) {
      employees.value = d.employees!;
      await _save('employees');
    }
    if (d.programs != null) {
      final kind = d.programs!.isEmpty ? null : d.programs!.first.kind;
      // Penilaian yang belum terkirim tetap ada di program versi baru.
      final localRatings = {
        for (final p in programs)
          for (final r in p.ratings)
            if (keepRatings.contains(r.id)) r.id: (p.id, r)
      };
      final fresh = [
        for (final p in d.programs!)
          localRatings.values.where((x) => x.$1 == p.id).fold(p, (acc, x) => acc.withRating(x.$2)),
      ];
      final ids = fresh.map((p) => p.id).toSet();
      programs.value = [...programs.where((p) => p.kind != kind && !ids.contains(p.id)), ...fresh];
      await _save('programs');
    }
    if (d.targets != null) {
      final pids = d.targets!.map((t) => t.programId).toSet();
      targets.value = [...targets.where((t) => !pids.contains(t.programId)), ...d.targets!];
      await _save('targets');
    }
    if (d.entries != null) {
      // Entri program yang baru diunduh diganti; entri yang belum terkirim tetap versi HP.
      // Paket foto mengirim entri yang sudah ada (dengan foto): versi lama dengan id yang sama dibuang.
      final replaced = (d.programs ?? const <InfProgram>[]).map((p) => p.id).toSet();
      final incoming = d.entries!.map((e) => e.id).toSet();
      final local = entries.where((e) => keepEntries.contains(e.id)).toList();
      entries.value = [
        ...entries.where((e) => !replaced.contains(e.programId) && !keepEntries.contains(e.id) && !incoming.contains(e.id)),
        ...d.entries!.where((e) => !keepEntries.contains(e.id)),
        ...local,
      ];
      await _save('entries');
    }
    for (final r in (d.rows ?? const <SyncPart, List<Map>>{}).entries) {
      await kv.put('rows_${r.key.name}', r.value);
    }
    if (!downloaded.contains(part.name)) downloaded.add(part.name);
    await _save('downloaded');
  }

  /// Baris mentah paket Face Card yang sudah ada di HP (lihat [InformanceDownload.rows]).
  List<Map> rows(SyncPart part) => (kv.get('rows_${part.name}') as List? ?? const []).whereType<Map>().toList();

  /// Pilihan paket terakhir di Download data (Informance menyimpannya di user: syncronizeId). Null = belum pernah memilih.
  Set<SyncPart>? get downloadParts {
    final names = kv.get('download_parts') as List?;
    if (names == null) return null;
    return {for (final p in SyncPart.values) if (names.contains(p.name)) p};
  }

  Future<void> saveDownloadParts(Set<SyncPart> parts) => kv.put('download_parts', [for (final p in parts) p.name]);

  Future<void> finishDownload() async {
    lastDownload.value = DateTime.now();
    await kv.put('last_download', lastDownload.value!.toIso8601String());
  }

  bool has(SyncPart part) => downloaded.contains(part.name);

  // ---- antrean upload ----

  int get pendingCount => pending.length;
  int pendingOf(PendingType t) => pending.where((p) => p.type == t).length;

  /// Offline mode: simpanan tetap di HP sampai Upload.
  Future<SaveResult> _queue(PendingItem item) async {
    lastRejection = null;
    pending.add(item);
    await _save('pending');
    return SaveResult.local;
  }

  /// Online mode (Informance saveIDPActualOnline / saveIDPReviewOnline / …): langsung ke server.
  /// [show] memasang perubahan di data online (layar langsung berubah). Berhasil = selesai, tidak disimpan di HP.
  /// Gagal (ditolak atau tanpa sinyal) = [keepOnPhone] lalu masuk antrean Upload, dengan alasan kalau ada.
  Future<SaveResult> _saveOnline(PendingItem item, Map<String, dynamic> payload, {required void Function() show, required Future<void> Function() keepOnPhone}) async {
    lastRejection = null;
    show();
    String? error;
    try {
      error = await InformanceApi.instance.upload(item, payload);
      if (error == null) return SaveResult.server;
    } catch (_) {
      // Tanpa sinyal: tetap di HP, tanpa alasan.
    }
    await keepOnPhone();
    pending.add(error == null ? item : item.failed(error));
    await _save('pending');
    if (error == null) return SaveResult.serverFailed;
    lastRejection = error;
    return SaveResult.serverRejected;
  }

  PendingItem _item(PendingType type, String action, String refId, String label, {String? key}) =>
      PendingItem(id: _uid(), type: type, action: action, refId: refId, label: label, key: key);

  /// Hapus antrean yang tidak bisa dibaca versi ini (user sudah konfirmasi di layar Upload).
  Future<void> discardUnreadable() async {
    unreadablePending.clear();
    await _save('pending');
  }

  bool isPending(String refId) => pending.any((p) => p.refId == refId);

  /// Data yang dikirim untuk satu antrean (dibaca dari HP saat upload).
  Map<String, dynamic>? payloadOf(PendingItem p) {
    if (p.action == 'rating') {
      for (final prog in programs) {
        final r = prog.ratings.firstWhereOrNull((x) => x.id == p.refId);
        if (r != null) return {'program_id': prog.id, ...r.toJson()};
      }
      return null;
    }
    final e = entries.firstWhereOrNull((e) => e.id == p.refId);
    if (e == null) return null;
    // Komentar: yang disimpan saat itu (key = waktunya); antrean lama tanpa key memakai komentar terakhir.
    if (p.action == 'comment') {
      final c = e.comments.firstWhereOrNull((c) => c.time.toIso8601String() == p.key) ?? e.comments.lastOrNull;
      return {'entry_id': e.id, ...?c?.toJson()};
    }
    return e.toJson();
  }

  Future<void> markUploaded(PendingItem p) async {
    pending.removeWhere((x) => x.id == p.id);
    await _save('pending');
  }

  Future<void> markFailed(PendingItem p, String message) async {
    final i = pending.indexWhere((x) => x.id == p.id);
    if (i >= 0) pending[i] = p.failed(message);
    await _save('pending');
  }

  Future<void> finishUpload() async {
    lastUpload.value = DateTime.now();
    await kv.put('last_upload', lastUpload.value!.toIso8601String());
  }

  // ---- Face Card ----

  /// Online mode: Face Card lengkap yang sudah dimuat dari server, atau baris daftarnya selama dimuat.
  InfEmployee? employee(String nik) => onlineMode.value
      ? InformanceOnline.to.details[nik] ?? InformanceOnline.to.employees.firstWhereOrNull((e) => e.nik == nik)
      : employees.firstWhereOrNull((e) => e.nik == nik);

  /// Daftar Face Card, dicari dari nama atau jabatan (Informance filterEmployee). Offline dan online sama:
  /// tanpa diri sendiri dan tanpa yang `allow_access` false (Informance getEmpOnline / daftar offline).
  List<InfEmployee> searchEmployees(String q) {
    final s = q.trim().toLowerCase();
    return (onlineMode.value ? InformanceOnline.to.employees : employees).where((e) {
      if (e.nik == me || !e.allowAccess) return false;
      if (s.isEmpty) return true;
      return e.name.toLowerCase().contains(s) || (e.position ?? '').toLowerCase().contains(s);
    }).toList()
      ..sort((a, b) => a.name.compareTo(b.name));
  }

  // ---- sumber data My Task ----
  // Offline mode: data hasil Download di HP. Online mode: langsung dari server (InformanceOnline, hanya di memori).

  List<InfProgram> get viewPrograms => onlineMode.value ? InformanceOnline.to.programs : programs;
  List<InfTarget> get viewTargets => onlineMode.value ? InformanceOnline.to.targets : targets;
  List<InfEntry> get viewEntries => onlineMode.value ? InformanceOnline.to.entries : entries;

  /// Program orang ini (tab IDP di Face Card).
  InfProgram? programOf(String nik, ProgramKind kind) => viewPrograms.firstWhereOrNull((p) => p.kind == kind && p.menteeNik == nik);

  // ---- IDP & Talent ----

  InfProgram? program(String id) => viewPrograms.firstWhereOrNull((p) => p.id == id);
  InfTarget? target(String id) => viewTargets.firstWhereOrNull((t) => t.id == id);
  List<InfTarget> targetsOf(String programId) => viewTargets.where((t) => t.programId == programId).toList();
  List<InfEntry> entriesOf(String targetId) => viewEntries.where((e) => e.targetId == targetId).toList()..sort((a, b) => b.date.compareTo(a.date));
  List<InfEntry> entriesOfProgram(String programId) => viewEntries.where((e) => e.programId == programId).toList()..sort((a, b) => b.date.compareTo(a.date));

  /// Program saya sebagai mentee.
  InfProgram? myProgram(ProgramKind kind) => programOf(me, kind);

  /// Target yang harus saya isi: sebagai mentee (allowMentee), mentor (allowMentor), atau PIC (allowPic).
  List<InfTarget> myTasks(ProgramKind kind) => viewTargets.where((t) {
        final p = program(t.programId);
        if (p == null || p.kind != kind) return false;
        return (p.menteeNik == me && t.allowMentee) || (p.mentorNik == me && t.allowMentor) || ((t.picNik ?? p.picNik) == me && t.allowPic);
      }).toList();

  /// Saya mentor/leader, atau PIC di salah satu target program ini.
  bool isMentor(InfProgram p) => p.mentorNik == me;
  bool isPicOf(InfProgram p) => p.picNik == me || viewTargets.any((t) => t.programId == p.id && t.picNik == me);

  /// Program orang lain yang saya bimbing (mentor) atau saya PIC-i (tab My Mentee).
  List<InfProgram> mentees(ProgramKind kind) => viewPrograms.where((p) => p.kind == kind && p.menteeNik != me && (isMentor(p) || isPicOf(p))).toList();

  /// Setiap review wajib kualitas dan komentar, termasuk pemilik entri (server api-ess: review dan people_comment wajib).
  bool needsQuality(InfEntry e) => true;

  /// Entri orang lain yang boleh saya review (semua yang bisa saya lihat, selain milik sendiri).
  bool canReview(InfEntry e) => e.authorNik != me;

  /// Entri dari orang yang saya bimbing atau PIC-i (tab Mentoring).
  List<InfEntry> mentoringEntries(ProgramKind kind) {
    final ids = mentees(kind).map((p) => p.id).toSet();
    return viewEntries.where((e) => ids.contains(e.programId) && e.authorNik != me).toList()..sort((a, b) => b.date.compareTo(a.date));
  }

  /// Rentang periode berjalan untuk target ([start, end)).
  static (DateTime, DateTime)? periodRange(TargetPeriod p, DateTime now) {
    final today = DateTime(now.year, now.month, now.day);
    return switch (p) {
      TargetPeriod.daily => (today, today.add(const Duration(days: 1))),
      TargetPeriod.weekly => (today.subtract(Duration(days: today.weekday - 1)), today.add(Duration(days: 8 - today.weekday))),
      TargetPeriod.monthly => (DateTime(now.year, now.month), DateTime(now.year, now.month + 1)),
      TargetPeriod.periodic => null,
    };
  }

  /// Entri target ini di periode berjalan (periodic: entri mana pun).
  InfEntry? currentEntry(InfTarget t, {String? author, DateTime? now}) {
    final r = periodRange(t.period, now ?? DateTime.now());
    return entriesOf(t.id).firstWhereOrNull((e) => (author == null || e.authorNik == author) && (r == null || (!e.date.isBefore(r.$1) && e.date.isBefore(r.$2))));
  }

  /// Target selesai = sudah ada entri yang direview.
  bool targetDone(InfTarget t) => entriesOf(t.id).any((e) => e.reviewed);

  /// Progres satu target (Informance getProgressActual): periode yang sudah diisi dibanding periode yang sudah lewat
  /// sejak program mulai. Periodic: 100% kalau sudah ada entri.
  double targetProgress(InfTarget t, {DateTime? now}) {
    final list = entriesOf(t.id);
    if (t.period == TargetPeriod.periodic) return list.isEmpty ? 0 : 1;
    final n = now ?? DateTime.now();
    final start = DateTime.tryParse(program(t.programId)?.start ?? '') ?? DateTime(n.year);
    String key(DateTime d) => switch (t.period) {
          TargetPeriod.daily => '${d.year}-${d.month}-${d.day}',
          TargetPeriod.weekly => d.subtract(Duration(days: d.weekday - 1)).toIso8601String().substring(0, 10),
          _ => '${d.year}-${d.month}',
        };
    final elapsed = switch (t.period) {
      TargetPeriod.daily => n.difference(start).inDays + 1,
      TargetPeriod.weekly => n.difference(start).inDays ~/ 7 + 1,
      _ => monthsBetween(start, n) + 1,
    };
    if (elapsed <= 0) return 0;
    final logged = list.where((e) => !e.date.isBefore(start)).map((e) => key(e.date)).toSet().length;
    return (logged / elapsed).clamp(0, 1).toDouble();
  }

  /// Persen target selesai di program.
  double progress(String programId) {
    final ts = targetsOf(programId);
    if (ts.isEmpty) return 0;
    return ts.where(targetDone).length / ts.length;
  }

  int toReview(String programId) => entriesOfProgram(programId).where((e) => !e.reviewed && canReview(e)).length;

  /// Id data yang dibuat di HP; server memberi id sendiri saat upload.
  String newId(String prefix) => 'local-$prefix-${_uid()}';

  /// ID entri baru: UUID v4, dikirim ke server saat upload dan dipakai server apa adanya (Informance: Uuid().v4()),
  /// jadi komentar offline pada entri ini tetap menunjuk entri yang sama setelah terupload.
  static String newUuid() {
    final r = Random.secure();
    final b = List<int>.generate(16, (_) => r.nextInt(256));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    final h = b.map((x) => x.toRadixString(16).padLeft(2, '0')).join();
    return '${h.substring(0, 8)}-${h.substring(8, 12)}-${h.substring(12, 16)}-${h.substring(16, 20)}-${h.substring(20)}';
  }

  // Jam HP bisa sama untuk dua simpanan beruntun, jadi ditambah nomor urut.
  static int _seq = 0;
  static String _uid() => '${DateTime.now().microsecondsSinceEpoch}-${_seq++}';

  PendingType _entryType(String programId) => program(programId)?.kind == ProgramKind.talent ? PendingType.talent : PendingType.idp;

  /// Simpan progres baru. Entri tidak bisa diubah setelah disimpan (Informance).
  Future<SaveResult> saveEntry(InfEntry e) async {
    final item = _item(_entryType(e.programId), 'entry', e.id, '${target(e.targetId)?.title ?? 'Entry'} · ${e.authorName}');
    Future<void> keep() async {
      entries.add(e);
      await _saveOne('entries', e.id, e.toJson(), photos: 'entry_photos', photoField: 'photos', withPhotos: true);
    }

    if (onlineMode.value) return _saveOnline(item, e.toJson(), show: () => InformanceOnline.to.entries.add(e), keepOnPhone: keep);
    await keep();
    return _queue(item);
  }

  /// Komentar = review: kualitas dan komentar wajib (dicek di layar).
  Future<SaveResult> respond(InfEntry e, {String? quality, String text = ''}) async {
    final c = InfComment(authorNik: me, authorName: myName, quality: quality, text: text.trim(), time: DateTime.now());
    final item = _item(_entryType(e.programId), 'comment', e.id, '${quality == null ? 'Comment' : 'Review'} · ${e.authorName}', key: c.time.toIso8601String());
    Future<InfEntry> keep(InfEntry base) async {
      final i = entries.indexWhere((x) => x.id == e.id);
      // Online mode: entri server yang belum ada di HP ikut disimpan, supaya komentarnya bisa diupload nanti.
      final updated = (i < 0 ? base : entries[i]).withComment(c);
      i < 0 ? entries.add(updated) : entries[i] = updated;
      await _saveOne('entries', e.id, updated.toJson(), photos: 'entry_photos', photoField: 'photos', withPhotos: i < 0);
      return updated;
    }

    if (onlineMode.value) {
      final net = InformanceOnline.to.entries;
      final base = net.firstWhereOrNull((x) => x.id == e.id) ?? e;
      return _saveOnline(item, {'entry_id': e.id, ...c.toJson()}, show: () {
        final i = net.indexWhere((x) => x.id == e.id);
        if (i >= 0) net[i] = base.withComment(c);
      }, keepOnPhone: () => keep(base));
    }
    await keep(e);
    return _queue(item);
  }

  /// Penilaian Talent: bintang 1–5 + deskripsi. Siapa pun yang punya orang ini di My Mentee boleh menambah;
  /// setiap penilaian disimpan (Informance Penilaian).
  Future<SaveResult> rate(InfProgram p, int stars, String note) async {
    final r = InfRating(id: newId('rating'), authorNik: me, authorName: myName, authorPosition: myPosition, date: DateTime.now(), stars: stars, note: note.trim().isEmpty ? null : note.trim());
    final item = _item(PendingType.talent, 'rating', r.id, 'Rating · @menteeName'.trWith({'menteeName': p.menteeName}));
    Future<void> keep(InfProgram base) async {
      final i = programs.indexWhere((x) => x.id == p.id);
      final updated = (i < 0 ? base : programs[i]).withRating(r);
      i < 0 ? programs.add(updated) : programs[i] = updated;
      await _saveOne('programs', p.id, updated.toJson());
    }

    if (onlineMode.value) {
      final net = InformanceOnline.to.programs;
      final base = net.firstWhereOrNull((x) => x.id == p.id) ?? p;
      return _saveOnline(item, {'program_id': p.id, ...r.toJson()}, show: () {
        final i = net.indexWhere((x) => x.id == p.id);
        if (i >= 0) net[i] = base.withRating(r);
      }, keepOnPhone: () => keep(base));
    }
    await keep(p);
    return _queue(item);
  }
}
