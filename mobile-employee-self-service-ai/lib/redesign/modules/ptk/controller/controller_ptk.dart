import 'package:mobile_employee_self_service/redesign/helper/form_jump.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:async';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/services/service_ptk.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Akses PTK (tile di tab MSS) dan daftar PTK (canvas PtkList / PtkListClosed), plus approve / cancel.
class ControllerPtk extends GetxController {
  static ControllerPtk get to => findOrPutController(() => ControllerPtk());

  final _api = ServicePtk();

  /// Null = belum dimuat.
  final access = Rxn<ModelPtkAccess>();

  final mine = <ModelPtk>[].obs;
  final structure = <ModelPtk>[].obs;
  final isLoading = false.obs;

  /// Pesan gagal memuat daftar; null = berhasil.
  final error = RxnString();

  /// Chip status: null = All.
  final state = Rxn<PtkState>(PtkState.pending);

  /// `/access` belum ada: approve dianggap boleh kalau user pernah terlihat sebagai approver di daftar PTK.
  final _seenAsApprover = false.obs;

  bool get canRequest => access.value?.canRequest ?? false;
  bool get canApprove => (access.value?.canApprove ?? false) || (access.value?.fromServer == false && _seenAsApprover.value);

  /// Tile PTK di tab MSS hanya untuk yang boleh request / approve (batas grade per perusahaan, dari `/access`).
  bool get showTile => canRequest || canApprove;

  /// Badge tile: PTK pending yang menunggu approval saya (0 kalau `/access` belum ada).
  int get waitingMe => access.value?.waitingMe ?? 0;

  /// Pilihan form PTK dari server, dimuat sekali dan dipakai form maupun detail (label). Null = belum ada / gagal.
  final formOptions = Rxn<PtkFormOptions>();

  Future<PtkFormOptions?> loadFormOptions({bool force = false}) async {
    if (formOptions.value != null && !force) return formOptions.value;
    final o = await _api.formOptions();
    if (o != null) formOptions.value = o;
    return o;
  }

  @override
  void onInit() {
    loadAccess().then((_) => loadWaitingMe());
    super.onInit();
  }

  /// PTK yang menunggu approval saya (untuk bagian Pending approvals di tab MSS): approve / cancel langsung dari kartunya.
  final waitingMine = <ModelPtk>[].obs;

  Future<void> loadWaitingMe() async {
    if (!canApprove) {
      waitingMine.clear();
      return;
    }
    try {
      final r = await _api.list(PtkScope.approver, state: PtkState.pending);
      waitingMine.assignAll(r.where((p) => p.canApprove));
    } catch (_) {
      // Daftar approval lain tetap tampil; PTK menyusul saat refresh
    }
  }

  Future<void> loadAccess() async {
    try {
      access.value = await _api.access() ?? ModelPtkAccess.fallback;
    } catch (_) {
      // Tidak ada sinyal / server error: tile tetap tampil, daftar menampilkan error-nya sendiri.
      access.value ??= ModelPtkAccess.fallback;
    }
  }

  int _requestId = 0;

  /// Muat ulang kedua daftar: "My requests" (scope mine) dan "From your structure" (scope approver) = dua panggilan berbeda.
  /// [refreshAccess] false = ganti chip: akses tidak berubah, jadi tidak dibaca ulang. Jawaban chip sebelumnya diabaikan.
  Future<void> load({bool refreshAccess = true}) async {
    final requestId = ++_requestId;
    isLoading.value = mine.isEmpty && structure.isEmpty;
    error.value = null;
    if (refreshAccess || access.value == null) await loadAccess();
    if (requestId != _requestId) return;
    final a = access.value!;
    // Daftar approver juga diambil saat `/access` belum ada, untuk menebak can_approve.
    final withStructure = a.canApprove || !a.fromServer;
    try {
      final r = await Future.wait([
        _api.list(PtkScope.mine, state: state.value),
        if (withStructure) _api.list(PtkScope.approver, state: state.value),
      ]);
      if (requestId != _requestId) return;
      mine.assignAll(r[0]);
      structure.assignAll(withStructure ? r[1] : const <ModelPtk>[]);
      if (structure.isNotEmpty) _seenAsApprover.value = true;
    } on PtkException catch (e) {
      if (requestId != _requestId) return;
      error.value = e.message;
    } catch (_) {
      if (requestId != _requestId) return;
      error.value = "Couldn't load PTK. Try again.".tr;
    }
    isLoading.value = false;
  }

