import 'package:mobile_employee_self_service/redesign/helper/form_jump.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/controller/controller_approver.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/controller/controller_home.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/model/model_medical.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/pdf/pdf_medical.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/services/service_medical.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Riwayat klaim medical (canvas MedicalHistory, MedicalActions, MedicalExportConfirm).
class ControllerMedicalHistory extends GetxController {
  static const filters = ['All', 'Pending', 'Approved', 'Approved HR', 'Rejected', 'Rejected HR', 'Canceled'];

  final isLoading = true.obs;
  final failed = false.obs;
  final items = <ModelMedicalClaim>[].obs;
  final filter = 0.obs;
  int _requestId = 0;

  @override
  void onInit() {
    load();
    super.onInit();
  }

  Future<void> load() async {
    final requestId = ++_requestId;
    if (items.isEmpty) isLoading.value = true;
    final result = await ServiceMedical().getClaims();
    if (requestId != _requestId) return;
    if (result != null) items.value = result;
    failed.value = result == null && items.isEmpty;
    isLoading.value = false;
  }

  List<ModelMedicalClaim> get visible {
    final f = filters[filter.value];
    if (f == 'All') return items;
    final want = AppStatus.fromApi(f);
    return items.where((e) => e.appStatus == want).toList();
  }

  /// Formulir bisa dicetak sejak diajukan (Pending) sampai disetujui HR; tidak untuk klaim yang ditolak atau dibatalkan.
  bool canPrint(ModelMedicalClaim c) => const [AppStatus.pending, AppStatus.approved, AppStatus.approvedHr].contains(c.appStatus);

  Future<void> cancel(ModelMedicalClaim c) async {
    final reason = await ReasonDialog.cancel(
      title: 'Cancel this medical claim?'.tr,
      subtitle: '${c.medicalType ?? 'Medical Claim'} · ${Format.rupiah(c.paidAmount)}',
    );
    if (reason == null) return;
    final ok = await ConfirmDialog.show(
      title: 'Cancel this medical claim?'.tr,
      message: 'Your leader and OM are told the claim was cancelled. This cannot be undone.'.tr,
      confirmText: 'Cancel request'.tr,
      cancelText: 'Keep request'.tr,
      type: ConfirmType.danger,
      icon: Icons.cancel_outlined,
    );
    if (!ok) return;
    LoadingDialog.show(message: 'Canceling medical claim...'.tr);
    final (success, message) = await ServiceMedical().cancel(c.id ?? '', reason);
    LoadingDialog.hide();
    if (!success) {
      CustomToast.error(message.isEmpty ? 'Failed to cancel claim'.tr : message);
      return;
    }
    CustomToast.success(message.isEmpty ? 'Claim cancelled'.tr : message);
    await load();
    findOrPutController(() => ControllerHome()).getDashboard();
  }

  /// Buat PDF formulir klaim (format HR: frmMemoPreview) → layar preview dengan tombol Share.
  Future<void> print(ModelMedicalClaim c) async {
    LoadingDialog.show(message: 'Making PDF...'.tr);
    try {
      final bytes = await PDFMedical().medicalCustomPDF(c);
      LoadingDialog.hide();
      final no = (c.id ?? 'claim').replaceAll('/', '-');
      FileService.previewPdf(bytes, fileName: 'Klaim_Medical_$no.pdf', label: 'Medical claim form'.tr);
    } catch (e) {
      LoadingDialog.hide();
      CustomToast.error("Couldn't make the PDF".tr);
    }
  }
}

/// Saldo medical per jenis (GET /get_medical_balance): plafon, terpakai, sisa, dan apakah sedang bisa diklaim.
class ControllerMedicalBalance extends GetxController {
  final isLoading = true.obs;
  final failed = false.obs;
  final types = <ModelMedicalType>[].obs;

  @override
  void onInit() {
    load();
    super.onInit();
  }

  Future<void> load() async {
    if (types.isEmpty) isLoading.value = true;
    final result = await ServiceMedical().getBalance();
    if (result != null) types.value = result;
    failed.value = result == null && types.isEmpty;
    isLoading.value = false;
  }
}

