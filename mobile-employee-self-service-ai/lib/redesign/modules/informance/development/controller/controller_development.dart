import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:image_picker/image_picker.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_online.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';
import 'package:mobile_employee_self_service/redesign/modules/navigation/screen/screen_main.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Pesan setelah menyimpan (Informance: berhasil ke server / gagal ke server, disimpan di HP / disimpan di HP).
void showSaveResult(SaveResult r) => switch (r) {
      SaveResult.server => CustomToast.success('Saved to the server'.tr),
      SaveResult.serverFailed => CustomToast.warning("Couldn't reach the server. Saved on this phone, upload it later.".tr),
      SaveResult.serverRejected => CustomToast.error('Not saved to the server: @lastRejection. It stays in Upload.'.trWith({'lastRejection': '${InformanceStore.to.lastRejection}'})),
      SaveResult.local => CustomToast.info('Offline mode: saved on this phone'.tr),
    };

/// Tab My Task (canvas MyTask, MyTaskTalent, IdpMentoring, Mentees, TalentFeed, TalentMentees).
class ControllerMyTask extends GetxController {
  InformanceStore get store => InformanceStore.to;

  final kind = ProgramKind.idp.obs;

  /// 0 My Task · 1 Mentoring (IDP) / Talent · 2 My Mentee
  final tab = 0.obs;
  final mentoringFilter = 0.obs;
  final menteeFilter = 0.obs;

  /// Cari mentee dari nama (Informance My Mentee Talent).
  final menteeQuery = ''.obs;

  static const mentoringFilters = ['Needs review', 'All', 'Reviewed'];

  @override
  void onInit() {
    super.onInit();
    // Online mode: langsung ke server setiap kali My Task dibuka, pindah IDP / Talent, atau Online mode dinyalakan
    // saat My Task tampil. Tab dibuat sejak aplikasi dibuka (IndexedStack), jadi tidak memuat sebelum tabnya dibuka.
    final main = findOrPutController(() => ControllerMain());
    ever(main.index, (i) {
      if (i == ControllerMain.myTask) _loadOnline();
    });
    ever(kind, (_) => _loadOnline());
    ever(store.onlineMode, (_) {
      if (main.index.value == ControllerMain.myTask) _loadOnline();
    });
  }

  void _loadOnline() {
    // Buka My Task dan ganti jenis bisa terjadi bersamaan (dari All services): cukup satu pemuatan.
    if (store.onlineMode.value && !InformanceOnline.to.loading.contains(kind.value)) InformanceOnline.to.load(kind.value, force: true);
  }

  /// Tarik ke bawah / Try again di Online mode.
  Future<void> reloadOnline() => InformanceOnline.to.load(kind.value, force: true);

  void setKind(ProgramKind k) {
    kind.value = k;
    tab.value = 0;
  }

  /// Ketiga tab selalu tampil (Informance); Mentoring dan My Mentee kosong kalau tidak membimbing siapa pun.
  List<String> get tabs => kind.value == ProgramKind.idp ? const ['My Task', 'Mentoring', 'My Mentee'] : const ['My Task', 'Talent', 'My Mentee'];

  List<InfEntry> get mentoring {
    final all = store.mentoringEntries(ProgramKind.idp);
    return switch (mentoringFilter.value) { 0 => all.where((e) => !e.reviewed).toList(), 2 => all.where((e) => e.reviewed).toList(), _ => all };
  }

  /// Tab Talent: semua hasil Talent yang ada di HP, terbaru dulu (tanpa filter).
  List<InfEntry> get feed {
    final ids = store.viewPrograms.where((p) => p.kind == ProgramKind.talent).map((p) => p.id).toSet();
    return store.viewEntries.where((e) => ids.contains(e.programId)).toList()..sort((a, b) => b.date.compareTo(a.date));
  }

  List<InfProgram> get mentees {
    final all = store.mentees(kind.value);
    return switch (menteeFilter.value) { 1 => all.where(store.isMentor).toList(), 2 => all.where((p) => !store.isMentor(p)).toList(), _ => all };
  }

  List<InfProgram> get talentMentees {
    final q = menteeQuery.value.trim().toLowerCase();
    return store.mentees(ProgramKind.talent).where((p) => q.isEmpty || p.menteeName.toLowerCase().contains(q)).toList();
  }

  /// "1/2": target periode ini yang sudah saya isi.
  (int, int) countFor(TargetPeriod period) {
    final ts = store.myTasks(kind.value).where((t) => t.period == period).toList();
    return (ts.where((t) => store.currentEntry(t, author: store.me) != null).length, ts.length);
  }
}

/// Catat progres satu target (canvas LogTask, LogSaveConfirm, ImageSource).
/// Aturan Informance: minimal 1 foto (maks 3) dan isi wajib ("Silahkan isi semua data"), tanggal bebas dipilih.
/// Entri tidak bisa diubah setelah disimpan.
class ControllerLogEntry extends GetxController {
  ControllerLogEntry({required this.target});

  static const maxPhotos = 3;
  static const maxText = 500;

  final InfTarget target;
  InformanceStore get store => InformanceStore.to;