  void pickState(PtkState? s) {
    if (state.value == s) return;
    state.value = s;
    mine.clear();
    structure.clear();
    load(refreshAccess: false);
  }

  /// PTK yang baru dikirim dari form: langsung di atas My requests.
  void added(ModelPtk p) {
    if (state.value != null && state.value != p.state) return;
    mine.removeWhere((x) => x.code == p.code);
    mine.insert(0, p);
  }

  /// Ganti baris yang berubah (detail, approve, cancel) di kedua daftar.
  void replace(ModelPtk p) {
    for (final list in [mine, structure]) {
      final i = list.indexWhere((x) => x.code == p.code);
      if (i >= 0) list[i] = p;
    }
  }

  /// Approve dengan konfirmasi (canvas PtkApproveConfirm). Mengembalikan baris baru atau null.
  Future<ModelPtk?> approve(ModelPtk p) async {
    if (p.canVerify) {
      final ok = await ConfirmDialog.show(
        title: 'Verify this PTK?'.tr,
        message: (p.autoApproved ? "@title. It has no approver in the structure. OD checks it next. You can't undo this." : "@title. The approvers have approved it. OD checks it next. You can't undo this.")
            .trWith({'title': '${p.title}${p.location?.name == null ? '' : ' · ${p.location!.name}'}'}),
        confirmText: 'Verify'.tr,
        cancelText: 'Not now'.tr,
        type: ConfirmType.success,
      );
      if (!ok) return null;
      return _decide(() => _api.approve(p.code), 'Verifying...'.tr, 'PTK verified'.tr);
    }
    final last = p.remaining <= 1;
    final ok = await ConfirmDialog.show(
      title: 'Approve this PTK?'.tr,
      message: '${p.title}${p.location?.name == null ? '' : ' for ${p.location!.name}'}. '
          "@value You can't undo this.".trWith({'value': last ? (p.verification == null ? "It's approved with your approval.".tr : 'After your approval it is verified, then OD checks it.'.tr) : "It's approved once one more approver says yes.".tr}),
      confirmText: 'Approve'.tr,
      cancelText: 'Not now'.tr,
      type: ConfirmType.success,
    );
    if (!ok) return null;
    return _decide(() => _api.approve(p.code), 'Approving...'.tr, 'PTK approved'.tr);
  }

  /// Cancel dengan konfirmasi (canvas PtkCancelConfirm). Mengembalikan baris baru atau null.
  Future<ModelPtk?> cancel(ModelPtk p) async {
    if (p.canVerify) {
      final reason = await ReasonDialog.reject(
        title: 'Reject this PTK?'.tr,
        subtitle: "It stops for everyone and can't be reopened.".tr,
        note: 'The requester and the approvers see your reason.'.tr,
      );
      if (reason == null) return null;
      if (reason.trim().length < 5) {
        CustomToast.error('Write a reason of at least 5 characters'.tr);
        return null;
      }
      return _decide(() => _api.cancel(p.code, reason: reason.trim()), 'Rejecting...'.tr, 'PTK rejected'.tr);
    }
    final ok = await ConfirmDialog.show(
      title: 'Cancel this PTK?'.tr,
      message: "It stops for everyone and can't be reopened. @value and the other approvers see it as cancelled.".trWith({'value': p.createdByName ?? 'The requester'.tr}),
      confirmText: 'Cancel PTK'.tr,
      cancelText: 'Keep it'.tr,
      type: ConfirmType.danger,
    );
    if (!ok) return null;
    return _decide(() => _api.cancel(p.code), 'Cancelling...'.tr, 'PTK cancelled'.tr);
  }

