import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/controller/controller_approver.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/services/service_remind.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/widgets/approver_note.dart';
import 'package:mobile_employee_self_service/redesign/modules/attendance/controller/controller_attendance.dart';
import 'package:mobile_employee_self_service/redesign/modules/attendance/model/model_attendance.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Riwayat koreksi absen (canvas AttendanceHistory): filter status, kartu per bulan, tombol "Apply".
class ScreenAttendanceHistory extends StatelessWidget {
  ScreenAttendanceHistory({super.key});

  final controller = findOrPutController(() => ControllerAttendanceHistory());

  void _actions(ModelAttendance item) {
    final day = _day(item.date);
    EssBottomSheet.show(
      title: 'Attendance actions'.tr,
      subtitle: '$day · ${item.appStatus.label}',
      child: Column(children: [
        if (ServiceRemind.canRemind('attendance', item.id, waiting: true))
          RemindActionRow(type: 'attendance', id: item.id!, onDone: Get.back, refresh: controller.load),
        EssActionRow(
        icon: Icons.cancel_outlined,
        label: 'Cancel request'.tr,
        danger: true,
        onTap: () async {
          Get.back();
          final reason = await ReasonDialog.cancel(title: 'Cancel this attendance request?'.tr, subtitle: 'Attendance · @day'.trWith({'day': day}));
          if (reason == null) return;
          final ok = await ConfirmDialog.show(
            title: 'Cancel this attendance request?'.tr,
            message: 'Your leader is told the request was cancelled. This cannot be undone.'.tr,
            confirmText: 'Cancel request'.tr,
            cancelText: 'Keep request'.tr,
            type: ConfirmType.danger,
            icon: Icons.cancel_outlined,
          );
          if (ok) controller.cancel(item, reason);
        },
      ),
      ]),
    );
  }

  static String _day(String? date) {
    final d = Format.parse(date);
    return d == null ? (date ?? '-') : DateFormat('EEE d MMM y').format(d);
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final list = controller.visible;
      final groups = <String, List<ModelAttendance>>{};
      for (final a in list) {
        final d = Format.parse(a.date);
        groups.putIfAbsent(d == null ? 'Other' : DateFormat('MMMM y').format(d), () => []).add(a);
      }
      return EssScaffold(
        onRefresh: controller.load,
        floatingAction: EssFab(label: 'Apply'.tr, onPressed: () => Get.to(() => ScreenAttendanceForm())),
        header: EssHeader(
          eyebrow: 'Time management'.tr,
          title: 'Attendance Correction'.tr,
          subtitle: 'Fix a missing or wrong check-in / check-out'.tr,
          bottom: EssChipBar(
            labels: ControllerAttendanceHistory.filters,
            selected: controller.filter.value,
            onDark: true,
            onSelected: (i) => controller.filter.value = i,
          ),
        ),
        children: [
          if (controller.isLoading.value)
            const LoadingView(count: 3, itemHeight: 150)
          else if (controller.failed.value)
            ErrorView(title: "Couldn't load your requests".tr, onRetry: controller.load)
          else if (list.isEmpty)
            EmptyView(
              title: controller.filter.value == 0 ? 'No attendance requests yet'.tr : 'Nothing here'.tr,
              message: 'Missed a check-in or check-out? Apply a correction.'.tr,
              icon: Icons.fingerprint_rounded,
              actionLabel: 'Apply correction'.tr,
              onAction: () => Get.to(() => ScreenAttendanceForm()),
            )
          else
            for (final g in groups.entries) ...[
              EssSectionLabel(g.key),
              for (final a in g.value)
                Builder(builder: (_) {
                  final status = a.appStatus;
                  final created = Format.parse(a.createdAt);
                  final footnote = switch (status) {
                    AppStatus.rejected => a.rejectedSuperiorReason,
                    AppStatus.rejectedHr => a.rejectedHrdReason ?? a.rejectedSuperiorReason,
                    AppStatus.canceled => a.canceledReason,
                    AppStatus.pending => 'Waiting @leader'.trWith({'leader': ControllerApprover.to.leader}),
                    // Final setelah atasan approve: kalender Activity sudah diperbarui.
                    AppStatus.approved || AppStatus.approvedHr => 'Done'.tr,
                    _ => null,
                  };
                  return EssRequestCard(
                    icon: Icons.fingerprint_rounded,
                    iconColor: appGreen,
                    iconBackground: appGreenSoft,
                    title: _day(a.date),
                    subtitle: created == null ? null : 'Requested @value'.trWith({'value': DateFormat('EEE d MMM').format(created)}),
                    onMore: status.isCancelable ? () => _actions(a) : null,
                    rows: [
                      ('Time in'.tr, _hm(a.timeIn)),
                      ('Time out'.tr, _hm(a.timeOut)),
                      // Shift hari itu dan terlambat / pulang awal terhadapnya (approve menulis Terlambat bila lewat jam masuk)
                      if (a.shift != null) ('Shift'.tr, a.shift),
                      if (a.lateMinutes > 0) ('Late'.tr, '@value min late'.trWith({'value': '${a.lateMinutes}'})),
                      if (a.earlyMinutes > 0) ('Left early'.tr, '@early min early'.trWith({'early': '${a.earlyMinutes}'})),
                      ('Description'.tr, a.deskripsi),
                      ...a.decidedBy.rows,
                    ],
                    status: status,
                    statusText: a.status,
                    footnote: footnote,
                  );
                }),
            ],
          SizedBox(height: 72.sp),
        ],
      );
    });
  }
}

