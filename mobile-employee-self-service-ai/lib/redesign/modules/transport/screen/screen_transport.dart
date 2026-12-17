import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_travel.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/transport/model/model_transport.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_travel_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_travel_history.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Riwayat transport (canvas TransportHistory, TransportActions, BookingConfirm, RejectReason).
class ScreenTransportHistory extends StatelessWidget {
  ScreenTransportHistory({super.key});

  final controller = findOrPutController(() => ControllerTransportHistory());

  void _actions(ModelTransport t) {
    EssBottomSheet.show(
      title: 'Transport actions'.tr,
      subtitle: '${t.route} · ${t.appStatus.label}',
      child: EssActionRow(icon: Icons.cancel_outlined, label: 'Cancel request'.tr, danger: true, onTap: () {
        Get.back();
        controller.cancel(t);
      }),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final list = controller.visible;
      final groups = <String, List<ModelTransport>>{};
      for (final t in list) {
        final d = Format.parse(t.departureDate);
        groups.putIfAbsent(d == null ? 'Other' : DateFormat('MMMM y').format(d), () => []).add(t);
      }
      return EssScaffold(
        onRefresh: controller.load,
        floatingAction: EssFab(label: 'New transport'.tr, onPressed: openTransportForm),
        header: EssHeader(
          eyebrow: 'Request & submissions'.tr,
          title: 'Transport'.tr,
          subtitle: 'Flight and train bookings for your trips'.tr,
          bottom: EssChipBar(labels: controller.filters, selected: controller.filter.value, onDark: true, onSelected: (i) => controller.filter.value = i),
        ),
        children: [
          if (controller.isLoading.value)
            const LoadingView(count: 3, itemHeight: 160)
          else if (controller.failed.value)
            ErrorView(title: "Couldn't load your transport".tr, onRetry: controller.load)
          else if (list.isEmpty)
            EmptyView(
              title: controller.filter.value == 0 ? 'No transport requests yet'.tr : 'Nothing here'.tr,
              message: 'Ask HR to book a flight or train for an approved trip.'.tr,
              icon: Icons.directions_bus_outlined,
              actionLabel: 'New transport'.tr,
              onAction: openTransportForm,
            )
          else
            for (final g in groups.entries) ...[
              EssSectionLabel(g.key),
              for (final t in g.value) _TransportCard(item: t, onMore: t.appStatus.isCancelable ? () => _actions(t) : null, controller: controller),
            ],
          SizedBox(height: 72.sp),
        ],
      );
    });
  }
}

class _TransportCard extends StatelessWidget {
  const _TransportCard({required this.item, required this.controller, this.onMore});

  final ModelTransport item;
  final ControllerTransportHistory controller;
  final VoidCallback? onMore;