  Future<ModelPtk?> _decide(Future<ModelPtk> Function() call, String busy, String done) async {
    LoadingDialog.show(message: busy);
    try {
      final r = await call();
      LoadingDialog.hide();
      replace(r);
      waitingMine.removeWhere((x) => x.code == r.code);
      CustomToast.success(done);
      unawaited(load()); // sekaligus membaca ulang akses (angka badge)
      return r;
    } on PtkException catch (e) {
      LoadingDialog.hide();
      if (e.isRefusal) {
        await ConfirmDialog.info(title: "Can't do this".tr, message: e.message, type: ConfirmType.warning);
        unawaited(load());
      } else {
        CustomToast.error(e.message);
      }
      return null;
    } catch (_) {
      LoadingDialog.hide();
      CustomToast.error('Something went wrong. Try again.'.tr);
      return null;
    }
  }
}

/// Detail satu PTK (canvas PtkDetail / PtkReview). Satu controller per kode (tag).
class ControllerPtkDetail extends GetxController {
  ControllerPtkDetail(this.code, {ModelPtk? initial}) {
    if (initial != null) item.value = initial;
  }

  final String code;
  final _api = ServicePtk();
  final item = Rxn<ModelPtk>();
  final isLoading = false.obs;
  final error = RxnString();

  @override
  void onInit() {
    load();
    // Label pilihan (alasan penggantian, pendidikan, bahasa, ...) dari server
    ControllerPtk.to.loadFormOptions();
    super.onInit();
  }

  Future<void> load() async {
    isLoading.value = item.value == null;
    error.value = null;
    try {
      final r = await _api.show(code);
      item.value = r;
      ControllerPtk.to.replace(r);
    } on PtkException catch (e) {
      error.value = e.message;
    } catch (_) {
      error.value = "Couldn't load this PTK. Try again.".tr;
    }
    isLoading.value = false;
  }

  Future<void> approve() async {
    final p = item.value;
    if (p == null) return;
    final r = await ControllerPtk.to.approve(p);
    if (r != null) item.value = r;
  }

  Future<void> cancel() async {
    final p = item.value;
    if (p == null) return;
    final r = await ControllerPtk.to.cancel(p);
    if (r != null) item.value = r;
  }
}

/// Langkah 1 New PTK: posisi kosong di bawah user (canvas PtkVacant).
class ControllerPtkVacant extends GetxController {
  final _api = ServicePtk();
  final items = <ModelPtkVacant>[].obs;
  final isLoading = true.obs;
  final error = RxnString();

  /// Server belum punya `/talent_request/vacant_positions`.
  final unavailable = false.obs;
  final search = ''.obs;
  Timer? _debounce;
  int _seq = 0;

  @override
  void onInit() {
    load();
    super.onInit();
  }

  @override
  void onClose() {
    _debounce?.cancel();
    super.onClose();
  }

  void onSearch(String q) {
    search.value = q;
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), load);
  }

  Future<void> load() async {
    final seq = ++_seq;
    isLoading.value = true;
    error.value = null;
    try {
      final r = await _api.vacantPositions(search: search.value);
      if (seq != _seq) return;
      unavailable.value = r == null;
      items.assignAll(r ?? const []);
    } on PtkException catch (e) {
      if (seq != _seq) return;
      error.value = e.message;
    } catch (_) {
      if (seq != _seq) return;
      error.value = "Couldn't load vacant positions. Try again.".tr;
    }
    isLoading.value = false;
  }

  /// Dikelompokkan per department, urutan dari server (department lalu posisi).
  List<(String, List<ModelPtkVacant>)> get groups {
    final map = <String, List<ModelPtkVacant>>{};
    for (final v in items) {
      map.putIfAbsent(v.department?.name ?? 'Other', () => []).add(v);
    }
    return [for (final e in map.entries) (e.key, e.value)];
  }
}