/// Satu biaya di form klaim.
class ExpenseDraft {
  ExpenseDraft({required this.type, required this.amount, this.description});

  final ExpenseType type;
  final int amount;
  final String? description;
}

/// Form klaim medical (canvas MedicalForm, MedicalTypeSheet, ExpenseSheet, ImageSource).
/// Aturan sama dengan screen_medical_claim_request.dart di aplikasi lama.
class ControllerMedicalForm extends GetxController {
  final isLoading = true.obs;
  final types = <ModelMedicalType>[].obs;
  final family = <ModelFamily>[].obs;

  final type = Rxn<ModelMedicalType>();
  final forFamily = false.obs;
  final member = Rxn<ModelFamily>();

  final documentDate = Rxn<DateTime>();
  final totalDays = TextEditingController();
  final roomCost = TextEditingController();
  final diagnosis = TextEditingController();
  final expenses = <ExpenseDraft>[].obs;
  final images = <String>[].obs;
  final errors = <String, String>{}.obs;

  @override
  void onInit() {
    roomCost.addListener(() => roomCostValue.value = Format.digits(roomCost.text) ?? 0);
    totalDays.addListener(() => daysValue.value = int.tryParse(totalDays.text.trim()) ?? 0);
    // a filled field drops its "required" message like the pickers do; it stayed after typing (QA 11-12-2026)
    void clearOnInput(TextEditingController c, String key) => c.addListener(() {
          if (c.text.trim().isNotEmpty && errors.containsKey(key)) errors.remove(key);
        });
    clearOnInput(diagnosis, 'diagnosis');
    clearOnInput(totalDays, 'days');
    clearOnInput(roomCost, 'room');
    load();
    super.onInit();
  }

  @override
  void onClose() {
    totalDays.dispose();
    roomCost.dispose();
    diagnosis.dispose();
    super.onClose();
  }

  Future<void> load() async {
    isLoading.value = true;
    final r = await Future.wait([ServiceMedical().getTypes(), ServiceMedical().getFamily()]);
    types.value = (r[0] as List<ModelMedicalType>?) ?? [];
    family.value = (r[1] as List<ModelFamily>?) ?? [];
    isLoading.value = false;
  }

  int get total => expenses.fold(0, (a, e) => a + e.amount);

  /// Umur kuitansi paling lama (hari) untuk jenis terpilih: batas_hari_klaim template, saldo lama 29 hari
  /// (30 hari atau lebih ditolak). null = tanpa batas. Sama dengan API create_medical.
  int? get maxDocumentAgeDays => type.value == null ? 29 : type.value!.batasHariKlaim;
  DateTime get firstDocumentDate {
    final days = maxDocumentAgeDays;
    return days == null ? DateTime(2000) : dateOnly(DateTime.now()).subtract(Duration(days: days));
  }

  /// Biaya kamar per hari yang diketik (reaktif, untuk perkiraan prorate).
  final roomCostValue = 0.obs;

  /// Jumlah hari yang diketik (reaktif, untuk batas expense per hari).
  final daysValue = 0.obs;

  /// Hak kamar per hari kalau jenis ini rawat inap dengan prorate, selain itu null.
  num? get roomEntitlement {
    final t = type.value;
    return (t?.isInpatient ?? false) && (t?.plafonKamar ?? 0) > 0 ? t!.plafonKamar : null;
  }

  /// Kamar di atas hak: klaim dikali hak / biaya kamar (aturan sama dengan API create_medical).
  bool get isProrated => roomEntitlement != null && roomCostValue.value > roomEntitlement!;

  /// Persen yang dibayar karena prorate (60 untuk hak 600rb, kamar 1jt).
  int get proratePercent => isProrated ? (roomEntitlement! * 100 / roomCostValue.value).floor() : 100;

