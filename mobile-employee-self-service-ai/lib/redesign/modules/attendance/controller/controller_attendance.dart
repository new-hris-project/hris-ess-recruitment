import 'package:mobile_employee_self_service/redesign/helper/form_jump.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/controller/controller_approver.dart';
import 'package:mobile_employee_self_service/redesign/modules/attendance/model/model_attendance.dart';
import 'package:mobile_employee_self_service/redesign/modules/attendance/services/service_attendance.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/services/service_leave.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Riwayat koreksi absen (canvas AttendanceHistory, AttendanceActions).
class ControllerAttendanceHistory extends GetxController {
  /// Attendance hanya di-approve atasan (final), jadi tanpa tahap HR.
  static const filters = ['All', 'Pending', 'Approved', 'Rejected', 'Canceled'];

  final isLoading = true.obs;
  final failed = false.obs;
  final items = <ModelAttendance>[].obs;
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
    final result = await ServiceAttendance().getTrnAttendance();
    if (requestId != _requestId) return;
    if (result != null) items.value = result;
    failed.value = result == null && items.isEmpty;
    isLoading.value = false;
  }

  List<ModelAttendance> get visible {
    final f = filters[filter.value];
    if (f == 'All') return items;
    final want = AppStatus.fromApi(f);
    return items.where((e) => e.appStatus == want).toList();
  }

  Future<void> cancel(ModelAttendance item, String reason) async {
    LoadingDialog.show(message: 'Canceling attendance...'.tr);
    final (success, message) = await ServiceAttendance().cancelAttendance(item.id ?? '', reason);
    LoadingDialog.hide();
    if (!success) {
      CustomToast.error(message.isEmpty ? 'Failed to cancel request'.tr : message);
      return;
    }
    CustomToast.success(message.isEmpty ? 'Request cancelled'.tr : message);
    await load();
  }
}

/// Form koreksi absen (canvas AttendanceForm, DatePicker, TimePicker).
class ControllerAttendanceForm extends GetxController {
  ControllerAttendanceForm({DateTime? date}) : _initialDate = date;

  final DateTime? _initialDate;

  final date = Rxn<DateTime>();
  final timeIn = Rxn<TimeOfDay>();
  final timeOut = Rxn<TimeOfDay>();
  final description = TextEditingController();

  final dateError = RxnString();
  final timeError = RxnString();
  final descriptionError = RxnString();

  /// Batas bawaan sebelum setting dari API terbaca (API create_attendance tetap jadi penentu).
  static const defaultMaxBackdateWorkingDays = 14;

  final holidays = <DateTime>[].obs;

  /// Setting perusahaan dari GET /attendance_correction_setting: batas hari mundur, kuota per bulan,
  /// dan rentang tanggal (sudah memperhitungkan shift dan bulan yang gajinya sudah diposting).
  final setting = Rxn<ModelAttendanceCorrectionSetting>();

  int get maxBackdateWorkingDays => setting.value?.maxDaysBack ?? defaultMaxBackdateWorkingDays;

  /// Koreksi hanya untuk hari sebelum hari ini.
  DateTime get lastDate => setting.value?.lastDate ?? dateOnly(DateTime.now()).subtract(const Duration(days: 1));

  /// Tanggal paling lama yang boleh dipilih. Tanpa setting dari API: hari kerja (Senin–Jumat selain libur)
  /// sesudahnya sampai hari ini paling banyak [maxBackdateWorkingDays].
  DateTime get firstDate {
    final fromApi = setting.value?.firstDate;
    if (fromApi != null) return fromApi;
    final today = dateOnly(DateTime.now());
    bool working(DateTime d) => d.weekday <= 5 && !holidays.any((h) => sameDay(h, d));
    var count = working(today) ? 1 : 0;
    var first = today.subtract(const Duration(days: 1));
    while (true) {
      final next = count + (working(first) ? 1 : 0);
      if (next > maxBackdateWorkingDays) return first;
      count = next;
      first = first.subtract(const Duration(days: 1));
    }
  }

  /// Kuota koreksi bulan berjalan, null kalau tidak dibatasi.
  String? get quotaNote {
    final s = setting.value;
    if (s?.maxCorrections == null) return null;
    final month = s!.periodStart == null ? 'this month'.tr : DateFormat('MMMM y').format(s.periodStart!);
    return 'You can correct up to @maxCorrections @days per month (used in @month: @usedInPeriod). A month whose salary is posted can no longer be corrected.'
        .trWith({'maxCorrections': '${s.maxCorrections}', 'days': s.maxCorrections == 1 ? 'day'.tr : 'days'.tr, 'month': month, 'usedInPeriod': '${s.usedInPeriod}'});
  }

  @override
  void onInit() {
    date.value = _initialDate;
    ServiceAttendance().getCorrectionSetting().then((s) => setting.value = s);
    ServiceLeave().getHoliday().then((h) => holidays.value = (h ?? []).map((x) => x.date).whereType<DateTime>().toList());
    description.addListener(() {
      if (descriptionError.value != null && description.text.trim().isNotEmpty) descriptionError.value = null;
    });
    super.onInit();
  }

  @override
  void onClose() {
    description.dispose();
    super.onClose();
  }

  int _m(TimeOfDay t) => t.hour * 60 + t.minute;