/// Langkah 2 New PTK: Form PTK sheet "New (2)" bagian A (detail permintaan), B (lingkup pekerjaan), C (kompetensi).
/// Posisi, department, lokasi, golongan, atasan, dan untuk kursi pengganti orang yang diganti + hari terakhirnya,
/// diambil otomatis dari struktur (kursi yang dipilih). Kirim → PtkSubmitConfirm; ditolak → PtkNoApprover.
class ControllerPtkForm extends GetxController {
  ControllerPtkForm(this.vacant);

  final ModelPtkVacant vacant;
  final _api = ServicePtk();

  /// Pilihan form dari server (null = sedang dimuat / gagal, lihat [optionsFailed]).
  Rxn<PtkFormOptions> get options => ControllerPtk.to.formOptions;
  final optionsFailed = false.obs;

  Future<void> loadOptions() async {
    optionsFailed.value = false;
    final o = await ControllerPtk.to.loadFormOptions(force: true);
    optionsFailed.value = o == null;
    // Satu-satunya pilihan (mis. Magang) langsung terpilih
    if (hireType.value == null && hireTypeChoices.length == 1) pickHireType(hireTypeChoices.first);
  }
  final errors = <String, String>{}.obs;

  // A. Detail permintaan
  final neededBy = Rxn<DateTime>();
  final hireType = Rxn<PtkOption>();
  final duration = TextEditingController();
  final replacementReason = RxnString();
  final lastWorkingDay = Rxn<DateTime>();
  final reason = TextEditingController();
  final confidential = RxnBool(false);
  final advertised = RxnBool(true);

  // B. Lingkup pekerjaan
  final jobDescription = TextEditingController();

  // C. Kompetensi
  final mustHave = TextEditingController();
  final niceToHave = TextEditingController();
  final education = RxnString();
  final major = TextEditingController();
  final experience = TextEditingController();
  final marital = RxnString();
  final ageMin = TextEditingController();
  final ageMax = TextEditingController();

  /// Level per bahasa: kode bahasa → (tertulis, lisan). Kosong = bahasa itu tidak diminta.
  final languages = <String, (String?, String?)>{}.obs;
  final prefIndustry = TextEditingController();
  final prefRegion = TextEditingController();
  final prefCompany = TextEditingController();
  final otherInfo = TextEditingController();

  /// Kursi yang dulu ada orangnya = Replacement (penggantian), kursi baru = New position (penambahan).
  bool get isReplacement => !isIntern && vacant.lastHolderNik != null;

  /// PTK magang: di luar budget struktur, [vacant] adalah unit pemohon; posisinya dipilih dari posisi di bawah unit itu.
  bool get isIntern => vacant.isIntern;
  final internPosition = Rxn<ModelPtkInternPosition>();
  final internPositions = <ModelPtkInternPosition>[].obs;
  final internPositionsLoading = false.obs;

  /// Pilihan jenis karyawan: untuk kursi struktur, atau khusus magang (keduanya dari master HRIS).
  /// PKWTT (staf kursi kosong): selalu Permanent (PMN), terpilih otomatis. PKWT (di luar struktur): hanya Contract (CON) dan
  /// Intern, tanpa Mahasiswa / Trainee. Kalau master belum punya jenis yang dimaksud, pilihan dari server dipakai apa adanya.
  List<PtkOption> get hireTypeChoices {
    final o = options.value;
    if (o == null) return const [];
    if (!isIntern) {
      final permanent = o.hireTypes.where((t) => t.code == 'PMN').toList();
      return permanent.isEmpty ? o.hireTypes : permanent;
    }
    final pkwt = o.internHireTypes.where((t) => t.code == 'CON' || t.name.toLowerCase().contains('intern')).toList();
    return pkwt.isEmpty ? o.internHireTypes : pkwt;
  }

