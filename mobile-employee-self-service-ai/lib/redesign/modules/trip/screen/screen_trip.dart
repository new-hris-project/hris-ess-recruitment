import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_travel_history.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_dinas_detail.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip_detail.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip_dinas_edit.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip_return.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_status_badges.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Riwayat perjalanan dinas (canvas TripHistory, TripActions).
class ScreenTripHistory extends StatelessWidget {
  ScreenTripHistory({super.key});

  final controller = findOrPutController(() => ControllerTripHistory());

  /// Menu aksi tersedia selama perjalanan belum dibatalkan atau ditolak (trip baru: juga belum selesai).
  bool _hasActions(ModelTrip t) =>
      t.appStatus != AppStatus.canceled && t.appStatus != AppStatus.rejected && !(t.isNewFlow && (t.status ?? '').toLowerCase() == 'finished');

  /// Trip baru dikirim ke dinas_request. Trip lama dari server hanya bisa dilihat dan dibatalkan.
  Future<void> _newTrip() async {
    await openTripForm();
    controller.load();
  }

  Future<void> _open(ModelTrip t) async {
    if (!t.isNewFlow) return openTripDetail(t);
    await Get.to(() => ScreenTripDinasDetail(id: t.id!));
    controller.load();
  }

  /// Trip baru: aksi mengikuti flag server (can_edit / can_cancel; trip ditutup OM di HRIS), jadi detailnya dimuat dulu.
  Future<void> _dinasActions(ModelTrip t) async {
    final c = ControllerTripDinasDetail(t.id!);
    LoadingDialog.show(message: 'Loading trip...'.tr);
    await c.load();
    LoadingDialog.hide();
    final d = c.trip.value;
    if (d == null) return;
    Future<void> after(Future<void> Function() action) async {
      Get.back();
      await action();
      if (c.changed) controller.load();
    }

    EssBottomSheet.show(
      title: 'Business trip actions'.tr,
      subtitle: '${d.purpose} · ${d.status}',
      child: Column(children: [
        EssActionRow(icon: Icons.visibility_outlined, label: 'View details'.tr, onTap: () {
          Get.back();
          _open(t);
        }),
        if (d.canEdit)
          EssActionRow(icon: Icons.edit_outlined, label: 'Edit request'.tr, caption: 'Purpose, dates and description'.tr, onTap: () async {
            Get.back();
            if (await openTripDinasEdit(d)) controller.load();
          }),
        if (d.canAddReturn)
          EssActionRow(icon: Icons.add_road_rounded, label: 'Add return transport'.tr, caption: 'Your ticket back to @value'.trWith({'value': d.originCityName ?? 'the origin city'.tr}), onTap: () async {
            Get.back();
            if (await openTripReturn(d)) controller.load();
          }),
        if (d.canCancel) EssActionRow(icon: Icons.cancel_outlined, label: 'Cancel request'.tr, danger: true, onTap: () => after(c.cancel)),
      ]),
    );
  }

  void _actions(ModelTrip t) {
    if (t.isNewFlow) {
      _dinasActions(t);
      return;
    }
    EssBottomSheet.show(
      title: 'Business trip actions'.tr,
      subtitle: '${t.purpose ?? '-'} · ${t.appStatus.label}',
      child: Column(children: [
        EssActionRow(icon: Icons.cancel_outlined, label: 'Cancel request'.tr, danger: true, onTap: () {
          Get.back();
          controller.cancel(t);
        }),
      ]),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final list = controller.visible;
      // Bulan terbaru di atas: server mengurutkan menurut tanggal dibuat, jadi trip yang akan datang bisa tenggelam di bawah trip lama.
      DateTime? month(ModelTrip t) => switch (Format.parse(t.startDate)) { final d? => DateTime(d.year, d.month), null => null };
      final months = {for (final t in list) month(t)}.toList()..sort((a, b) => a == null ? 1 : (b == null ? -1 : b.compareTo(a)));
      final groups = <String, List<ModelTrip>>{for (final m in months) m == null ? 'Other' : DateFormat('MMMM y').format(m): []};
      for (final t in list) {
        final d = Format.parse(t.startDate);
        groups[d == null ? 'Other' : DateFormat('MMMM y').format(d)]!.add(t);
      }
      final summary = [
        if (controller.waiting > 0) controller.waiting == 1 ? '1 trip waiting'.tr : '@n trips waiting'.trWith({'n': '${controller.waiting}'}),
        if (controller.comingUp > 0) '@comingUp coming up'.trWith({'comingUp': '${controller.comingUp}'}),
      ].join(' · ');
      return EssScaffold(
        onRefresh: controller.load,
        floatingAction: EssFab(label: 'New trip'.tr, onPressed: _newTrip),
        header: EssHeader(
          eyebrow: 'Request & submissions'.tr,
          title: 'Business Trip'.tr,
          subtitle: summary.isEmpty ? 'Trips for work, with transport and hotel'.tr : summary,
          bottom: EssChipBar(labels: controller.filters, selected: controller.filter.value, onDark: true, onSelected: (i) => controller.filter.value = i),
        ),
        children: [
          if (controller.isLoading.value)
            const LoadingView(count: 3, itemHeight: 160)
          else if (controller.failed.value)
            ErrorView(title: "Couldn't load your trips".tr, onRetry: controller.load)
          else if (list.isEmpty)
            EmptyView(
              title: controller.filter.value == 0 ? 'No business trips yet'.tr : 'Nothing here'.tr,
              message: 'Request a trip, then HR books transport and hotel.'.tr,
              icon: Icons.flight_takeoff_rounded,
              actionLabel: 'New trip'.tr,
              onAction: _newTrip,
            )
          else
            for (final g in groups.entries) ...[
              EssSectionLabel(g.key),
              for (final t in g.value) _TripCard(trip: t, needsConfirm: controller.needsConfirm.contains(t.id), onTap: () => _open(t), onMore: _hasActions(t) ? () => _actions(t) : null),
            ],
          SizedBox(height: 72.sp),
        ],
      );
    });
  }
}