  @override
  Widget build(BuildContext context) {
    final s = item.appStatus;
    final d = Format.parse(item.departureDate);
    return EssRequestCard(
      icon: transportIcon(item.jenisTransport),
      iconColor: appSky,
      iconBackground: appSkySoft,
      title: item.route,
      subtitle: item.jenisTransport,
      onMore: onMore,
      rows: [
        ('Trip ID'.tr, (item.idDinas ?? '').isEmpty ? null : '#${item.idDinas}'),
        ('Date'.tr, d == null ? item.departureDate : DateFormat('EEE d MMM y').format(d)),
        ('Time'.tr, d == null ? null : DateFormat('HH:mm').format(d)),
        ('Notes'.tr, item.deskripsi),
        ...item.decidedBy.rows,
      ],
      extra: [
        // Aplikasi lama: Booked → setujui atau tolak pesanan HR; Issued → buka e-Ticket.
        if (s == AppStatus.booked)
          EssBookingBox(
            text: 'HR booked it. Check the booking, then confirm or reject.'.tr,
            onView: (item.bookingFilePath ?? '').isEmpty ? null : () => FileService.open(item.bookingFilePath!),
            onReject: () => controller.reject(item),
            onConfirm: () => controller.confirm(item),
          ),
        if (s == AppStatus.issued && (item.tiketFilePath ?? '').isNotEmpty)
          Padding(
            padding: EdgeInsets.only(top: 10.sp),
            child: EssButton(label: 'View e-Ticket'.tr, icon: Icons.confirmation_number_outlined, variant: EssButtonVariant.secondary, size: EssButtonSize.small, onPressed: () => FileService.open(item.tiketFilePath!)),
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

void openTransportForm() {
  Get.delete<ControllerTransportForm>(force: true);
  Get.put(ControllerTransportForm());
  Get.to(() => const ScreenTransportForm());
}

Future<ModelTrip?> pickActiveTrip(List<ModelTrip> trips, ModelTrip? current) => SearchPickerSheet.show<ModelTrip>(
      title: 'Select business trip'.tr,
      subtitle: 'Only approved trips that have not ended'.tr,
      items: trips,
      label: (t) => t.purpose ?? '-',
      caption: (t) => [t.destination, Format.dateRange(t.startDate, t.endDate)].whereType<String>().where((s) => s.isNotEmpty).join(' · '),
      isSelected: (t) => t.id == current?.id,
      emptyText: 'No approved trip yet'.tr,
      icon: Icons.flight_takeoff_rounded,
    );

/// Form transport (canvas TransportForm, TripSelectSheet, PickerSheet).
class ScreenTransportForm extends StatelessWidget {
  const ScreenTransportForm({super.key});

  ControllerTransportForm get c => Get.find<ControllerTransportForm>();

  Future<void> _city(bool isFrom) async {
    final x = await SearchPickerSheet.showRemote<ModelCity>(
      title: isFrom ? 'Select departure city'.tr : 'Select arrival city'.tr,
      fetch: (text, page) async {
        final r = await ServiceTravel().cityPage(text: text, page: page);
        return r == null ? null : PickerPage(r.$1, r.$2);
      },
      label: (x) => x.name ?? x.code ?? '-',
      searchHint: 'Search city'.tr,
      icon: Icons.location_on_outlined,
    );
    if (x != null) c.setCity(x, isFrom: isFrom);
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final t = c.trip.value;
      final first = DateTime.tryParse(t?.startDate ?? '');
      final last = DateTime.tryParse(t?.endDate ?? '');
      final today = dateOnly(DateTime.now());
      return EssScaffold(
        header: EssHeader(
          leading: EssHeaderLeading.close,
          bright: true,
          eyebrow: 'Transport request'.tr,
          titleWidget: Text(
            c.from.value == null && c.to.value == null ? 'New transport'.tr : '${c.from.value?.name ?? '…'} → ${c.to.value?.name ?? '…'}',
            style: AppText.display.copyWith(fontSize: 30.sp),
          ),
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
                if (x != null) {
                  c.trip.value = x;
                  c.errors.remove('trip');
                  c.date.value ??= DateTime.tryParse(x.startDate ?? '');
                }
              },
            ),
            const EssSectionLabel('Transport'),
            EssSegmented(labels: transportTypes, selected: c.type.value, onChanged: (i) => c.type.value = i),
            EssPickerRow(label: 'Departure city'.tr, required: true, value: c.from.value?.name, error: c.errors['from'], onTap: () => _city(true)),
            EssPickerRow(label: 'Arrival city'.tr, required: true, value: c.to.value?.name, error: c.errors['to'], onTap: () => _city(false)),
            TravelDateTimeRow(
              date: c.date.value,
              time: c.time.value,
              onDate: () async {
                final d = await DatePickerSheet.show(
                  title: 'Departure date'.tr,
                  initial: c.date.value,
                  firstDate: first != null && first.isAfter(today) ? first : today,
                  lastDate: last,
                );
                if (d != null) {
                  c.date.value = d;
                  c.errors.remove('when');
                }
              },
              onTime: () async {
                final x = await TimePickerSheet.show(title: 'Departure time'.tr, initial: c.time.value);
                if (x != null) {
                  c.time.value = x;
                  c.errors.remove('when');
                }
              },
            ),
            if (c.errors['when'] != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(c.errors['when']!, style: AppText.caption.copyWith(color: appDanger))),
            EssTextField(label: 'Notes'.tr, controller: c.note, hint: 'Additional request...'.tr),
            EssInfoNote('Only approved trips can be picked. HR books it, then you confirm the booking here.'.tr),
          ],
        ],
      );
    });
  }
}
