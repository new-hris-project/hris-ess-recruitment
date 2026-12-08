import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/hotel/model/model_hotel.dart';
import 'package:mobile_employee_self_service/redesign/modules/transport/model/model_transport.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_travel_history.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Buka detail trip; controller baru tiap kali supaya data pesanan selalu terbaru.
void openTripDetail(ModelTrip trip) {
  Get.delete<ControllerTripDetail>(force: true);
  Get.put(ControllerTripDetail(trip));
  Get.to(() => const ScreenTripDetail());
}

/// Detail perjalanan dinas (canvas RequestDetail): status, progres, transport dan hotel yang termasuk, Cancel.
class ScreenTripDetail extends StatelessWidget {
  const ScreenTripDetail({super.key});

  /// Sama dengan menu ⋮ di riwayat: Cancel selama trip belum dibatalkan atau ditolak.
  static bool canCancel(ModelTrip t) => t.appStatus != AppStatus.canceled && t.appStatus != AppStatus.rejected;

  @override
  Widget build(BuildContext context) {
    final c = Get.find<ControllerTripDetail>();
    final t = c.trip;
    final s = t.appStatus;
    final nights = t.days > 1 ? '${t.days - 1} ${t.days - 1 == 1 ? 'night' : 'nights'}' : null;
    final hasDestination = (t.destination ?? '').isNotEmpty;

    return Obx(() => EssScaffold(
          onRefresh: c.load,
          header: EssHeader(
            bright: true,
            eyebrow: 'Business Trip@value'.trWith({'value': (t.id ?? '').isEmpty ? '' : ' · #${t.id}'}),
            actions: [_StatusPill(s, t.status)],
            titleWidget: Text(hasDestination ? t.destination! : (t.purpose ?? 'Business Trip'.tr), style: AppText.hero),
            subtitle: [Format.dateRange(t.startDate, t.endDate), nights, if (hasDestination) t.purpose].whereType<String>().where((x) => x.isNotEmpty).join(' · '),
          ),
          bottomBar: canCancel(t)
              ? EssBottomBar(children: [
                  EssButton(
                    label: 'Cancel request'.tr,
                    variant: EssButtonVariant.dangerOutline,
                    onPressed: () async {
                      final history = findOrPutController(() => ControllerTripHistory());
                      final before = history.items.firstWhereOrNull((x) => x.id == t.id)?.status;
                      await history.cancel(t);
                      final after = history.items.firstWhereOrNull((x) => x.id == t.id)?.status;
                      if (after != before) Get.back();
                    },
                  ),
                ])
              : null,
          children: [
            SizedBox(height: 4.sp),
            Text('Progress'.tr, style: AppText.title.copyWith(fontWeight: FontWeight.w500)),
            SizedBox(height: 10.sp),
            if (c.isLoading.value)
              const LoadingView(count: 1, itemHeight: 180)
            else
              for (final (i, step) in c.steps.indexed) _Step(step: step, last: i == c.steps.length - 1),
            if ((t.deskripsi ?? '').isNotEmpty) ...[
              EssSectionLabel('Description'.tr),
              Text(t.deskripsi!, style: AppText.body.copyWith(color: appInkSoft)),
            ],
            if ((t.isTransport ?? false) || (t.isHotel ?? false)) ...[
              EssSectionLabel('Included'.tr),
              if (c.isLoading.value)
                const LoadingView(count: 2, itemHeight: 56)
              else if (c.failed.value)
                ErrorView(title: "Couldn't load the bookings".tr, onRetry: c.load)
              else if (c.transports.isEmpty && c.hotels.isEmpty)
                Text('HR has not added the transport or hotel yet.'.tr, style: AppText.label)
              else ...[
                for (final x in c.transports) _TransportRow(x),
                for (final h in c.hotels) _HotelRow(h),
              ],
            ],
            SizedBox(height: 12.sp),
            EssInfoNote('Who approved and when is shown in the steps above. Booking times come from HR.'.tr),
          ],
        ));
  }
}

/// Status di kanan atas header, dengan titik warna (teks tetap menyebut statusnya).
class _StatusPill extends StatelessWidget {
  const _StatusPill(this.status, this.raw);

  final AppStatus status;
  final String? raw;

  @override
  Widget build(BuildContext context) {
    final dot = switch (status) {
      AppStatus.pending => appToastWarning,
      AppStatus.approved || AppStatus.approvedHr || AppStatus.issued => appToastSuccess,
      AppStatus.rejected || AppStatus.rejectedHr => appToastError,
      AppStatus.canceled => appOnDarkMuted,
      _ => appToastInfo,
    };
    final label = status == AppStatus.pending ? 'Waiting leader'.tr : (status == AppStatus.unknown ? (raw ?? '-') : status.label);
    return Container(
      height: 30.sp,
      padding: EdgeInsets.symmetric(horizontal: 12.sp),
      decoration: BoxDecoration(color: appOnDarkCard, borderRadius: BorderRadius.circular(radiusPill), border: Border.all(color: appOnDarkCardLine)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Container(width: 7.sp, height: 7.sp, decoration: BoxDecoration(color: dot, shape: BoxShape.circle)),
        SizedBox(width: 6.sp),
        Text(label, style: AppText.caption.copyWith(color: appOnDark)),
      ]),
    );
  }
}

/// Satu langkah progres: lingkaran (selesai · sekarang · nanti · gagal) dan garis ke langkah berikutnya.
class _Step extends StatelessWidget {
  const _Step({required this.step, required this.last});

  final TripStep step;
  final bool last;

