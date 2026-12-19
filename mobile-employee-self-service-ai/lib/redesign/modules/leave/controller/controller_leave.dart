import 'package:mobile_employee_self_service/redesign/helper/form_jump.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/controller/controller_approver.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/controller/controller_home.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/model/model_leave.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/services/service_leave.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Riwayat cuti (canvas LeaveHistory, LeaveActions).
class ControllerLeaveHistory extends GetxController {
  static const filters = ['All', 'Pending', 'Approved', 'Realized', 'Rejected', 'Canceled'];

  final isLoading = true.obs;
  final failed = false.obs;
  final items = <ModelLeave>[].obs;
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
    final result = await ServiceLeave().getTrnLeave();
    if (requestId != _requestId) return;
    // Pengajuan terbaru di atas (server juga sudah mengurutkan).
    if (result != null) {
      items.value = result..sort((a, b) => (Format.parse(b.createdAt) ?? DateTime(0)).compareTo(Format.parse(a.createdAt) ?? DateTime(0)));
    }
    failed.value = result == null && items.isEmpty;
    isLoading.value = false;
  }

  List<ModelLeave> get visible {
    final f = filters[filter.value];
    if (f == 'All') return items;
    final want = AppStatus.fromApi(f);
    return items.where((e) => e.appStatus == want).toList();
  }

  Future<void> cancel(ModelLeave item, String reason) async {
    LoadingDialog.show(message: item.canRequestCancel ? 'Sending cancellation request...'.tr : 'Canceling leave...'.tr);
    final (success, message) = await ServiceLeave().cancelLeave(item.id ?? '', item.idActivity ?? '', item.type, reason);
    LoadingDialog.hide();
    if (!success) {
      CustomToast.error(message.isEmpty ? 'Failed to cancel leave'.tr : message);
      return;
    }
    CustomToast.success(message.isEmpty ? 'Leave request cancelled'.tr : message);
    await load();
    findOrPutController(() => ControllerHome()).getDashboard();
  }
}

/// Form cuti (canvas LeaveForm, LeaveTypeSheet, SubmitConfirm, LeaveBorrow, LeaveDeduction).
class ControllerLeaveForm extends GetxController {
  static const int reasonMax = 500;

  final isLoading = true.obs;
  final types = <ModelLeaveType>[].obs;
  final holidays = <ModelHoliday>[].obs;

  final type = Rxn<ModelLeaveType>();
  final dates = <DateTime>[].obs;
  final month = DateTime.now().obs;
  final startTime = Rxn<TimeOfDay>();
  final endTime = Rxn<TimeOfDay>();
  final reason = TextEditingController();
  final reasonLength = 0.obs;

  /// Lampiran foto (base64), sama seperti aplikasi lama.
  final images = <String>[].obs;

  final typeError = RxnString();
  final dateError = RxnString();
  final timeError = RxnString();
  final reasonError = RxnString();
  final attachmentError = RxnString();

  @override
  void onInit() {
    reason.addListener(() {
      reasonLength.value = reason.text.length;
      if (reasonError.value != null && reason.text.trim().isNotEmpty) reasonError.value = null;
    });
    load();
    super.onInit();
  }

  @override
  void onClose() {
    reason.dispose();
    super.onClose();
  }

  Future<void> load() async {
    isLoading.value = true;
    final results = await Future.wait([ServiceLeave().getLeaveType(), ServiceLeave().getHoliday()]);
    types.value = (results[0] as List<ModelLeaveType>?) ?? [];
    holidays.value = (results[1] as List<ModelHoliday>?) ?? [];
    isLoading.value = false;
  }

  List<DateTime> get holidayDates => holidays.map((h) => h.date).whereType<DateTime>().toList();

  /// Saldo cuti tahunan dari Home (GET /dashboard), untuk "8 left".
  int? get annualLeft => findOrPutController(() => ControllerHome()).dashboard.value?.leave?.available;

  /// Jatah cuti tahunan per tahun ("Max 12 days a year").
  int? get annualTotal => findOrPutController(() => ControllerHome()).dashboard.value?.leave?.yearlyAmount;

  void pickType(ModelLeaveType t) {
    type.value = t;
    typeError.value = null;
    if (!t.needTime) {
      startTime.value = null;
      endTime.value = null;
    }
    // jenis dengan batas lebih pendek: hari yang sudah di luar batas dilepas, kalender kembali ke bulan terakhir yang boleh
    dates.removeWhere((d) => !isDateAllowed(d));
    if (DateTime(month.value.year, month.value.month).isAfter(lastDate)) month.value = lastDate;
  }

