import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/config/app_routes.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/requests/controller/controller_requests.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip_detail.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_status_badges.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Semua permintaan saya (canvas Requests): angka per status, filter jenis, dikelompokkan per bulan.
class ScreenRequests extends StatelessWidget {
  ScreenRequests({super.key});

  final c = findOrPutController(() => ControllerRequests());

  static (IconData, Color, Color) _look(RequestKind k) => switch (k) {
        RequestKind.leave => (Icons.event_outlined, appBlue, appBlueSoft),
        RequestKind.trip => (Icons.flight_takeoff_rounded, appPurple, appPurpleSoft),
        RequestKind.medical => (Icons.medical_services_outlined, appDanger, appDangerSoft),
        RequestKind.attendance => (Icons.fingerprint_rounded, appGreen, appGreenSoft),
        RequestKind.transport => (Icons.directions_bus_outlined, appSky, appSkySoft),
        RequestKind.hotel => (Icons.hotel_outlined, appOrange, appOrangeSoft),
      };

  void _open(RequestRow r) {
    if (r.trip?.isNewFlow ?? false) {
      Get.to(() => ScreenTripDinasDetail(id: r.trip!.id!))?.then((_) => c.load());
      return;
    }
    if (r.trip != null) return openTripDetail(r.trip!);
    Get.toNamed(switch (r.kind) {
      RequestKind.leave => AppRoutes.leave,
      RequestKind.trip => AppRoutes.trip,
      RequestKind.medical => AppRoutes.medical,
      RequestKind.attendance => AppRoutes.attendance,
      RequestKind.transport => AppRoutes.transport,
      RequestKind.hotel => AppRoutes.hotel,
    });
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final list = c.visible;
      final groups = <String, List<RequestRow>>{};
      for (final r in list) {
        groups.putIfAbsent(r.date == null ? 'Other' : DateFormat('MMMM y').format(r.date!), () => []).add(r);
      }
      final kinds = [null, ...RequestKind.values];
      return EssScaffold(
        onRefresh: c.load,
        header: EssHeader(
          title: 'Requests'.tr,
          subtitle: 'Everything you asked for, in one list'.tr,
          bottom: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Wrap(spacing: 22.sp, runSpacing: 8.sp, children: [
              EssHeaderStat('All', '${c.rows.length}'),
              EssHeaderStat('Waiting'.tr, '${c.count(ControllerRequests.waiting)}'),
              EssHeaderStat('Approved', '${c.count(ControllerRequests.approved)}'),
              EssHeaderStat('Rejected', '${c.count(ControllerRequests.rejected)}'),
            ]),
            SizedBox(height: 14.sp),
            EssChipBar(
              labels: [for (final k in kinds) k?.label ?? 'All types'],
              selected: kinds.indexOf(c.kind.value),
              onDark: true,
              onSelected: (i) => c.kind.value = kinds[i],
            ),
          ]),
        ),
        children: [
          if (c.isLoading.value)
            const LoadingView(count: 5, itemHeight: 64)
          else if (c.failed.value)
            ErrorView(title: "Couldn't load your requests".tr, onRetry: c.load)
          else if (list.isEmpty)
            EmptyView(title: 'No requests yet'.tr, message: 'Leave, trips, claims and attendance you send show here.'.tr, icon: Icons.inbox_outlined)
          else
            for (final g in groups.entries) ...[
              EssSectionLabel(g.key),
              for (final r in g.value) _Row(r, look: _look(r.kind), onTap: () => _open(r)),
            ],
        ],
      );
    });
  }
}

class _Row extends StatelessWidget {
  const _Row(this.r, {required this.look, required this.onTap});

  final RequestRow r;
  final (IconData, Color, Color) look;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final (icon, color, bg) = look;
    return InkWell(
      onTap: onTap,
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 12.sp),
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
        child: Row(children: [
          Container(
            width: 36.sp,
            height: 36.sp,
            decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(10.sp)),
            child: Icon(icon, size: 18.sp, color: color),
          ),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(r.title, style: AppText.bodyStrong, maxLines: 1, overflow: TextOverflow.ellipsis),
              if (r.subtitle.isNotEmpty) ...[SizedBox(height: 2.sp), Text(r.subtitle, style: AppText.caption, maxLines: 1, overflow: TextOverflow.ellipsis)],
            ]),
          ),
          SizedBox(width: 8.sp),
          Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
            if ((r.amount ?? '').isNotEmpty) Text(r.amount!, style: AppText.label.copyWith(color: appInk, fontWeight: FontWeight.w500)),
            SizedBox(height: 4.sp),
            if (r.trip?.badges.isNotEmpty ?? false)
              TripStatusBadges(r.trip!.badges)
            else if (r.status == AppStatus.unknown)
              EssBadge(label: r.statusText ?? '-')
            else
              StatusBadge(r.status),
          ]),
        ]),
      ),
    );
  }
}