  /// Total setelah batas expense template: per_claim membatasi total expense itu, per_day max × jumlah hari.
  int get _afterCaps {
    final perExpense = <String, ({ExpenseType type, int amount})>{};
    for (final e in expenses) {
      final key = e.type.id ?? '';
      perExpense[key] = (type: e.type, amount: (perExpense[key]?.amount ?? 0) + e.amount);
    }
    final days = daysValue.value;
    return perExpense.values.fold(0, (sum, e) {
      final max = e.type.maxAmount;
      if (max == null) return sum + e.amount;
      final cap = e.type.tipeCap == 'per_day' ? max * days : max;
      return sum + (e.amount < cap ? e.amount : cap.toInt());
    });
  }

  int get _afterProrate => isProrated ? (_afterCaps * roomEntitlement! / roomCostValue.value).round() : _afterCaps;

  /// Klaim terpotong sisa saldo (setelah prorate).
  bool get cappedByBalance {
    final left = type.value?.sisaPlafon;
    return left != null && _afterProrate > left;
  }

  /// Perkiraan yang dibayar: total, di-prorate, dibulatkan, lalu dibatasi sisa saldo (urutan sama dengan API).
  int get claimable => cappedByBalance ? type.value!.sisaPlafon!.toInt() : _afterProrate;

  /// Anggota keluarga yang boleh jadi pasien jenis ini (dari API: probation, is_spouse / is_child, persalinan).
  /// API lama tanpa family_ids: persalinan oleh karyawan pria hanya untuk istri, selain itu semua keluarga.
  List<ModelFamily> get familyChoices {
    final t = type.value;
    if (t?.familyIds != null) return family.where((f) => t!.familyIds!.contains(f.id)).toList();
    return (t?.spouseOnly ?? false) ? family.where((f) => f.isSpouse).toList() : family;
  }

  /// Boleh klaim untuk diri sendiri / keluarga pada jenis terpilih (aturan dari API get_medical_type, sama dengan web-hris).
  bool get canSelf => type.value?.allowSelf ?? false;
  bool get canFamily => familyChoices.isNotEmpty;

  /// Hanya istri yang boleh (persalinan oleh karyawan pria): tidak boleh diri sendiri dan semua pilihan keluarga pasangan.
  bool get wifeOnly => type.value != null && !canSelf && canFamily && familyChoices.every((f) => f.isSpouse);

  /// Kenapa "Self" tidak bisa dipilih, null kalau bisa.
  String? get selfDisabledReason {
    final t = type.value;
    if (t == null || canSelf) return null;
    return wifeOnly ? 'Maternity claims from male employees are for your wife only.'.tr : '@value cannot be claimed for yourself.'.trWith({'value': t.name ?? 'This medical type'.tr});
  }

  /// Kenapa "Family" tidak bisa dipilih, null kalau bisa: probation, gender (setting template, default hanya karyawan pria), belum ada pasangan / anak di HR (mis. belum menikah),
  /// atau keluarga yang terdaftar tidak ditanggung jenis ini (umur / jumlah anak, pasangan karyawan, dst.).
  String? get familyDisabledReason {
    final t = type.value;
    if (t == null || canFamily) return null;
    if (t.familyReason == 'probation') return 'During probation, medical claims can only be made for yourself.'.tr;
    if (t.familyReason == 'maternity') return 'Maternity claims from female employees are for yourself only.'.tr;
    if (t.familyReason == 'employee_type') {
      return 'Family claims for @type are for @value employees only, so this claim can only be for yourself.'
          .trWith({'type': t.name ?? 'this medical type'.tr, 'value': t.familyTypes.isEmpty ? 'permanent'.tr : t.familyTypes.map((x) => x.tr).join(' / ')});
    }
    if (t.familyReason == 'gender') {
      return (t.familyBy == 'perempuan'
              ? 'Family claims for @value are made by female employees only, so this claim can only be for yourself.'
              : 'Family claims for @value are made by male employees only, so this claim can only be for yourself.')
          .trWith({'value': t.name ?? 'this medical type'.tr});
    }
    if (family.isEmpty) return 'No spouse or child is registered with HR, so this claim can only be for yourself.'.tr;
    return '@value does not cover your registered family members, so this claim can only be for yourself.'.trWith({'value': t.name ?? 'This medical type'.tr});
  }