  @override
  Widget build(BuildContext context) {
    final st = step.state;
    final dot = SizedBox(
      width: 20.sp,
      height: 20.sp,
      child: switch (st) {
        TripStepState.done => Container(
            decoration: const BoxDecoration(color: appInk, shape: BoxShape.circle),
            child: Icon(Icons.check_rounded, size: 13.sp, color: appWhite),
          ),
        TripStepState.failed => Container(
            decoration: const BoxDecoration(color: appDanger, shape: BoxShape.circle),
            child: Icon(Icons.close_rounded, size: 13.sp, color: appWhite),
          ),
        TripStepState.current => Container(
            alignment: Alignment.center,
            decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: appBlueBright, width: 2)),
            child: Container(width: 8.sp, height: 8.sp, decoration: const BoxDecoration(color: appBlueBright, shape: BoxShape.circle)),
          ),
        TripStepState.upcoming => Container(decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: appLineStrong, width: 2))),
      },
    );
    final titleColor = switch (st) {
      TripStepState.current => appBlue,
      TripStepState.failed => appDanger,
      TripStepState.upcoming => appTextMuted,
      TripStepState.done => appInk,
    };
    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Column(children: [
            dot,
            if (!last) Expanded(child: Container(width: 2, constraints: BoxConstraints(minHeight: 20.sp), color: st == TripStepState.done ? appInk : appLine)),
          ]),
          SizedBox(width: 12.sp),
          Expanded(
            child: Padding(
              padding: EdgeInsets.only(bottom: last ? 0 : 14.sp),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(step.title.tr, style: AppText.bodyStrong.copyWith(color: titleColor, fontWeight: st == TripStepState.upcoming ? FontWeight.w400 : FontWeight.w500)),
                if ((step.caption ?? '').isNotEmpty) ...[SizedBox(height: 2.sp), Text(step.caption!.tr, style: AppText.caption)],
              ]),
            ),
          ),
        ],
      ),
    );
  }
}

/// Baris "Included": label kiri, isi, status pesanan, dan tombol buka berkas kalau ada.
class _IncludedRow extends StatelessWidget {
  const _IncludedRow({required this.label, required this.value, required this.status, this.raw, this.file, this.fileLabel, this.booking});

  final String label;
  final String value;
  final AppStatus status;
  final String? raw;
  final String? file;
  final String? fileLabel;

  /// Kotak Confirm / Reject untuk booking HR yang menunggu konfirmasi.
  final Widget? booking;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(vertical: 10.sp),
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        SizedBox(width: 84.sp, child: Text(label, style: AppText.label.copyWith(fontSize: 14.sp))),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(value, style: AppText.bodyStrong.copyWith(fontWeight: FontWeight.w400)),
            SizedBox(height: 6.sp),
            Wrap(spacing: 8.sp, runSpacing: 6.sp, crossAxisAlignment: WrapCrossAlignment.center, children: [
              status == AppStatus.unknown ? EssBadge(label: raw ?? '-') : StatusBadge(status),
              if ((file ?? '').isNotEmpty)
                InkWell(
                  onTap: () => FileService.open(file!),
                  child: Padding(
                    padding: EdgeInsets.symmetric(vertical: 4.sp),
                    child: Text(fileLabel ?? 'View file'.tr, style: AppText.label.copyWith(color: appBlue, fontWeight: FontWeight.w500)),
                  ),
                ),
            ]),
            if (booking != null) booking!,
          ]),
        ),
      ]),
    );
  }
}

class _TransportRow extends StatelessWidget {
  const _TransportRow(this.t);

  final ModelTransport t;

  @override
  Widget build(BuildContext context) {
    final d = Format.parse(t.departureDate);
    final when = d == null ? '' : ' · ${DateFormat('EEE d MMM, HH:mm').format(d)}';
    final issued = t.appStatus == AppStatus.issued;
    final c = Get.find<ControllerTripDetail>();
    return _IncludedRow(
      label: t.jenisTransport ?? 'Transport',
      value: '${t.route}$when',
      status: t.appStatus,
      raw: t.status,
      file: issued ? t.tiketFilePath : t.bookingFilePath,
      fileLabel: issued ? 'View e-Ticket'.tr : 'View booking'.tr,
      booking: t.appStatus == AppStatus.booked
          ? EssBookingBox(
              text: 'HR booked it. Check the booking, then confirm or reject.'.tr,
              onReject: () => c.rejectTransport(t),
              onConfirm: () => c.confirmTransport(t),
            )
          : null,
    );
  }
}

class _HotelRow extends StatelessWidget {
  const _HotelRow(this.h);

  final ModelAccommodation h;

  @override
  Widget build(BuildContext context) {
    final nights = h.nights == 0 ? '' : ' · ${h.nights} ${h.nights == 1 ? 'night' : 'nights'}';
    final issued = h.appStatus == AppStatus.issued;
    final c = Get.find<ControllerTripDetail>();
    return _IncludedRow(
      // Hotel partner maupun bukan: booking HR harus dikonfirmasi dulu sebelum issued.
      booking: h.appStatus == AppStatus.booked
          ? EssBookingBox(
              text: 'HR booked it. Check the e-Voucher, then confirm or reject.'.tr,
              onReject: () => c.rejectHotel(h),
              onConfirm: () => c.confirmHotel(h),
            )
          : null,
      label: 'Hotel',
      value: '${h.hotelName} · ${Format.dateRange(h.startDate, h.endDate)}$nights',
      status: h.appStatus,
      raw: h.status,
      file: issued ? h.tiketFilePath : h.bookingFilePath,
      fileLabel: issued ? (h.isPartner ? 'View GL'.tr : 'View e-Voucher'.tr) : 'View booking'.tr,
    );
  }
}