class _TripCard extends StatelessWidget {
  const _TripCard({required this.trip, this.needsConfirm = false, this.onTap, this.onMore});

  final ModelTrip trip;

  /// HR sudah booking transport / hotel dan menunggu konfirmasi karyawan.
  final bool needsConfirm;
  final VoidCallback? onTap;
  final VoidCallback? onMore;

  @override
  Widget build(BuildContext context) {
    final s = trip.appStatus;
    final nights = trip.days > 1 ? ' · ${Format.nights(trip.days - 1)}' : '';
    return EssRequestCard(
      icon: Icons.flight_takeoff_rounded,
      iconColor: appPurple,
      iconBackground: appPurpleSoft,
      title: trip.purpose ?? 'Business Trip'.tr,
      subtitle: trip.routeType.isEmpty || (trip.destination ?? '').isEmpty ? trip.destination : '${trip.routeType.tr} · ${trip.destination}',
      onTap: onTap,
      onMore: onMore,
      rows: [
        ('Trip ID'.tr, (trip.id ?? '').isEmpty ? null : '#${trip.id}'),
        ('Dates'.tr, trip.endEstimated ? '${Format.dateRange(trip.startDate, trip.endDate)} ${'(estimated)'.tr}' : Format.dateRange(trip.startDate, trip.endDate)),
        ('Duration'.tr, trip.days == 0 ? null : '${Format.days(trip.days)}$nights'),
        // Trip baru: catatan dan approval tidak ada di daftar (desain); hanya trip lama.
        if (!trip.isNewFlow) ...[('Notes'.tr, trip.deskripsi), ...trip.decidedBy.rows],
      ],
      extra: [
        if ((trip.isTransport ?? false) || (trip.isHotel ?? false) || needsConfirm)
          Padding(
            padding: EdgeInsets.only(top: 8.sp),
            child: Wrap(spacing: 6.sp, runSpacing: 6.sp, children: [
              if (needsConfirm) EssBadge(label: 'Confirm booking'.tr, icon: Icons.confirmation_number_outlined, color: appBlue, background: appBlueSoft),
              if (trip.isTransport ?? false) EssBadge(label: 'Transport'.tr, icon: Icons.directions_bus_outlined, color: appSky, background: appSkySoft),
              if (trip.isHotel ?? false) const EssBadge(label: 'Hotel', icon: Icons.hotel_outlined, color: appOrange, background: appOrangeSoft),
            ]),
          ),
      ],
      status: s,
      statusText: trip.status,
      statusWidget: trip.badges.isEmpty ? null : TripStatusBadges(trip.badges),
      footnote: switch (s) {
        AppStatus.rejected => trip.rejectedReason,
        AppStatus.canceled => trip.canceledReason,
        // New trips: "Pending OM" means the leader already approved.
        AppStatus.pending => (trip.status ?? '').toLowerCase().contains('om') ? 'Waiting for Office Management'.tr : 'Waiting for manager approval'.tr,
        AppStatus.approved when trip.ongoing => 'Ongoing'.tr,
        _ => needsConfirm ? 'Booking needs your confirmation'.tr : null,
      },
    );
  }
}

/// Pasangan tanggal mulai–selesai (dipakai juga di form transport dan hotel).
class TravelDatePair extends StatelessWidget {
  const TravelDatePair({super.key, required this.startLabel, required this.endLabel, required this.start, required this.end, required this.onStart, required this.onEnd, this.error});

  final String startLabel;
  final String endLabel;
  final DateTime? start;
  final DateTime? end;
  final VoidCallback onStart;
  final VoidCallback onEnd;
  final String? error;

  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Container(
        decoration: BoxDecoration(border: Border(bottom: BorderSide(color: error != null ? appDanger : appLine))),
        child: Row(children: [
          Expanded(child: _Tile(label: startLabel, value: start == null ? null : DateFormat('EEE d MMM y').format(start!), onTap: onStart)),
          SizedBox(width: 12.sp),
          Expanded(child: _Tile(label: endLabel, value: end == null ? null : DateFormat('EEE d MMM y').format(end!), onTap: onEnd)),
        ]),
      ),
      if (error != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(error!, style: AppText.caption.copyWith(color: appDanger))),
    ]);
  }
}

/// Tanggal + jam berangkat (dipakai juga di form transport).
class TravelDateTimeRow extends StatelessWidget {
  const TravelDateTimeRow({super.key, required this.date, required this.time, required this.onDate, required this.onTime});

  final DateTime? date;
  final TimeOfDay? time;
  final VoidCallback onDate;
  final VoidCallback onTime;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appLine))),
      child: Row(children: [
        Expanded(child: _Tile(label: 'Departure date *'.tr, value: date == null ? null : DateFormat('EEE d MMM').format(date!), onTap: onDate)),
        SizedBox(width: 12.sp),
        Expanded(child: _Tile(label: 'Departure time *'.tr, value: time == null ? null : formatTime24(time), onTap: onTime)),
      ]),
    );
  }
}

class _Tile extends StatelessWidget {
  const _Tile({required this.label, required this.value, required this.onTap});

  final String label;
  final String? value;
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
          Text(value ?? 'Pick'.tr, style: AppText.input.copyWith(fontWeight: FontWeight.w500, color: value == null ? appTextFaint : appInk)),
        ]),
      ),
    );
  }
}
