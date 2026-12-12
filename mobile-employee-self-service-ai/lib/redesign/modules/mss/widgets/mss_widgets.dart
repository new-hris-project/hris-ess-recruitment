import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/widgets/home_widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/controller/controller_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/model/model_mss.dart';

/// Tile lebar di header tab MSS (canvas Mss: Face Card, PTK): ikon, nama, lalu badge merah atau titik "In development".
class MssHeaderTile extends StatelessWidget {
  const MssHeaderTile({super.key, required this.icon, required this.label, required this.onTap, this.badge = 0, this.badgeLabel, this.inDevelopment = false});

  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final int badge;

  /// Dibacakan screen reader untuk badge ("1 PTK in review").
  final String? badgeLabel;
  final bool inDevelopment;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: appTileSurface,
      borderRadius: BorderRadius.circular(14.sp),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(14.sp),
        child: Container(
          height: 52.sp,
          padding: EdgeInsets.symmetric(horizontal: 12.sp),
          child: Row(children: [
            Container(
              width: 30.sp,
              height: 30.sp,
              decoration: BoxDecoration(color: appInk, borderRadius: BorderRadius.circular(8.sp)),
              child: Icon(icon, size: 16.sp, color: appWhite),
            ),
            SizedBox(width: 10.sp),
            Expanded(child: Text(label, overflow: TextOverflow.ellipsis, style: AppText.bodyStrong.copyWith(fontWeight: FontWeight.w600))),
            if (inDevelopment) const EssDevDot(),
            if (badge > 0)
              Semantics(
                label: badgeLabel,
                excludeSemantics: badgeLabel != null,
                child: Container(
                  constraints: BoxConstraints(minWidth: 20.sp),
                  height: 20.sp,
                  alignment: Alignment.center,
                  padding: EdgeInsets.symmetric(horizontal: 5.sp),
                  decoration: BoxDecoration(color: appDangerBright, borderRadius: BorderRadius.circular(radiusPill)),
                  child: Text('$badge', style: AppText.badge.copyWith(fontSize: 11.sp, color: appWhite)),
                ),
              ),
          ]),
        ),
      ),
    );
  }
}

/// Judul seksi dengan aksi di kanan ("Pending approvals · View all 4").
class MssSectionTitle extends StatelessWidget {
  const MssSectionTitle(this.title, {super.key, this.action, this.onAction});

  final String title;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(top: 22.sp, bottom: 6.sp),
      child: Row(children: [
        Expanded(child: Text(title, style: AppText.title.copyWith(fontWeight: FontWeight.w500))),
        if (action != null)
          TextButton(
            onPressed: onAction,
            style: TextButton.styleFrom(padding: EdgeInsets.symmetric(horizontal: 4.sp), minimumSize: Size(44.sp, 36.sp)),
            child: Text(action!, style: AppText.label.copyWith(color: appBlueBright)),
          ),
      ]),
    );
  }
}

/// Satu anggota tim: avatar, nama, keterangan, badge status (canvas Team status / Team directory).
class MssMemberRow extends StatelessWidget {
  const MssMemberRow({super.key, required this.member, this.detail, this.onTap});

  final ModelTeamMember member;

  /// Teks baris kedua; kalau null dibuat dari jam masuk/keluar dan lokasi.
  final String? detail;
  final VoidCallback? onTap;

  static String describe(ModelTeamMember m) {
    switch (m.state) {
      case TeamState.present:
      case TeamState.late:
        return ['In @value · Out @value2'.trWith({'value': m.checkIn ?? '-', 'value2': m.checkOut ?? '–'}), m.city].whereType<String>().where((s) => s.isNotEmpty).join(' · ');
      case TeamState.leave:
        return 'On leave'.tr;
      case TeamState.trip:
        return ['Business Trip'.tr, m.city].whereType<String>().where((s) => s.isNotEmpty).join(' · ');
      case TeamState.absent:
        return 'Absent'.tr;
      case TeamState.none:
        return 'Day off'.tr;
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = member.state;
    return InkWell(
      onTap: onTap,
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 10.sp),
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
        child: Row(children: [
          EssAvatar(initials: EssAvatar.initialsOf(member.name), size: 38),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(member.name ?? '-', style: AppText.bodyStrong, maxLines: 1, overflow: TextOverflow.ellipsis),
              Text(detail ?? describe(member), style: AppText.caption, maxLines: 1, overflow: TextOverflow.ellipsis),
            ]),
          ),
          SizedBox(width: 8.sp),
          EssBadge(label: s.label, color: s.color, background: s.background),
        ]),
      ),
    );
  }
}