  /// Ganti jenis medical mengosongkan daftar biaya (jenis biaya ikut jenis medical, aturan lama). Pilihan pasien diatur ulang:
  /// yang tidak boleh tidak bisa tetap terpilih, dan keluarga dengan satu pilihan langsung terisi.
  void pickType(ModelMedicalType t) {
    if (type.value?.id != t.id) expenses.clear();
    type.value = t;
    errors.remove('type');
    if (!t.needsDiagnosis) errors.remove('diagnosis');
    // Tanggal kuitansi yang sudah lebih tua dari batas jenis baru dikosongkan supaya dipilih lagi.
    if (documentDate.value != null && dateOnly(documentDate.value!).isBefore(firstDocumentDate)) documentDate.value = null;
    if (!familyChoices.any((f) => f.id == member.value?.id)) member.value = null;
    if (!canSelf) forFamily.value = true;
    if (!canFamily) forFamily.value = false;
    _autoPickMember();
  }

  void setForFamily(bool value) {
    if (value ? !canFamily : !canSelf) return;
    forFamily.value = value;
    errors.remove('member');
    if (!value) member.value = null;
    _autoPickMember();
  }

  void _autoPickMember() {
    if (forFamily.value && member.value == null && familyChoices.length == 1) member.value = familyChoices.first;
  }

  void addExpense(ExpenseDraft e) {
    expenses.add(e);
    errors.remove('expenses');
  }

  void removeExpense(int i) => expenses.removeAt(i);

  Future<void> addImage(ImageSource source) async {
    final f = await ImagePicker().pickImage(source: source, imageQuality: 75, maxWidth: 1600);
    if (f == null) return;
    images.add(base64Encode(await f.readAsBytes()));
    errors.remove('documents');
  }

  void removeImage(int i) => images.removeAt(i);

  bool _validate() {
    errors.clear();
    final t = type.value;
    if (t == null) errors['type'] = 'Medical type is required'.tr;
    if (t != null && !forFamily.value && !canSelf) {
      errors['member'] = selfDisabledReason!;
    } else if (forFamily.value && member.value == null) {
      errors['member'] = 'Pick the family member'.tr;
    } else if (forFamily.value && member.value != null && !familyChoices.any((f) => f.id == member.value!.id)) {
      errors['member'] = 'This medical type cannot be claimed for this family member'.tr;
    }
    if (t?.needsDays ?? false) {
      if (totalDays.text.trim().isEmpty) errors['days'] = 'Total days is required'.tr;
    }
    if ((t?.needsRoomCost ?? false) && Format.digits(roomCost.text) == null) errors['room'] = 'Room cost is required'.tr;
    if (documentDate.value == null) {
      errors['date'] = 'Document date is required'.tr;
    } else if (dateOnly(documentDate.value!).isBefore(firstDocumentDate)) {
      errors['date'] = 'The receipt must not be older than @maxDocumentAgeDays days'.trWith({'maxDocumentAgeDays': '$maxDocumentAgeDays'});
    }
    if ((t?.needsDiagnosis ?? false) && diagnosis.text.trim().isEmpty) errors['diagnosis'] = 'Diagnosis / remarks is required'.tr;
    if (expenses.isEmpty) errors['expenses'] = 'Add at least one medical expense'.tr;
    if (images.isEmpty) errors['documents'] = 'Upload the medical receipt'.tr;
    return errors.isEmpty;
  }

  /// Klaim aktif (Pending / Approved) dengan jenis, pasien, tanggal kuitansi dan total tagihan yang sama.
  /// Dicek dari riwayat yang sudah dimuat; API create_medical menolak hal yang sama.
  ModelMedicalClaim? _duplicate(ModelMedicalType t) {
    if (!Get.isRegistered<ControllerMedicalHistory>()) return null;
    final patient = forFamily.value ? member.value?.id : null;
    final date = DateFormat('yyyy-MM-dd').format(documentDate.value!);
    return Get.find<ControllerMedicalHistory>().items.firstWhereOrNull((c) =>
        const [AppStatus.pending, AppStatus.approved, AppStatus.approvedHr].contains(c.appStatus) &&
        c.idMedicalType == t.id &&
        (c.idKeluarga ?? '') == (patient ?? '') &&
        (c.tglDokumen ?? '').startsWith(date) &&
        c.billedAmount == total);
  }