  List<TextEditingController> get _texts => [duration, reason, jobDescription, mustHave, niceToHave, major, experience, ageMin, ageMax, prefIndustry, prefRegion, prefCompany, otherInfo];

  /// Teks master job description posisi ini (null = belum dimuat / tidak ada), untuk "Reset" dan keterangan di form.
  final prefill = Rxn<PtkPrefill>();
  final prefillLoading = true.obs;

  @override
  void onInit() {
    lastWorkingDay.value = vacant.lastHolderLastDay;
    loadOptions();
    // Magang: job description master ikut posisi yang dipilih nanti
    if (isIntern) {
      prefillLoading.value = false;
      loadInternPositions();
    } else {
      _loadPrefill(vacant.idSoDetail);
    }
    super.onInit();
  }

  /// Posisi di bawah unit pemohon untuk magang.
  Future<void> loadInternPositions() async {
    internPositionsLoading.value = true;
    try {
      internPositions.assignAll(await _api.internPositions(vacant.idSoDetail));
    } on PtkException catch (e) {
      CustomToast.error(e.message);
    } finally {
      internPositionsLoading.value = false;
    }
  }

  /// Pilih posisi magang; deskripsi pekerjaan diisi dari master posisi itu (isian user tidak ditimpa).
  void pickInternPosition(ModelPtkInternPosition p) {
    internPosition.value = p;
    errors.remove('internPosition');
    prefillLoading.value = true;
    _loadPrefill(p.idSoDetail);
  }

  /// Deskripsi pekerjaan dan kompetensi diisi dari master posisi; isian yang sudah diketik user tidak ditimpa.
  Future<void> _loadPrefill(int idSoDetail) async {
    final p = await _api.prefill(idSoDetail);
    prefillLoading.value = false;
    if (isClosed || p == null) return;
    prefill.value = p;
    void fill(TextEditingController c, String? text) {
      if (c.text.trim().isEmpty && text != null) c.text = text;
    }

    fill(jobDescription, p.jobDescription);
    fill(mustHave, p.mustHave);
    fill(niceToHave, p.niceToHave);
  }

  /// Kembalikan satu isian ke teks master.
  void resetToMaster(TextEditingController c, String? text) => c.text = text ?? '';

  @override
  void onClose() {
    for (final t in _texts) {
      t.dispose();
    }
    super.onClose();
  }

  /// Jenis karyawan mengisi lama kontrak dari master (Permanent: kosong), masih bisa diubah.
  void pickHireType(PtkOption o) {
    hireType.value = o;
    duration.text = (o.months ?? 0) > 0 ? '${o.months}' : '';
    errors.remove('hireType');
  }

  void setLanguage(String language, {String? written, String? spoken}) {
    final cur = languages[language] ?? (null, null);
    languages[language] = (written ?? cur.$1, spoken ?? cur.$2);
    errors.remove('lang_$language');
  }

  void clearLanguage(String language) {
    languages.remove(language);
    errors.remove('lang_$language');
  }

