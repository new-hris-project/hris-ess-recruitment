import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/hotel/model/model_hotel.dart';
import 'package:mobile_employee_self_service/redesign/modules/transport/screen/screen_transport.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_travel_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_travel_history.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Riwayat hotel (canvas HotelHistory, HotelActions).
class ScreenHotelHistory extends StatelessWidget {
  ScreenHotelHistory({super.key});

  final controller = findOrPutController(() => ControllerHotelHistory());

  void _actions(ModelAccommodation a) {
    EssBottomSheet.show(
      title: 'Accommodation actions'.tr,
      subtitle: '${a.hotelName} · ${a.appStatus.label}',
      child: EssActionRow(icon: Icons.cancel_outlined, label: 'Cancel request'.tr, danger: true, onTap: () {
        Get.back();
        controller.cancel(a);
      }),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final list = controller.visible;
      final groups = <String, List<ModelAccommodation>>{};
      for (final a in list) {
        final d = Format.parse(a.startDate);
        groups.putIfAbsent(d == null ? 'Other' : DateFormat('MMMM y').format(d), () => []).add(a);
      }
      return EssScaffold(
        onRefresh: controller.load,
        floatingAction: EssFab(label: 'New hotel'.tr, onPressed: openHotelForm),
        header: EssHeader(
          eyebrow: 'Request & submissions'.tr,
          title: 'Hotel',
          subtitle: 'Accommodation for your business trips'.tr,
          bottom: EssChipBar(labels: controller.filters, selected: controller.filter.value, onDark: true, onSelected: (i) => controller.filter.value = i),
        ),
        children: [
          if (controller.isLoading.value)
            const LoadingView(count: 3, itemHeight: 160)
          else if (controller.failed.value)
            ErrorView(title: "Couldn't load your hotels".tr, onRetry: controller.load)
          else if (list.isEmpty)
            EmptyView(
              title: controller.filter.value == 0 ? 'No hotel requests yet'.tr : 'Nothing here'.tr,
              message: 'Ask HR to book a hotel for an approved trip.'.tr,
              icon: Icons.hotel_outlined,
              actionLabel: 'New hotel'.tr,
              onAction: openHotelForm,
            )
          else
            for (final g in groups.entries) ...[
              EssSectionLabel(g.key),
              for (final a in g.value) _HotelCard(item: a, controller: controller, onMore: a.appStatus.isCancelable ? () => _actions(a) : null),
            ],
          SizedBox(height: 72.sp),
        ],
      );
    });
  }
}

class _HotelCard extends StatelessWidget {
  const _HotelCard({required this.item, required this.controller, this.onMore});

  final ModelAccommodation item;
  final ControllerHotelHistory controller;
  final VoidCallback? onMore;

  @override
  Widget build(BuildContext context) {
    final s = item.appStatus;
    return EssRequestCard(
      icon: Icons.hotel_outlined,
      iconColor: appOrange,
      iconBackground: appOrangeSoft,
      title: item.hotelName,
      subtitle: item.isPartner ? 'Partner hotel'.tr : 'Other hotel',
      onMore: onMore,
      rows: [
        ('Trip ID'.tr, (item.idDinas ?? '').isEmpty ? null : '#${item.idDinas}'),
        ('Stay'.tr, Format.dateRange(item.startDate, item.endDate)),
        ('Nights'.tr, item.nights == 0 ? null : '${item.nights}'),
        ('Notes'.tr, item.deskripsi),
        ...item.decidedBy.rows,
      ],
      extra: [
        // Semua hotel yang Booked perlu dikonfirmasi; Issued → e-Voucher (non-partner) atau GL (partner).
        if (s == AppStatus.booked)
          EssBookingBox(
            text: 'HR booked it. Check the e-Voucher, then confirm or reject.'.tr,
            viewLabel: 'View booking'.tr,
            onView: (item.bookingFilePath ?? '').isEmpty ? null : () => FileService.open(item.bookingFilePath!),
            onReject: () => controller.reject(item),
            onConfirm: () => controller.confirm(item),
          ),
        if (s == AppStatus.issued && (item.tiketFilePath ?? '').isNotEmpty)
          Padding(
            padding: EdgeInsets.only(top: 10.sp),
            child: EssButton(
              label: item.isPartner ? 'View GL'.tr : 'View e-Voucher'.tr,
              icon: Icons.description_outlined,
              variant: EssButtonVariant.secondary,
              size: EssButtonSize.small,
              onPressed: () => FileService.open(item.tiketFilePath!),
            ),
          ),
      ],
      status: s,
      statusText: item.status,
      footnote: switch (s) {
        AppStatus.rejected => item.rejectedReason,
        AppStatus.canceled => item.canceledReason,
        AppStatus.pending => 'Waiting for HR to book'.tr,
        _ => null,
      },
    );
  }
}