  /// Tanggal cuti paling awal: maksimal 14 hari ke belakang dari hari ini.
  DateTime get firstDate => dateOnly(DateTime.now()).subtract(const Duration(days: 14));

  /// Tanggal cuti paling akhir: 30 hari ke depan dari hari ini; lebih jauh untuk cuti panjang (days_ahead dari server).
  DateTime get lastDate {
    final now = DateTime.now();
    return DateTime(now.year, now.month, now.day + (type.value?.daysAhead ?? 30));
  }

  bool isDateAllowed(DateTime day) {
    final d = dateOnly(day);
    return !d.isBefore(firstDate) && !d.isAfter(lastDate);
  }

  void toggleDay(DateTime day) {
    final d = dateOnly(day);
    if (!isDateAllowed(d)) return;
    if (dates.any((x) => sameDay(x, d))) {
      dates.removeWhere((x) => sameDay(x, d));
    } else {
      dates.add(d);
    }
    dates.sort();
    dateError.value = null;
  }

  void clearDates() => dates.clear();

  Future<void> addImage(ImageSource source) async {
    final picker = ImagePicker();
    final files = source == ImageSource.camera
        ? [if (await picker.pickImage(source: source, imageQuality: 75, maxWidth: 1600) case final f?) f]
        : await picker.pickMultiImage(imageQuality: 75, maxWidth: 1600);
    for (final f in files) {
      images.add(base64Encode(await f.readAsBytes()));
    }
    if (images.isNotEmpty) attachmentError.value = null;
  }

  void removeImage(int index) => images.removeAt(index);

  bool _validate() {
    final t = type.value;
    typeError.value = t == null ? 'Leave type must be selected'.tr : null;
    dateError.value = dates.isEmpty ? 'Please select leave date'.tr : null;
    timeError.value = null;
    if (t != null && t.needTime) {
      if (startTime.value == null || endTime.value == null) {
        timeError.value = 'Start time and end time are required'.tr;
      } else if (_minutes(endTime.value!) <= _minutes(startTime.value!)) {
        timeError.value = 'End time must be after start time'.tr;
      }
    }
    reasonError.value = reason.text.trim().isEmpty ? 'Reason is required'.tr : null;
    attachmentError.value = (t?.needsAttachment ?? false) && images.isEmpty ? 'Attachment is required for @value'.trWith({'value': t?.name ?? 'this leave type'.tr}) : null;
    return [typeError, dateError, timeError, reasonError, attachmentError].every((e) => e.value == null);
  }

  int _minutes(TimeOfDay t) => t.hour * 60 + t.minute;

  /// Cek saldo untuk cuti tahunan (aturan aplikasi lama, controller_leave_request.dart):
  /// cukup → lanjut; kurang tapi masih bisa pinjam → konfirmasi pinjam; lebih → peringatan potong gaji.
  Future<bool> _checkBalance() async {
    final t = type.value!;
    if (t.isUnpaid && !t.canUnpaidLeave) return _unpaidNotSet();
    if (!t.usesAnnualBalance) return true;
    final requested = dates.length;
    final left = t.maxDay ?? 0;
    final maxBorrow = t.maxPinjamCuti ?? 0;
    if (requested <= left) return true;
    final shortage = requested - left;
    if (shortage <= maxBorrow) {
      return ConfirmDialog.show(
        title: 'Borrow leave from next year?'.tr,
        message: "This request is @requested @requestedDays but you have @left @leftDays left. You will borrow @shortage @shortageDays from next year's leave."
            .trWith({'requested': '$requested', 'requestedDays': _days(requested), 'left': '$left', 'leftDays': _days(left), 'shortage': '$shortage', 'shortageDays': _days(shortage)}),
        confirmText: 'Continue'.tr,
        cancelText: 'Change dates'.tr,
        type: ConfirmType.warning,
        icon: Icons.event_outlined,
      );
    }
    final deduction = shortage - maxBorrow;
    if (!t.canUnpaidLeave) return _unpaidNotSet();
    return ConfirmDialog.show(
      title: '@deduction @value will be deducted from salary'.trWith({'deduction': '$deduction', 'value': _days(deduction)}),
      message: deduction == 1
          ? 'Your leave exceeds your available balance, including what you can borrow. 1 day is unpaid.'.tr
          : 'Your leave exceeds your available balance, including what you can borrow. @deduction days are unpaid.'.trWith({'deduction': '$deduction'}),
      confirmText: 'Continue'.tr,
      cancelText: 'Change dates'.tr,
      type: ConfirmType.danger,
      icon: Icons.warning_amber_rounded,
    );
  }