  static String _day(DateTime d) => DateFormat('yyyy-MM-dd').format(d);
  static String? _t(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();

  /// The fields that can show an error, so a refused Send scrolls to the highest one (QA B8).
  final _fieldKeys = <String, GlobalKey>{};
  GlobalKey fieldKey(String key) => _fieldKeys.putIfAbsent(key, () => GlobalKey(debugLabel: 'ptk_$key'));

  /// Isian pertama yang salah (errors diisi sesuai urutan form; intern memilih posisi paling atas).
  void _showFirstError() {
    if (errors.isEmpty) return;
    final first = errors.keys.first;
    WidgetsBinding.instance.addPostFrameCallback((_) => jumpToField(_fieldKeys, first));
  }

  bool _validate() {
    errors.clear();
    if (isIntern && internPosition.value == null) errors['internPosition'] = 'Pick the intern position from the positions below you'.tr;
    if (neededBy.value == null) errors['neededBy'] = 'Pick the date you need them by'.tr;
    if (hireType.value == null) errors['hireType'] = 'Pick the kind of hire'.tr;
    if (isReplacement && replacementReason.value == null) errors['replacementReason'] = 'Why is this person being replaced?'.tr;
    if (reason.text.trim().isEmpty) errors['reason'] = isReplacement ? 'Tell the approvers why you need this replacement'.tr : 'Explain why this new position is needed'.tr;
    final exp = num.tryParse(experience.text.trim().replaceAll(',', '.'));
    if (exp == null || exp < 0 || exp > 99.9) errors['experience'] = 'Years of experience, 0 if none'.tr;
    final min = int.tryParse(ageMin.text.trim()), max = int.tryParse(ageMax.text.trim());
    if (ageMin.text.trim().isNotEmpty && (min == null || min < 15 || min > 99)) errors['age'] = 'Age must be 15–99'.tr;
    if (ageMax.text.trim().isNotEmpty && (max == null || max < 15 || max > 99)) errors['age'] = 'Age must be 15–99'.tr;
    if (min != null && max != null && min > max) errors['age'] = 'Maximum age must be at least the minimum age'.tr;
    final months = duration.text.trim();
    if (months.isNotEmpty && ((int.tryParse(months) ?? 0) < 1 || (int.tryParse(months) ?? 0) > 600)) errors['duration'] = 'Months, 1–600'.tr;
    for (final e in languages.entries) {
      if (e.value.$1 == null || e.value.$2 == null) errors['lang_${e.key}'] = 'Pick the written and the spoken level'.tr;
    }
    return errors.isEmpty;
  }

  Map<String, dynamic> _body() => {
        'id_struktur_organisasi_detail': vacant.idSoDetail,
        // jenis karyawan check_so = 0: posisi dipilih di bawah pemohon (server membaca check_so dari kode_tipe_karyawan)
        if (isIntern) 'id_posisi_magang': internPosition.value!.idSoDetail,
        'tanggal_dibutuhkan': _day(neededBy.value!),
        'alasan_kebutuhan': isReplacement ? 'penggantian' : 'posisi_baru',
        'kategori_kebutuhan': isReplacement ? PtkCategory.replacement.api : PtkCategory.additional.api,
        'alasan_permohonan': reason.text.trim(),
        'kode_tipe_karyawan': hireType.value!.code,
        'durasi_bulan': int.tryParse(duration.text.trim()),
        if (isReplacement) ...{
          'nik_digantikan': vacant.lastHolderNik,
          'keterangan_penggantian': replacementReason.value,
          'tanggal_terakhir_bekerja': lastWorkingDay.value == null ? null : _day(lastWorkingDay.value!),
        },
        // Kursi kosong berasal dari budget SO (budget node − pemegang), jadi PTK dari sini selalu dianggarkan
        'is_dianggarkan': true,
        'is_rahasia': confidential.value ?? false,
        'is_diiklankan': advertised.value ?? true,
        'deskripsi_pekerjaan': _t(jobDescription),
        'kompetensi_wajib': _t(mustHave),
        'kompetensi_tambahan': _t(niceToHave),
        'pendidikan_minimum': education.value,
        'jurusan': _t(major),
        'pengalaman_minimum_tahun': num.parse(experience.text.trim().replaceAll(',', '.')),
        'status_pernikahan': marital.value,
        'usia_min': int.tryParse(ageMin.text.trim()),
        'usia_maks': int.tryParse(ageMax.text.trim()),
        'bahasa': [for (final e in languages.entries) PtkLanguage(language: e.key, written: e.value.$1!, spoken: e.value.$2!).toJson()],
        'preferensi_industri': _t(prefIndustry),
        'preferensi_wilayah': _t(prefRegion),
        'preferensi_perusahaan_universitas': _t(prefCompany),
        'informasi_lain': _t(otherInfo),
      };

  /// true selama PTK sedang dikirim: tombol Send mati, ketukan kedua diabaikan.
  final isSubmitting = false.obs;

  /// Mengembalikan PTK yang terkirim, atau null kalau batal / gagal.
  Future<ModelPtk?> submit() async {
    if (isSubmitting.value) return null;
    isSubmitting.value = true;
    try {
      return await _submit();
    } finally {
      isSubmitting.value = false;
    }
  }

  Future<ModelPtk?> _submit() async {
    if (!_validate()) {
      CustomToast.error('Fill in the required fields'.tr);
      _showFirstError();
      return null;
    }
    final location = isIntern ? (internPosition.value?.location ?? vacant.location) : vacant.location;
    final where = location?.name == null ? '' : ' for @name'.trWith({'name': '${location!.name}'});
    // an intern says "intern" once: in the position, not again as the kind of hire or the reason (QA B5)
    final hire = hireType.value!.name;
    final internHire = RegExp(r'intern|magang', caseSensitive: false).hasMatch(hire);
    final details = [
      (isIntern ? '${internPosition.value!.positionName} (${'intern'.tr})' : vacant.positionName) + where,
      if (!(isIntern && internHire)) hire,
      if (!isIntern) isReplacement ? 'replacing @name'.trWith({'name': '${vacant.lastHolder}'}) : 'new position'.tr,
    ].join(', ');
    final ok = await ConfirmDialog.show(
      title: 'Send this PTK?'.tr,
      message: '@details, needed by @date. The approvers above you in the structure approve it.'.trWith({
        'details': details,
        'date': DateFormat('EEE d MMM').format(neededBy.value!),
      }),
      confirmText: 'Send'.tr,
      cancelText: 'Not now'.tr,
      icon: Icons.person_add_alt_1_outlined,
    );
    if (!ok) return null;
    LoadingDialog.show(message: 'Sending PTK...'.tr);
    try {
      final r = await _api.create(_body());
      LoadingDialog.hide();
      // Dialog, bukan toast: Get.back() saat toast (snackbar) terbuka di GetX 4 hanya menutup toast-nya, sehingga form
      // tidak tertutup dan seolah tidak terjadi apa-apa.
      // Tanpa approver di struktur, PTK langsung disetujui: berikutnya verifikasi lokasi atau OD.
      final approvers = r.approvers.map((a) => a.name ?? a.nik).toList();
      final who = approvers.length < 2 ? approvers.join() : '@value and @last'.trWith({'value': approvers.sublist(0, approvers.length - 1).join(', '), 'last': approvers.last});
      await ConfirmDialog.info(
        title: 'PTK sent'.tr,
        message: who.isEmpty ? (r.waitingVerification ? '@code · @positionName was approved at once: no approver is above you in the structure. It is waiting for verification.' : '@code · @positionName was approved at once: no approver is above you in the structure. OD checks it next.').trWith({'code': r.code, 'positionName': r.positionName}) : '@code · @positionName is waiting for approval from @who.'.trWith({'code': r.code, 'positionName': r.positionName, 'who': who}),
        type: ConfirmType.success,
        icon: Icons.check_circle_outline_rounded,
      );
      return r;
    } on PtkException catch (e) {
      LoadingDialog.hide();
      if (e.isRefusal) {
        await ConfirmDialog.info(title: "Can't send this PTK".tr, message: e.message, type: ConfirmType.warning);
      } else {
        CustomToast.error(e.message);
      }
      return null;
    } catch (_) {
      LoadingDialog.hide();
      CustomToast.error("Couldn't send the PTK. Try again.".tr);
      return null;
    }
  }
}
