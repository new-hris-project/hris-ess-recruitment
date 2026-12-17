import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/config/app_routes.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/controller/controller_approver.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/services/service_remind.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/controller/controller_home.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/controller/controller_leave.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/model/model_leave.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/screen/screen_leave_form.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Riwayat cuti (canvas LeaveHistory): sisa saldo di header, tombol ke Leave dashboard, filter status, kartu per bulan,
/// tombol "New leave".
class ScreenLeaveHistory extends StatelessWidget {
  ScreenLeaveHistory({super.key});

  final controller = findOrPutController(() => ControllerLeaveHistory());
  final home = findOrPutController(() => ControllerHome());

  void _actions(ModelLeave item) {
    EssBottomSheet.show(
      title: 'Leave actions'.tr,
      subtitle: [item.activityName, _range(item), item.appStatus.label].whereType<String>().join(' · '),
      child: Column(children: [
        if (item.image.isNotEmpty)
          EssActionRow(icon: Icons.attach_file_rounded, label: item.image.length == 1 ? 'View attachment'.tr : 'View attachments (@imageCount)'.trWith({'imageCount': '${item.image.length}'}), onTap: () {
            Get.back();
            FileService.openAll(item.image);
          }),
        // Pending: ingatkan atasan (hanya pengajuan yang masih menunggu, bukan permintaan pembatalan).
        if (item.appStatus.isCancelable && ServiceRemind.canRemind(item.type, item.id, waiting: true))
          RemindActionRow(type: item.type!, id: item.id!, onDone: Get.back, refresh: controller.load),
        // Pending: langsung batal. Sudah di-approve dan belum dimulai: atasan harus menyetujui pembatalannya.
        if (item.appStatus.isCancelable || item.canRequestCancel)
          EssActionRow(
            icon: Icons.cancel_outlined,
            label: item.canRequestCancel ? 'Request cancellation'.tr : 'Cancel request'.tr,
            danger: true,
            onTap: () async {
              Get.back();
              final approved = item.canRequestCancel;
              final reason = await ReasonDialog.cancel(
                title: approved ? 'Ask to cancel this leave?'.tr : 'Cancel this leave request?'.tr,
                subtitle: [item.activityName, _range(item)].whereType<String>().join(' · '),
              );
              if (reason == null) return;
              final ok = await ConfirmDialog.show(
                title: approved ? 'Ask to cancel this leave?'.tr : 'Cancel this leave request?'.tr,
                message: approved
                    ? 'This leave is already approved, so @leader has to approve the cancellation. It stays approved until then.'.trWith({'leader': ControllerApprover.to.leader})
                    : 'Your leader is told the request was cancelled and your leave balance returns. This cannot be undone.'.tr,
                confirmText: approved ? 'Send request'.tr : 'Cancel request'.tr,
                cancelText: 'Keep leave'.tr,
                type: ConfirmType.danger,
                icon: Icons.cancel_outlined,
              );
              if (ok) controller.cancel(item, reason);
            },
          ),
      ]),
    );
  }

  static String _range(ModelLeave l) {
    final d = l.sortedDates;
    if (d.isEmpty) return '-';
    final f = DateFormat('EEE d MMM');
    final last = DateFormat('EEE d MMM y');
    if (d.length == 1) return last.format(d.first);
    return '${f.format(d.first)} – ${last.format(d.last)}';
  }

  static String _duration(ModelLeave l) {
    if (l.isHourly) {
      final s = parseTime(l.startTime), e = parseTime(l.endTime);
      if (s != null && e != null) {
        final mins = (e.hour * 60 + e.minute) - (s.hour * 60 + s.minute);
        final h = mins ~/ 60, m = mins % 60;
        return [if (h > 0) h == 1 ? '1 hour'.tr : '@h hours'.trWith({'h': '$h'}), if (m > 0) '@m min'.trWith({'m': '$m'})].join(' ');
      }
    }
    final n = l.dates.length;
    return n == 1 ? '1 day'.tr : '@days days'.trWith({'days': '$n'});
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final leave = home.dashboard.value?.leave;
      final list = controller.visible;
      // Bulan terbaru di atas, seperti daftar trip: cuti yang akan datang tidak tenggelam di bawah yang lama.
      DateTime? month(ModelLeave l) => switch (l.sortedDates.firstOrNull) { final d? => DateTime(d.year, d.month), null => null };
      final months = {for (final l in list) month(l)}.toList()..sort((a, b) => a == null ? 1 : (b == null ? -1 : b.compareTo(a)));
      final groups = <String, List<ModelLeave>>{for (final m in months) m == null ? 'Other' : DateFormat('MMMM y').format(m): []};
      for (final l in list) {
        final first = l.sortedDates.firstOrNull;
        groups[first == null ? 'Other' : DateFormat('MMMM y').format(first)]!.add(l);
      }

      return EssScaffold(
        onRefresh: () async {
          await controller.load();
          await home.getDashboard();
        },
        floatingAction: EssFab(label: 'New leave'.tr, onPressed: () => Get.to(() => ScreenLeaveForm())),
        header: EssHeader(
          eyebrow: 'Request & submissions'.tr,
          title: 'Leave'.tr,
          subtitle: leave == null ? null : 'Annual leave · @available of @amount days available'.trWith({'available': '${leave.available}', 'amount': '${leave.amount}'}),
          // Rincian saldo (per periode, expired, debt) ada di Leave dashboard.
          actions: [EssHeaderPill(label: 'Leave dashboard'.tr, onTap: () => Get.toNamed(AppRoutes.leaveDashboard))],
          bottom: EssChipBar(
            labels: ControllerLeaveHistory.filters,
            selected: controller.filter.value,
            onDark: true,
            onSelected: (i) => controller.filter.value = i,
          ),
        ),
        children: [
          if (controller.isLoading.value)
            const LoadingView(count: 3, itemHeight: 150)
          else if (controller.failed.value)
            ErrorView(title: "Couldn't load your leave".tr, onRetry: controller.load)
          else if (list.isEmpty)
            EmptyView(
              title: controller.filter.value == 0 ? 'No leave requests yet'.tr : 'Nothing here'.tr,
              message: leave == null ? null : 'You have @available days of annual leave this year.'.trWith({'available': '${leave.available}'}),
              icon: Icons.event_available_outlined,
              actionLabel: 'Request leave'.tr,
              onAction: () => Get.to(() => ScreenLeaveForm()),
            )
          else
            for (final g in groups.entries) ...[
              EssSectionLabel(g.key),
              for (final l in g.value) _LeaveCard(item: l, onMore: l.appStatus.isCancelable || l.canRequestCancel ? () => _actions(l) : null),
            ],
          SizedBox(height: 72.sp),
        ],
      );
    });
  }
}