  /// Penyetuju cuti potong gaji belum di-setting untuk perusahaan/lokasi karyawan (`can_unpaid_leave` = false).
  Future<bool> _unpaidNotSet() async {
    await ConfirmDialog.info(
      title: 'Unpaid leave is not available'.tr,
      message: ('This request needs unpaid leave, but no approver has been set for your company and location. '
          'Please contact HR, or change your dates.').tr,
      type: ConfirmType.warning,
      icon: Icons.support_agent_outlined,
    );
    return false;
  }

  static String _days(int n) => n == 1 ? 'day'.tr : 'days'.tr;

  /// Ada hari potong gaji: jenis Cuti Potong Gaji, atau cuti tahunan melebihi saldo + batas pinjam. Dipakai teks alur
  /// approval di form (ikut berubah saat tanggal dipilih) dan dialog submit, supaya penyetuju potong gaji sudah terlihat.
  bool get hasUnpaidDays {
    final t = type.value;
    if (t == null) return false;
    return t.isUnpaid || (t.usesAnnualBalance && dates.length > (t.maxDay ?? 0) + (t.maxPinjamCuti ?? 0));
  }

  String get summary {
    final t = type.value;
    final range = dates.isEmpty ? '' : Format.dateRange(DateFormat('yyyy-MM-dd').format(dates.first), DateFormat('yyyy-MM-dd').format(dates.last));
    final length = t?.needTime == true && startTime.value != null && endTime.value != null
        ? '${formatTime24(startTime.value)} – ${formatTime24(endTime.value)}'
        : '${dates.length} ${_days(dates.length)}';
    return [t?.name, range, length].where((s) => s != null && s.isNotEmpty).join(' · ');
  }

  /// Atasan belum diisi di HRIS (`superior_missing` dari GET /leave_type): pengajuan ditolak server, jadi dijelaskan lebih dulu.
  bool get superiorMissing => types.any((t) => t.superiorMissing);

  static String get superiorMissingText => 'Your superior has not been set, so leave cannot be requested. Please contact HRD to complete your employee data.'.tr;

  Future<void> submit() async {
    if (superiorMissing) {
      await ConfirmDialog.info(title: 'Leave cannot be requested yet'.tr, message: superiorMissingText, type: ConfirmType.warning, icon: Icons.support_agent_outlined);
      return;
    }
    if (!_validate()) {
      CustomToast.error('Check the highlighted fields'.tr);
      jumpToError([typeError.value, dateError.value, timeError.value, reasonError.value, attachmentError.value]);
      return;
    }
    if (!await _checkBalance()) return;
    final unpaid = hasUnpaidDays;
    final ok = await ConfirmDialog.show(
      title: 'Submit this leave request?'.tr,
      message: '$summary. ${ControllerApprover.to.flow(unpaid: unpaid)}',
      confirmText: 'Yes, submit'.tr,
      cancelText: 'Check again'.tr,
      icon: Icons.send_outlined,
    );
    if (!ok) return;

    LoadingDialog.show(message: 'Submitting leave...'.tr);
    final t = type.value!;
    final (success, message) = await ServiceLeave().saveLeave(ModelLeave(
      reason: reason.text.trim(),
      dates: dates.map((d) => DateFormat('yyyy-MM-dd').format(d)).toList(),
      startTime: t.needTime ? formatTime24(startTime.value) : null,
      endTime: t.needTime ? formatTime24(endTime.value) : null,
      idActivity: t.id,
      image: images.toList(),
    ));
    LoadingDialog.hide();
    if (!success) {
      CustomToast.error(message.isEmpty ? 'Failed to submit leave'.tr : message);
      return;
    }
    Get.back();
    findOrPutController(() => ControllerLeaveHistory()).load();
    findOrPutController(() => ControllerHome()).getDashboard();
    CustomToast.success(message.isEmpty ? 'Leave request sent'.tr : message);
  }
}