/// Kartu permintaan yang menunggu (canvas ApprovalList / Mss · Pending approvals).
class MssApprovalCard extends StatelessWidget {
  const MssApprovalCard({super.key, required this.item, required this.onApprove, required this.onReject, this.onTap});

  final ModelApprovalItem item;
  final VoidCallback onApprove;
  final VoidCallback onReject;
  final VoidCallback? onTap;

  static List<(String, String?)> rowsOf(ModelApprovalItem a) {
    switch (a.kind) {
      case ApprovalKind.leave:
      case ApprovalKind.permission:
        return [
          ('Type'.tr, a.activityName),
          if (a.finalStage) ('Approval'.tr, 'Leader approved · your unpaid leave approval'.tr),
          if (a.cancelStage) ('Approval'.tr, 'Already approved · employee asks to cancel it'.tr),
          if (a.cancelStage) ('Cancel reason'.tr, a.cancelReason),
          ('Date'.tr, Format.dateRange(a.startDate, a.endDate)),
          if (a.startTime != null) ('Time'.tr, '${Format.hm(a.startTime)} – ${Format.hm(a.endTime)}'),
          ('Notes'.tr, a.deskripsi),
        ];
      case ApprovalKind.trip:
        if (a.isDinasReschedule) return [('Item'.tr, a.rescheduleItem), ('Route'.tr, a.route), ('Now'.tr, a.rescheduleFrom), ('New'.tr, a.rescheduleTo), ('Reason'.tr, a.requestReason)];
        if (a.isDinasCancellation) return [('Requester'.tr, a.requesterName), ('Cancel'.tr, 'Whole trip'.tr), ('Route'.tr, a.route), ('Date'.tr, Format.dateRange(a.startDate, a.endDate)), ('Reason'.tr, a.requestReason)];
        return [('Requester'.tr, a.requesterName), ('Route'.tr, a.route), ('Date'.tr, Format.dateRange(a.startDate, a.endDate)), ('Purpose'.tr, a.purpose)];
      case ApprovalKind.medical:
        return [
          ('Type'.tr, [a.claimType, (a.namaKeluarga ?? '').isEmpty ? 'Self'.tr : a.namaKeluarga].whereType<String>().join(' · ')),
          ('Amount'.tr, a.claimAmount == null ? null : Format.rupiah(a.claimAmount)),
          ('Diagnosis'.tr, a.diagnosa),
          ('Stay'.tr, medicalStayOf(a)),
        ];
      case ApprovalKind.attendance:
        return [
          ('Date'.tr, Format.dayMonth(a.startDate)),
          ('Time'.tr, [if (a.startTime != null) 'in @startTime'.trWith({'startTime': Format.hm(a.startTime)}), if (a.endTime != null) 'out ${Format.hm(a.endTime)}'].join(' · ')),
          ('Shift'.tr, a.shift),
          if (a.lateMinutes > 0) ('Late'.tr, '@value min late'.trWith({'value': '${a.lateMinutes}'})),
          if (a.earlyMinutes > 0) ('Left early'.tr, '@early min early'.trWith({'early': '${a.earlyMinutes}'})),
          ('Notes'.tr, a.deskripsi),
        ];
    }
  }

  @override
  Widget build(BuildContext context) {
    final k = item.kind;
    final rows = rowsOf(item).where((r) => (r.$2 ?? '').isNotEmpty).toList();
    return EssCard(
      onTap: onTap,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          EssAvatar(initials: EssAvatar.initialsOf(item.nama), size: 38),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(item.nama ?? '-', style: AppText.bodyStrong, maxLines: 1, overflow: TextOverflow.ellipsis),
              if ((item.requestDate ?? '').isNotEmpty) Text('Requested @value'.trWith({'value': Format.dayMonth(item.requestDate)}), style: AppText.caption),
            ]),
          ),
          SizedBox(width: 8.sp),
          if (item.requestLabel != null) ...[EssBadge(label: item.requestLabel!), SizedBox(width: 6.sp)],
          EssBadge(label: k.label, color: k.color, background: k.background, icon: k.icon),
        ]),
        SizedBox(height: 10.sp),
        for (final r in rows)
          Padding(
            padding: EdgeInsets.symmetric(vertical: 3.sp),
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              SizedBox(width: 78.sp, child: Text(r.$1, style: AppText.caption)),
              Expanded(child: Text(r.$2!, style: AppText.body, maxLines: 2, overflow: TextOverflow.ellipsis)),
            ]),
          ),
        SizedBox(height: 12.sp),
        Row(children: [
          Expanded(child: EssButton(label: 'Reject'.tr, variant: EssButtonVariant.dangerOutline, size: EssButtonSize.small, onPressed: onReject)),
          SizedBox(width: 8.sp),
          Expanded(child: EssButton(label: 'Approve'.tr, size: EssButtonSize.small, onPressed: onApprove)),
        ]),
      ]),
    );
  }
}