class _LeaveCard extends StatelessWidget {
  const _LeaveCard({required this.item, this.onMore});

  final ModelLeave item;
  final VoidCallback? onMore;

  @override
  Widget build(BuildContext context) {
    // /approver loads after the first cards are built: rebuild when it arrives so "your leader" becomes the real name.
    return Obx(() {
      ControllerApprover.to.approver.value;
      return _card();
    });
  }

  Widget _card() {
    final status = item.appStatus;
    final created = Format.parse(item.createdAt);
    final range = ScreenLeaveHistory._range(item);
    final footnote = switch (status) {
      AppStatus.rejected || AppStatus.rejectedHr => item.rejectedReason,
      AppStatus.canceled => item.canceledReason,
      AppStatus.cancelRequested => 'Waiting for @leader to approve the cancellation'.trWith({'leader': ControllerApprover.to.leader}),
      // Sama dengan Medical / Attendance: siapa yang sedang ditunggu. Approved Leader = hari potong gaji menunggu penyetujunya.
      AppStatus.pending => 'Waiting @leader'.trWith({'leader': ControllerApprover.to.leader}),
      AppStatus.approvedLeader => 'Waiting @leader'.trWith({'leader': ControllerApprover.to.unpaidApproverLabel ?? 'unpaid leave approval'.tr}),
      _ => created == null ? null : 'Requested @value'.trWith({'value': DateFormat('d MMM').format(created)}),
    };

    return EssRequestCard(
      icon: item.isHourly ? Icons.schedule_outlined : Icons.event_outlined,
      iconColor: item.isHourly ? appWarning : appBlue,
      iconBackground: item.isHourly ? appWarningSoft : appBlueSoft,
      title: item.activityName ?? 'Leave'.tr,
      subtitle: item.isHourly ? '$range · ${Format.hm(item.startTime)} – ${Format.hm(item.endTime)}' : range,
      onMore: onMore,
      rows: [
        ('Duration'.tr, ScreenLeaveHistory._duration(item)),
        if (item.borrowedDays > 0) ('Debt'.tr, '@borrowedDays @value borrowed from next year'.trWith({'borrowedDays': '${item.borrowedDays}', 'value': item.borrowedDays == 1 ? 'day' : 'days'})),
        if (item.unpaidDays > 0) ('Unpaid'.tr, '@unpaidDays @value deducted from salary'.trWith({'unpaidDays': '${item.unpaidDays}', 'value': item.unpaidDays == 1 ? 'day' : 'days'})),
        ('Reason'.tr, item.reason),
        ...item.decidedBy.rows,
        if (status == AppStatus.cancelRequested) ('Cancel reason'.tr, item.cancelRequestReason),
        if (item.decidedBy.cancelRejectedBy != null && status != AppStatus.cancelRequested) ('Leader note'.tr, item.cancelRejectedReason),
      ],
      extra: [
        if (item.image.isNotEmpty)
          Padding(
            padding: EdgeInsets.only(top: 3.sp),
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              SizedBox(width: 92.sp, child: Text('Attachment'.tr, style: AppText.label)),
              Expanded(
                child: Wrap(spacing: 10.sp, children: [
                  for (var i = 0; i < item.image.length; i++)
                    InkWell(
                      onTap: () => FileService.open(item.image[i], index: i, total: item.image.length),
                      child: Padding(
                        padding: EdgeInsets.symmetric(vertical: 2.sp),
                        child: Text('File @value'.trWith({'value': '${i + 1}'}), style: AppText.label.copyWith(color: appBlue, fontWeight: FontWeight.w500)),
                      ),
                    ),
                ]),
              ),
            ]),
          ),
      ],
      status: status,
      statusText: item.status,
      footnote: footnote,
      footnoteBelow: true,
    );
  }
}