  final date = DateTime.now().obs;
  final photos = <String>[].obs;
  final text = TextEditingController();
  final errors = <String, String>{}.obs;

  @override
  void onInit() {
    super.onInit();
    // Galat "isi" hilang begitu isinya sudah benar, tidak menunggu Save berikutnya (sama seperti foto).
    text.addListener(() {
      final t = text.text.trim();
      if (errors.containsKey('text') && t.isNotEmpty && t.length <= maxText) errors.remove('text');
    });
  }

  @override
  void onClose() {
    text.dispose();
    super.onClose();
  }

  Future<void> addPhoto(ImageSource source) async {
    if (photos.length >= maxPhotos) {
      CustomToast.warning('Up to @maxPhotos photos'.trWith({'maxPhotos': '$maxPhotos'}));
      return;
    }
    final f = await ImagePicker().pickImage(source: source, imageQuality: 70, maxWidth: 1600);
    if (f == null) return;
    photos.add(base64Encode(await f.readAsBytes()));
    errors.remove('photos');
  }

  bool _validate() {
    errors.clear();
    if (photos.isEmpty) errors['photos'] = 'Add at least 1 photo'.tr;
    final t = text.text.trim();
    if (t.isEmpty) errors['text'] = 'Write what you did'.tr;
    if (t.length > maxText) errors['text'] = 'Keep it under @maxText characters'.trWith({'maxText': '$maxText'});
    if (errors.isNotEmpty) CustomToast.warning('Fill in the date, a photo and what you did'.tr);
    return errors.isEmpty;
  }

  Future<void> save() async {
    if (!_validate()) return;
    final ok = await ConfirmDialog.show(
      title: 'Save this progress?'.tr,
      message: store.onlineMode.value
          ? 'Your mentor sees it for review. It is sent to the server now.'.tr
          : 'Your mentor sees it for review. In offline mode it stays on this phone until you upload it.'.tr,
      confirmText: 'Save'.tr,
      cancelText: 'Check again'.tr,
      icon: Icons.save_outlined,
    );
    if (!ok) return;
    final r = await store.saveEntry(InfEntry(
      id: InformanceStore.newUuid(),
      targetId: target.id,
      programId: target.programId,
      authorNik: store.me,
      authorName: store.myName,
      date: date.value,
      text: text.text.trim(),
      photos: photos.toList(),
    ));
    Get.back();
    showSaveResult(r);
  }
}

/// Komentar = review (Informance form_*_actual_rating): selain pemilik entri wajib memilih kualitas,
/// komentar opsional. Pemilik entri cukup menulis komentar. True = tersimpan.
Future<bool> saveResponse(InfEntry e, String? quality, String text) async {
  final store = InformanceStore.to;
  // Server: kualitas (review) dan komentar (people_comment) wajib untuk setiap review.
  if (quality == null) {
    CustomToast.warning('Pick a quality before you send the review'.tr);
    return false;
  }
  if (text.trim().isEmpty) {
    CustomToast.warning('Write a comment first'.tr);
    return false;
  }
  final first = e.authorName.split(' ').first;
  final ok = await ConfirmDialog.show(
    title: 'Send this review?'.tr,
    message: [
      '@first sees "@quality" and your comment on this entry.'.trWith({'first': first, 'quality': quality}),
      store.onlineMode.value ? 'It is sent to the server now.'.tr : 'In offline mode it stays on this phone until you upload it.'.tr,
    ].join(' '),
    confirmText: 'Send'.tr,
    cancelText: 'Check again'.tr,
    icon: Icons.rate_review_outlined,
  );
  if (!ok) return false;
  showSaveResult(await store.respond(e, quality: quality, text: text));
  return true;
}

/// Beri penilaian Talent (canvas RatingSheet, RatingConfirm): bintang 1–5 + deskripsi opsional.
/// Setiap penilaian ditambahkan ke daftar; tidak menunggu semua target selesai.
class ControllerTalentRating extends GetxController {
  ControllerTalentRating(this.program);

  final InfProgram program;
  InformanceStore get store => InformanceStore.to;

  final stars = 0.obs;
  final note = TextEditingController();
  final errors = <String, String>{}.obs;

  @override
  void onClose() {
    note.dispose();
    super.onClose();
  }

  /// True = tersimpan (sheet ditutup oleh pemanggil).
  Future<bool> save() async {
    errors.clear();
    if (stars.value == 0) {
      errors['stars'] = 'Give 1 to 5 stars'.tr;
      return false;
    }
    final ok = await ConfirmDialog.show(
      title: 'Save this rating?'.tr,
      message: 'Your @stars of 5 stars is added to @mentee\'s ratings for @title.'.trWith({'stars': '${stars.value}', 'mentee': program.menteeName.split(' ').first, 'title': program.title}) +
          (store.onlineMode.value ? '' : ' ${'In offline mode it stays on this phone until you upload it.'.tr}'),
      confirmText: 'Save'.tr,
      cancelText: 'Check again'.tr,
      icon: Icons.star_outline_rounded,
    );
    if (!ok) return false;
    showSaveResult(await store.rate(program, stars.value, note.text));
    return true;
  }
}
