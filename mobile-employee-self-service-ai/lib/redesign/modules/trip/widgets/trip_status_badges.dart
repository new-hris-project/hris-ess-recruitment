import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';

/// Badge trip dari server, misalnya "Trip Approved" dan "Reschedule Rejected".
/// Teksnya diterjemahkan (kunci = teks Inggris); warnanya mengikuti status yang sepadan. "Finished" (trip ditutup) ditulis "Closed",
/// sama dengan dashboard dan activity (pengguna 10-12-2026).
String tripBadgeText(String badge) => dinasStatus(badge) == AppStatus.closed ? AppStatus.closed.label : badge.tr;

class TripStatusBadges extends StatelessWidget {
  const TripStatusBadges(this.badges, {super.key});

  final List<String> badges;

  @override
  Widget build(BuildContext context) {
    return Wrap(
      spacing: 6.sp,
      runSpacing: 4.sp,
      alignment: WrapAlignment.end,
      children: [
        for (final badge in badges)
          switch (const [tripBadgeCheckBooking, tripBadgeRefund, tripBadgeCancelPending, tripBadgeRescheduleLeader, tripBadgeRescheduleOm].contains(badge) ? AppStatus.pending : dinasStatus(badge)) {
            AppStatus.unknown => EssBadge(label: badge),
            final status => EssBadge(label: tripBadgeText(badge), color: status.color, background: status.background),
          },
      ],
    );
  }
}

/// Status trip di kanan atas header detail (canvas TripTabHeaders): pil tembus dengan titik warna.
class TripHeaderPill extends StatelessWidget {
  const TripHeaderPill(this.label, {super.key});

  final String label;

  @override
  Widget build(BuildContext context) {
    final dot = switch (dinasStatus(label)) {
      AppStatus.pending => appToastWarning,
      AppStatus.approved || AppStatus.approvedHr || AppStatus.issued => appToastSuccess,
      AppStatus.rejected || AppStatus.rejectedHr => appToastError,
      AppStatus.canceled => appOnDarkMuted,
      _ => appToastInfo,
    };
    return Container(
      height: 30.sp,
      padding: EdgeInsets.symmetric(horizontal: 12.sp),
      decoration: BoxDecoration(color: appOnDarkCard, borderRadius: BorderRadius.circular(radiusPill), border: Border.all(color: appOnDarkCardLine)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Container(width: 7.sp, height: 7.sp, decoration: BoxDecoration(color: dot, shape: BoxShape.circle)),
        SizedBox(width: 6.sp),
        Text(tripBadgeText(label), style: AppText.caption.copyWith(color: appOnDark)),
      ]),
    );
  }
}