  /// true selama pengajuan sedang dikirim: tombol Submit mati, ketukan kedua diabaikan.
  final isSubmitting = false.obs;

  Future<void> submit() async {
    if (isSubmitting.value) return;
    isSubmitting.value = true;
    try {
      await _submit();
    } finally {
      isSubmitting.value = false;
    }
  }

  /// Atasan belum diisi di HRIS: pengajuan ditolak server, jadi dijelaskan lebih dulu (sama dengan form cuti).
  bool get superiorMissing => types.any((t) => t.superiorMissing);

  static String get superiorMissingText => 'Your superior has not been set, so a medical claim cannot be requested. Please contact HRD to complete your employee data.'.tr;

  Future<void> _submit() async {
    if (superiorMissing) {
      await ConfirmDialog.info(title: 'Medical claim cannot be requested yet'.tr, message: superiorMissingText, type: ConfirmType.warning, icon: Icons.support_agent_outlined);
      return;
    }
    if (!_validate()) {
      CustomToast.error('Check the highlighted fields'.tr);
      jumpToError(errors.values);
      return;
    }
    final t = type.value!;
    final dup = _duplicate(t);
    if (dup != null) {
      await ConfirmDialog.info(
        title: 'Already claimed'.tr,
        message: 'You already sent this claim (No. @id, @status): same medical type, patient, receipt date and amount. Cancel that claim first if you need to send it again.'
            .trWith({'id': dup.id ?? '-', 'status': dup.appStatus.label}),
        type: ConfirmType.warning,
        icon: Icons.content_copy_rounded,
      );
      return;
    }
    final ok = await ConfirmDialog.show(
      title: 'Send this medical claim?'.tr,
      message: [
        '${t.name} · ${Format.rupiah(claimable)} · ${forFamily.value ? member.value?.name : 'Self'.tr}.',
        if (claimable != total)
          '${'Receipts total @total'.trWith({'total': Format.rupiah(total)})}'
              '${isProrated ? ', prorated to @percent% for the room cost'.trWith({'percent': '$proratePercent'}) : ''}'
              '${cappedByBalance ? ', limited by your balance'.tr : ''}.',
        ControllerApprover.to.flow(then: 'OM (Office Management) checks the receipt and gives final approval'.tr),
      ].join(' '),
      confirmText: 'Submit'.tr,
      cancelText: 'Check again'.tr,
      icon: Icons.medical_services_outlined,
    );
    if (!ok) return;
    LoadingDialog.show(message: 'Submitting medical claim request...'.tr);
    final (success, message) = await ServiceMedical().create(ModelMedicalClaim(
      idMedicalType: t.id,
      idKeluarga: forFamily.value ? member.value?.id : null,
      tglDokumen: DateFormat('yyyy-MM-dd').format(documentDate.value!),
      // Di ESS karyawan selalu bayar dulu (reimburse); pilihan dibayar perusahaan hanya di web-hris (OM)
      // Nilai untuk server, bukan label: jangan diterjemahkan (api hanya menerima Perusahaan / Employee)
      pembayaranMuka: 'Employee',
      diagnosa: t.needsDiagnosis ? diagnosis.text.trim() : '',
      hari: t.needsDays ? int.tryParse(totalDays.text.trim()) : null,
      actualBiayaKamar: t.needsRoomCost ? Format.digits(roomCost.text) : null,
      detail: [for (final e in expenses) MedicalClaimDetail(idExpense: e.type.id, jumlahKlaim: e.amount, deskripsi: e.description)],
      image: images.toList(),
    ));
    LoadingDialog.hide();
    if (!success) {
      CustomToast.error(message.isEmpty ? 'Failed to submit medical claim'.tr : message);
      return;
    }
    Get.back();
    findOrPutController(() => ControllerMedicalHistory()).load();
    findOrPutController(() => ControllerHome()).getDashboard();
    CustomToast.success(message.isEmpty ? 'Medical claim sent'.tr : message);
  }
}