  /// Aturan aplikasi lama: tanggal, jam masuk, jam keluar dan keterangan wajib; jam keluar setelah jam masuk.
  bool _validate() {
    dateError.value = date.value == null
        ? 'Attendance date is required'.tr
        : !dateOnly(date.value!).isBefore(dateOnly(DateTime.now()))
            ? 'Attendance correction is only for days before today'.tr
            : dateOnly(date.value!).isBefore(firstDate) || dateOnly(date.value!).isAfter(lastDate)
                ? 'This day can no longer be corrected (up to @maxBackdateWorkingDays working days back, salary not yet posted)'.trWith({'maxBackdateWorkingDays': '$maxBackdateWorkingDays'})
                : null;
    if (timeIn.value == null || timeOut.value == null) {
      timeError.value = timeIn.value == null ? 'Time in is required'.tr : 'Time out is required'.tr;
    } else if (_m(timeOut.value!) < _m(timeIn.value!)) {
      timeError.value = 'Time out must be after time in'.tr;
    } else {
      timeError.value = null;
    }
    descriptionError.value = description.text.trim().isEmpty ? 'Description is required'.tr : null;
    return dateError.value == null && timeError.value == null && descriptionError.value == null;
  }

  /// "08:00" / "08:00:00" → menit sejak 00:00; null kalau tidak terbaca.
  static int? _minutes(String? v) {
    final p = (v ?? '').trim().split(':');
    if (p.length < 2) return null;
    final h = int.tryParse(p[0]), m = int.tryParse(p[1]);
    return h == null || m == null ? null : h * 60 + m;
  }

  static String _hhmm(String? v) {
    final m = _minutes(v);
    return m == null ? '-' : '${(m ~/ 60).toString().padLeft(2, '0')}:${(m % 60).toString().padLeft(2, '0')}';
  }

  /// Pengajuan lain (belum dibatalkan / ditolak, termasuk yang masih Pending) di tanggal yang sama
  /// dengan jam beririsan. Bersambung (08:00–12:00 lalu 12:00–17:00) boleh.
  ModelAttendance? _overlap(List<ModelAttendance> existing) {
    final day = DateFormat('yyyy-MM-dd').format(date.value!);
    final s = _m(timeIn.value!), e = _m(timeOut.value!);
    for (final x in existing) {
      if (const [AppStatus.canceled, AppStatus.rejected, AppStatus.rejectedHr].contains(x.appStatus)) continue;
      if ((x.date ?? '').length < 10 || x.date!.substring(0, 10) != day) continue;
      final xs = _minutes(x.timeIn), xe = _minutes(x.timeOut);
      if (xs == null || xe == null) continue;
      if ((s < xe && xs < e) || (s == xs && e == xe)) return x;
    }
    return null;
  }

  /// Atasan belum diisi di HRIS: pengajuan ditolak server, jadi dijelaskan lebih dulu (sama dengan form cuti).
  bool get superiorMissing => setting.value?.superiorMissing ?? false;

  static String get superiorMissingText => 'Your superior has not been set, so an attendance correction cannot be requested. Please contact HRD to complete your employee data.'.tr;

  Future<void> submit() async {
    if (superiorMissing) {
      await ConfirmDialog.info(title: 'Attendance correction cannot be requested yet'.tr, message: superiorMissingText, type: ConfirmType.warning, icon: Icons.support_agent_outlined);
      return;
    }
    if (!_validate()) {
      CustomToast.error('Check the highlighted fields'.tr);
      jumpToError([dateError.value, timeError.value, descriptionError.value]);
      return;
    }
    // Cek ke server, bukan cache riwayat: pengajuan bisa dibuat dari perangkat lain.
    LoadingDialog.show(message: 'Checking your requests...'.tr);
    final existing = await ServiceAttendance().getTrnAttendance();
    LoadingDialog.hide();
    if (existing == null) return;
    final clash = _overlap(existing);
    if (clash != null) {
      timeError.value = 'Overlaps your @status request (@from–@to). Pick a time that does not overlap.'
          .trWith({'status': clash.appStatus.label.toLowerCase(), 'from': _hhmm(clash.timeIn), 'to': _hhmm(clash.timeOut)});
      CustomToast.error('You already have an attendance request at this time'.tr);
      return;
    }
    final ok = await ConfirmDialog.show(
      title: 'Submit this attendance correction?'.tr,
      message: '@date · in @timeIn · out @timeOut. '.trWith({'date': DateFormat('EEE d MMM').format(date.value!), 'timeIn': formatTime24(timeIn.value), 'timeOut': formatTime24(timeOut.value)}) +
          ControllerApprover.to.flow(),
      confirmText: 'Submit'.tr,
      cancelText: 'Check again'.tr,
      icon: Icons.fingerprint_rounded,
    );
    if (!ok) return;
    LoadingDialog.show(message: 'Submitting correction...'.tr);
    final (success, message) = await ServiceAttendance().saveAttendance(ModelAttendance(
      date: DateFormat('yyyy-MM-dd').format(date.value!),
      timeIn: formatTime24(timeIn.value),
      timeOut: formatTime24(timeOut.value),
      deskripsi: description.text.trim(),
    ));
    LoadingDialog.hide();
    if (!success) {
      CustomToast.error(message.isEmpty ? 'Failed to submit correction'.tr : message);
      return;
    }
    Get.back();
    findOrPutController(() => ControllerAttendanceHistory()).load();
    CustomToast.success(message.isEmpty ? 'Attendance correction sent'.tr : message);
  }
}