/// Satu baris aktivitas tim ("Dewi sent a leave request").
class MssActivityRow extends StatelessWidget {
  const MssActivityRow({super.key, required this.item});

  final ModelApprovalItem item;

  static String titleOf(ModelApprovalItem a) {
    final first = (a.nama ?? '-').split(' ').first;
    if (a.byOtherRequester) {
      final who = a.requesterName?.split(' ').first ?? 'The requester'.tr;
      return a.isDinasCancellation ? "@who asked to cancel @first's trip".trWith({'who': who, 'first': first}) : '@who sent a business trip for @first'.trWith({'who': who, 'first': first});
    }
    return switch (a.kind) {
      ApprovalKind.leave => '@first sent a leave request'.trWith({'first': first}),
      ApprovalKind.permission => '@first asked for permission'.trWith({'first': first}),
      ApprovalKind.trip => a.isDinasCancellation ? '@first asked to cancel a business trip'.trWith({'first': first}) : '@first sent a business trip'.trWith({'first': first}),
      ApprovalKind.medical => '@first sent a medical claim'.trWith({'first': first}),
      ApprovalKind.attendance => '@first applied attendance'.trWith({'first': first}),
    };
  }

  @override
  Widget build(BuildContext context) {
    final when = Format.parse(item.sentAt);
    final detail = [ControllerMss.summaryOf(item), if (when != null) Format.relative(when)].where((s) => s.isNotEmpty).join(' · ');
    return Container(
      padding: EdgeInsets.symmetric(vertical: 10.sp),
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
      child: Row(children: [
        EssAvatar(initials: EssAvatar.initialsOf(item.nama), size: 36),
        SizedBox(width: 12.sp),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(titleOf(item), style: AppText.bodyStrong, maxLines: 1, overflow: TextOverflow.ellipsis),
            Text(detail, style: AppText.caption, maxLines: 1, overflow: TextOverflow.ellipsis),
          ]),
        ),
      ]),
    );
  }
}

/// Kehadiran tim hari ini (canvas Mss · Team attendance): setengah donut, "17/21 checked in", legenda 3 kolom.
class MssTeamGauge extends StatelessWidget {
  const MssTeamGauge({super.key, required this.counts, required this.dayLabel, this.isToday = true, this.onOpen, this.onTap});

  final Map<TeamState, int> counts;
  final String dayLabel;
  /// false untuk tanggal lain yang dipilih di MSS: judul dan keterangan tidak menyebut "today".
  final bool isToday;
  final VoidCallback? onOpen;
  final ValueChanged<TeamState>? onTap;

  static const _order = [
    (TeamState.present, 'Present', appBlue),
    (TeamState.leave, 'Leave', appChartLeave),
    (TeamState.trip, 'Trip', appChartTrip),
    (TeamState.late, 'Late', appChartLate),
    (TeamState.absent, 'Absent', appChartAbsent),
    (TeamState.none, 'Day off', appLineStrong),
  ];