void openHotelForm() {
  Get.delete<ControllerHotelForm>(force: true);
  Get.put(ControllerHotelForm());
  Get.to(() => const ScreenHotelForm());
}

/// Form hotel (canvas HotelForm, HotelSheet, TripSelectSheet).
class ScreenHotelForm extends StatelessWidget {
  const ScreenHotelForm({super.key});

  ControllerHotelForm get c => Get.find<ControllerHotelForm>();

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final t = c.trip.value;
      final first = DateTime.tryParse(t?.startDate ?? '');
      final last = DateTime.tryParse(t?.endDate ?? '');
      final n = c.nights;
      return EssScaffold(
        header: EssHeader(
          leading: EssHeaderLeading.close,
          bright: true,
          eyebrow: 'Accommodation request'.tr,
          titleWidget: Text(n == 0 ? 'New hotel'.tr : (n == 1 ? '1 night'.tr : '@n nights'.trWith({'n': '$n'})), style: AppText.hero),
          subtitle: t == null ? 'Pick an approved business trip first.'.tr : 'Trip: @value · @value2'.trWith({'value': t.purpose ?? '-', 'value2': Format.dateRange(t.startDate, t.endDate)}),
        ),
        bottomBar: EssBottomBar(children: [EssButton(label: 'Submit request'.tr, onPressed: c.isLoading.value ? null : c.submit)]),
        children: [
          if (c.isLoading.value)
            const LoadingView(count: 4, itemHeight: 60)
          else ...[
            EssPickerRow(
              label: 'Business Trip'.tr,
              required: true,
              value: t?.purpose,
              placeholder: 'Select trip'.tr,
              error: c.errors['trip'],
              onTap: () async {
                final x = await pickActiveTrip(c.trips, t);
                if (x != null) c.pickTrip(x);
              },
            ),
            EssSectionLabel('Hotel preference'.tr),
            EssSegmented(labels: ['Partner hotel'.tr, 'Other hotel'], selected: c.partner.value ? 0 : 1, onChanged: (i) {
              c.partner.value = i == 0;
              c.errors.remove('hotel');
            }),
            if (c.partner.value)
              EssPickerRow(
                label: 'Hotel',
                required: true,
                value: c.hotel.value?.name,
                placeholder: 'Select hotel'.tr,
                error: c.errors['hotel'],
                onTap: () async {
                  // Hotel partner disaring per trip (kota tujuan + level jabatan), jadi trip dulu.
                  if (t == null) {
                    c.errors['trip'] = 'Pick the business trip first'.tr;
                    return;
                  }
                  final city = c.destinationNames;
                  final h = await SearchPickerSheet.show<ModelHotel>(
                    title: 'Select hotel'.tr,
                    subtitle: city == null ? 'Partner hotels'.tr : 'Partner hotels in @city'.trWith({'city': city}),
                    items: c.hotels,
                    label: (x) => x.name ?? '-',
                    searchHint: 'Search hotel'.tr,
                    emptyText: 'No partner hotel here. Use Other hotel.'.tr,
                    icon: Icons.hotel_outlined,
                  );
                  if (h != null) {
                    c.hotel.value = h;
                    c.errors.remove('hotel');
                  }
                },
              )
            else
              EssTextField(label: 'Hotel name'.tr, required: true, controller: c.otherName, hint: 'Hotel others (if not listed)'.tr, error: c.errors['hotel']),
            TravelDatePair(
              startLabel: 'Start date *'.tr,
              endLabel: 'End date *'.tr,
              start: c.start.value,
              end: c.end.value,
              error: c.errors['dates'],
              onStart: () async {
                final d = await DatePickerSheet.show(title: 'Check-in'.tr, initial: c.start.value, firstDate: first, lastDate: last);
                if (d != null) {
                  c.start.value = d;
                  c.errors.remove('dates');
                }
              },
              onEnd: () async {
                final d = await DatePickerSheet.show(title: 'Check-out'.tr, initial: c.end.value, firstDate: c.start.value ?? first, lastDate: last);
                if (d != null) {
                  c.end.value = d;
                  c.errors.remove('dates');
                }
              },
            ),
            EssTextField(label: 'Accommodation requests'.tr, controller: c.note, hint: 'Additional request...'.tr),
            EssInfoNote('Dates fall inside the trip. HR books it and sends the e-Voucher for you to confirm.'.tr),
          ],
        ],
      );
    });
  }
}