/// Form koreksi absen (canvas AttendanceForm). `date` diisi kalau dibuka dari kalender Activity.
class ScreenAttendanceForm extends StatelessWidget {
  ScreenAttendanceForm({super.key, DateTime? date}) : controller = Get.put(ControllerAttendanceForm(date: date));

  final ControllerAttendanceForm controller;

  Future<void> _pickDate() async {
    final d = await DatePickerSheet.show(
      title: 'Attendance date'.tr,
      subtitle: 'Days before today, up to @maxBackdateWorkingDays working days back'.trWith({'maxBackdateWorkingDays': '${controller.maxBackdateWorkingDays}'}),
      initial: controller.date.value,
      firstDate: controller.firstDate,
      lastDate: controller.lastDate,
      holidays: controller.holidays,
    );
    if (d != null) {
      controller.date.value = d;
      controller.dateError.value = null;
    }
  }

  Future<void> _pickTime(bool isIn) async {
    final t = await TimePickerSheet.show(
      title: isIn ? 'Time in'.tr : 'Time out'.tr,
      subtitle: controller.date.value == null ? null : Format.longDate(controller.date.value!),
      initial: isIn ? (controller.timeIn.value ?? const TimeOfDay(hour: 8, minute: 0)) : (controller.timeOut.value ?? const TimeOfDay(hour: 17, minute: 0)),
    );
    if (t == null) return;
    if (isIn) {
      controller.timeIn.value = t;
    } else {
      controller.timeOut.value = t;
    }
    controller.timeError.value = null;
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final d = controller.date.value;
      return EssScaffold(
        header: EssHeader(
          leading: EssHeaderLeading.close,
          bright: true,
          eyebrow: 'Attendance correction'.tr,
          titleWidget: Text(d == null ? 'Pick a day'.tr : DateFormat('EEE d MMM').format(d), style: AppText.hero),
          subtitle: 'Fix a missing or wrong check-in / check-out'.tr,
        ),
        bottomBar: EssBottomBar(children: [EssButton(label: 'Submit correction'.tr, onPressed: controller.submit)]),
        children: [
          if (controller.superiorMissing) EssInfoNote(ControllerAttendanceForm.superiorMissingText, icon: Icons.support_agent_outlined, top: 0, bottom: 6.sp),
          EssPickerRow(
            label: 'Attendance date'.tr,
            required: true,
            value: d == null ? null : DateFormat('EEE d MMM y').format(d),
            placeholder: 'Pick a day'.tr,
            error: controller.dateError.value,
            onTap: _pickDate,
          ),
          Container(
            decoration: BoxDecoration(border: Border(bottom: BorderSide(color: controller.timeError.value != null ? appDanger : appLine))),
            child: Row(children: [
              Expanded(child: _TimeTile(label: 'Time in *'.tr, value: controller.timeIn.value, onTap: () => _pickTime(true))),
              SizedBox(width: 12.sp),
              Expanded(child: _TimeTile(label: 'Time out *'.tr, value: controller.timeOut.value, onTap: () => _pickTime(false))),
            ]),
          ),
          if (controller.timeError.value != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(controller.timeError.value!, style: AppText.caption.copyWith(color: appDanger))),
          EssTextField(
            label: 'Description'.tr,
            required: true,
            hint: 'Enter description...'.tr,
            controller: controller.description,
            maxLines: 3,
            error: controller.descriptionError.value,
          ),
          if (controller.quotaNote != null) EssInfoNote(controller.quotaNote!),
          if (!controller.superiorMissing) ApproverNote(suffix: 'Your activity calendar updates once approved.'.tr),
        ],
      );
    });
  }
}

class _TimeTile extends StatelessWidget {
  const _TimeTile({required this.label, required this.value, required this.onTap});

  final String label;
  final TimeOfDay? value;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: EdgeInsets.symmetric(vertical: 14.sp),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(label, style: AppText.label),
          SizedBox(height: 4.sp),
          Text(value == null ? '--:--' : formatTime24(value), style: AppText.input.copyWith(fontWeight: FontWeight.w500, color: value == null ? appTextFaint : appInk)),
        ]),
      ),
    );
  }
}

/// "08:10:00" → "08:10".
String? _hm(String? t) => t == null || t.length < 5 ? t : t.substring(0, 5);