  @override
  Widget build(BuildContext context) {
    final total = counts.values.fold<int>(0, (a, b) => a + b);
    final checkedIn = (counts[TeamState.present] ?? 0) + (counts[TeamState.late] ?? 0);
    final pct = total == 0 ? 0 : (checkedIn * 100 / total).round();
    return Container(
      padding: EdgeInsets.all(16.sp),
      decoration: BoxDecoration(borderRadius: BorderRadius.circular(20.sp), border: Border.all(color: appLine)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text((isToday ? 'Team today · @dayLabel' : 'Team · @dayLabel').trWith({'dayLabel': dayLabel}), style: AppText.label),
              SizedBox(height: 2.sp),
              Text('Team attendance'.tr, style: AppText.title.copyWith(fontSize: 22.sp, fontWeight: FontWeight.w500)),
            ]),
          ),
          Material(
            color: appSurfaceStat,
            shape: const CircleBorder(),
            child: IconButton(tooltip: 'See team availability'.tr, onPressed: onOpen, icon: Icon(Icons.chevron_right_rounded, size: 20.sp, color: appInk)),
          ),
        ]),
        SizedBox(height: 12.sp),
        Semantics(
          label: (isToday ? 'Team today: @value, of @total' : 'Team on @dayLabel: @value, of @total')
              .trWith({'value': [for (final o in _order) '${counts[o.$1] ?? 0} ${o.$2.tr.toLowerCase()}'].join(', '), 'total': '$total', 'dayLabel': dayLabel}),
          child: SizedBox(
            height: 150.sp,
            child: Stack(alignment: Alignment.bottomCenter, children: [
              CustomPaint(
                size: Size(double.infinity, 150.sp),
                painter: HalfDonutPainter(values: [for (final o in _order) (counts[o.$1] ?? 0).toDouble()], colors: [for (final o in _order) o.$3]),
              ),
              Column(mainAxisSize: MainAxisSize.min, children: [
                Text('$checkedIn/$total', style: AppText.hero.copyWith(color: appInk, fontWeight: FontWeight.w400, letterSpacing: -0.9)),
                SizedBox(height: 4.sp),
                Text((isToday ? 'checked in today · @pct%' : 'checked in · @pct%').trWith({'pct': '$pct'}), style: AppText.label),
              ]),
            ]),
          ),
        ),
        SizedBox(height: 14.sp),
        for (var r = 0; r < (_order.length / 3).ceil(); r++)
          Row(children: [
            for (final o in _order.skip(r * 3).take(3))
              Expanded(
                child: InkWell(
                  onTap: onTap == null ? null : () => onTap!(o.$1),
                  borderRadius: BorderRadius.circular(10.sp),
                  child: Padding(
                    padding: EdgeInsets.symmetric(horizontal: 4.sp, vertical: 6.sp),
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Row(children: [
                        Container(width: 10.sp, height: 10.sp, decoration: BoxDecoration(color: o.$3, shape: BoxShape.circle)),
                        SizedBox(width: 6.sp),
                        Flexible(child: Text(o.$2.tr, style: AppText.label.copyWith(color: appInkSoft), overflow: TextOverflow.ellipsis)),
                      ]),
                      SizedBox(height: 2.sp),
                      Padding(padding: EdgeInsets.only(left: 16.sp), child: Text('${counts[o.$1] ?? 0}', style: AppText.section)),
                    ]),
                  ),
                ),
              ),
          ]),
      ]),
    );
  }
}

/// Approval ringkas di tab MSS (canvas Mss · Pending approvals): "Nama · Jenis", ringkasan, Reject / Approve biru.
class MssApprovalCompact extends StatelessWidget {
  const MssApprovalCompact({super.key, required this.item, required this.onApprove, required this.onReject, this.onTap});

  final ModelApprovalItem item;
  final VoidCallback onApprove;
  final VoidCallback onReject;
  final VoidCallback? onTap;

  static String typeOf(ModelApprovalItem a) => switch (a.kind) {
        ApprovalKind.leave || ApprovalKind.permission => '${a.activityName ?? a.kind.label}${a.cancelStage ? ' cancellation' : ''}',
        // Reschedule tiket/hotel issued: judul "Business Trip · Reschedule" agar tidak tertukar dengan trip baru (F-D).
        ApprovalKind.trip => a.isDinasReschedule ? '${'Business Trip'.tr} · ${'Reschedule'.tr}' : 'Business Trip'.tr,
        ApprovalKind.medical => 'Medical Claim'.tr,
        ApprovalKind.attendance => 'Attendance Correction'.tr,
      };

  @override
  Widget build(BuildContext context) {
    final sent = Format.parse(item.requestDate);
    // Jenis sudah ada di judul, jadi ringkasan tidak mengulang nama cuti.
    final summary = ControllerMss.summaryOf(item).replaceFirst(RegExp('^${RegExp.escape(item.activityName ?? '')} · '), '');
    final line = [summary, if (sent != null) 'sent @value'.trWith({'value': Format.relative(sent, hasTime: Format.hasTime(item.requestDate))})].where((s) => s.isNotEmpty).join(' · ');
    return EssCard(
      onTap: onTap,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          EssAvatar(initials: EssAvatar.initialsOf(item.nama), size: 38),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('${item.nama ?? '-'} · ${typeOf(item)}', style: AppText.bodyStrong, maxLines: 1, overflow: TextOverflow.ellipsis),
              if (line.isNotEmpty) Text(line, style: AppText.caption, maxLines: 2, overflow: TextOverflow.ellipsis),
            ]),
          ),
          if (item.finalStage) ...[SizedBox(width: 8.sp), EssBadge(label: 'Unpaid leave'.tr)],
          if (item.cancelStage) ...[SizedBox(width: 8.sp), EssBadge(label: 'Cancel request'.tr, color: appWarning, background: appWarningSoft)],
        ]),
        SizedBox(height: 10.sp),
        Row(children: [
          Expanded(child: EssButton(label: 'Reject'.tr, variant: EssButtonVariant.dangerOutline, size: EssButtonSize.small, onPressed: onReject)),
          SizedBox(width: 8.sp),
          Expanded(child: EssButton(label: 'Approve'.tr, variant: EssButtonVariant.accent, size: EssButtonSize.small, onPressed: onApprove)),
        ]),
      ]),
    );
  }
}
