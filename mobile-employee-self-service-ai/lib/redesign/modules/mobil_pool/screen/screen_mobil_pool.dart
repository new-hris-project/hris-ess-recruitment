import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/mobil_pool/controller/controller_mobil_pool.dart';
import 'package:mobile_employee_self_service/redesign/modules/mobil_pool/model/model_mobil_pool.dart';
import 'package:mobile_employee_self_service/redesign/modules/mobil_pool/services/service_mobil_pool.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

String _date(String v) {
  final d = DateTime.tryParse(v);
  return d == null ? v : DateFormat('EEE d MMM y').format(d);
}

/// Menu Mobil Pool (pengguna 18-12-2026): minta mobil pool tanpa perjalanan dinas, tanpa approval atasan; OM memproses di HRIS.
class ScreenMobilPool extends StatelessWidget {
  ScreenMobilPool({super.key});

  final c = findOrPutController(() => ControllerMobilPool());

  @override
  Widget build(BuildContext context) {
    return Obx(() => EssScaffold(
          onRefresh: c.load,
          floatingAction: EssFab(label: 'New request'.tr, onPressed: () => openMobilPoolForm(onSent: c.load)),
          header: EssHeader(eyebrow: 'Request & submissions'.tr, title: 'Mobil Pool'.tr, subtitle: 'A company car with a driver, for work outside a business trip'.tr),
          children: [
            if (c.isLoading.value)
              const LoadingView(count: 3, itemHeight: 140)
            else if (c.error.value.isNotEmpty && c.rows.isEmpty)
              ErrorView(title: c.error.value, onRetry: c.load)
            else if (c.rows.isEmpty)
              EmptyView(
                title: 'No Mobil Pool request yet'.tr,
                message: 'Ask for a pool car; Office Management picks the car and the driver.'.tr,
                icon: Icons.directions_car_outlined,
                actionLabel: 'New request'.tr,
                onAction: () => openMobilPoolForm(onSent: c.load),
              )
            else ...[
              EssSectionLabel('Your requests'.tr),
              for (final r in c.rows) MobilPoolCard(r, onCancel: () => c.cancel(r)),
            ],
            SizedBox(height: 72.sp),
          ],
        ));
  }
}

/// Kartu satu pengajuan: tanggal, jam, lokasi, tujuan, status, dan mobil yang diberikan OM.
class MobilPoolCard extends StatelessWidget {
  const MobilPoolCard(this.r, {super.key, this.onCancel});

  final MobilPoolRequest r;
  final VoidCallback? onCancel;

  String? get _footnote {
    if (r.status == 'rejected') return r.rejectReason == null ? null : 'Reason: @reason'.trWith({'reason': r.rejectReason!});
    if (r.waitingTrip) return 'Sent to Office Management when the trip is approved'.tr;
    if (r.status == 'pending') return 'Waiting for Office Management'.tr;
    return null;
  }

  @override
  Widget build(BuildContext context) {
    return EssRequestCard(
      icon: Icons.directions_car_outlined,
      iconColor: appSky,
      iconBackground: appSkySoft,
      title: '${_date(r.date)} · ${r.start} - ${r.end}',
      subtitle: r.location,
      rows: [
        ('Destination'.tr, r.destination),
        ('Passengers'.tr, '${r.passengers}'),
        ('Cars'.tr, '@n requested'.trWith({'n': '${r.carsAsked}'})),
        for (final (i, m) in r.cars.indexed)
          ('${'Car'.tr}${r.cars.length > 1 ? ' ${i + 1}' : ''}', [m.plate, if (m.type != null) m.type!, if (m.description != null) m.description!].join(' · ')),
      ],
      status: r.appStatus,
      footnote: _footnote,
      footnoteBelow: true,
      onMore: onCancel != null && r.canCancel
          ? () => EssBottomSheet.show(
                title: 'Mobil Pool'.tr,
                subtitle: '${_date(r.date)} · ${r.start} - ${r.end}',
                child: EssActionRow(
                  icon: Icons.close_rounded,
                  label: 'Cancel request'.tr,
                  danger: true,
                  onTap: () {
                    Get.back();
                    onCancel!();
                  },
                ),
              )
          : null,
    );
  }
}

/// Bagian Mobil Pool di tab Transport detail trip: daftar pengajuan trip ini dan tombol tambah.
class MobilPoolTripSection extends StatelessWidget {
  MobilPoolTripSection({super.key, required this.tripId, required this.canAdd}) : c = Get.isRegistered<ControllerMobilPool>(tag: 'pool-$tripId') ? Get.find<ControllerMobilPool>(tag: 'pool-$tripId') : Get.put(ControllerMobilPool(tripId: tripId), tag: 'pool-$tripId');

  final String tripId;
  final bool canAdd;
  final ControllerMobilPool c;

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      if (!canAdd && c.rows.isEmpty) return const SizedBox.shrink();
      return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        SizedBox(height: 10.sp),
        EssSectionLabel('Mobil Pool'.tr, caps: true),
        if (c.error.value.isNotEmpty && c.rows.isEmpty) Padding(padding: EdgeInsets.only(bottom: 8.sp), child: Text(c.error.value, style: AppText.caption)),
        for (final r in c.rows) MobilPoolCard(r, onCancel: () => c.cancel(r)),
        if (canAdd)
          EssButton(
            label: 'Request Mobil Pool'.tr,
            icon: Icons.directions_car_outlined,
            size: EssButtonSize.medium,
            variant: EssButtonVariant.secondary,
            onPressed: () => openMobilPoolForm(tripId: tripId, onSent: c.load),
          ),
      ]);
    });
  }
}

/// Buka form: isi lokasi dimuat dulu (hanya lokasi yang punya mobil pool).
Future<void> openMobilPoolForm({String? tripId, VoidCallback? onSent}) async {
  LoadingDialog.show(message: 'Loading...'.tr);
  final (form, message) = await ServiceMobilPool().form(tripId: tripId);
  LoadingDialog.hide();
  if (form == null) {
    CustomToast.error(message.isEmpty ? "Couldn't open the form".tr : message);
    return;
  }
  if (form.locations.isEmpty) {
    CustomToast.error('No location has a pool car yet'.tr);
    return;
  }
  Get.delete<ControllerMobilPoolForm>(force: true);
  Get.put(ControllerMobilPoolForm(form, tripId: tripId));
  final sent = await Get.to(() => const ScreenMobilPoolForm());
  if (sent == true) onSent?.call();
}

class ScreenMobilPoolForm extends StatelessWidget {
  const ScreenMobilPoolForm({super.key});

  ControllerMobilPoolForm get c => Get.find<ControllerMobilPoolForm>();

  Future<void> _pickLocation() async {
    final v = await SearchPickerSheet.show<MobilPoolLocation>(
      title: 'Location'.tr,
      subtitle: 'Only locations that have pool cars'.tr,
      items: c.form.locations,
      label: (x) => x.name,
      caption: (x) => '@n cars'.trWith({'n': '${x.cars}'}),
      isSelected: (x) => x.code == c.location.value,
      icon: Icons.location_on_outlined,
    );
    if (v != null) {
      c.location.value = v.code;
      c.errors.remove('location');
      c.errors.remove('cars'); // the limit of cars follows the location
    }
  }

  Future<void> _pickDate() async {
    final today = DateTime.now();
    final from = DateTime.tryParse(c.form.tripStart ?? '');
    final to = DateTime.tryParse(c.form.tripEnd ?? '');
    final first = from != null && from.isAfter(today) ? from : DateTime(today.year, today.month, today.day);
    final d = await DatePickerSheet.show(title: 'Date'.tr, initial: c.date.value ?? first, firstDate: first, lastDate: to ?? DateTime(today.year + 1, today.month, today.day));
    if (d != null) {
      c.date.value = d;
      c.errors.remove('date');
      c.errors.remove('start'); // "already passed" follows the date
    }
  }

  TimeOfDay? _hourAfter(TimeOfDay? t) => t == null ? null : TimeOfDay(hour: t.hour >= 23 ? 23 : t.hour + 1, minute: t.hour >= 23 ? 59 : t.minute);

  Future<void> _pickTime(bool start) async {
    final t = await TimePickerSheet.show(title: (start ? 'Start time' : 'End time').tr, initial: (start ? c.start.value : c.end.value) ?? (start ? const TimeOfDay(hour: 8, minute: 0) : _hourAfter(c.start.value)));
    if (t == null) return;
    (start ? c.start : c.end).value = t;
    c.errors.remove(start ? 'start' : 'end');
    if (start) c.errors.remove('end'); // "after the start time" follows the start
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final p = c.place;
      return EssScaffold(
        header: EssHeader(
          leading: EssHeaderLeading.close,
          bright: true,
          eyebrow: c.tripId == null ? 'Mobil Pool'.tr : 'Mobil Pool · @id'.trWith({'id': c.tripId!}),
          title: 'Request a pool car'.tr,
          subtitle: c.tripId == null || c.form.tripApproved ? 'No approval needed: Office Management processes it'.tr : 'Office Management processes it once your trip is approved'.tr,
        ),
        bottomBar: EssBottomBar(children: [EssButton(label: 'Submit request'.tr, onPressed: c.isSubmitting.value ? null : c.submit)]),
        children: [
          EssPickerRow(label: 'Location'.tr, required: true, value: p?.name, caption: p == null ? null : '@n cars'.trWith({'n': '${p.cars}'}), error: c.errors['location'], onTap: _pickLocation),
          EssPickerRow(label: 'Date'.tr, required: true, value: c.date.value == null ? null : DateFormat('EEE d MMM y').format(c.date.value!), error: c.errors['date'], onTap: _pickDate),
          EssPickerRow(label: 'Start time'.tr, required: true, value: c.start.value == null ? null : ControllerMobilPoolForm.hm(c.start.value), error: c.errors['start'], onTap: () => _pickTime(true)),
          EssPickerRow(label: 'End time'.tr, required: true, value: c.end.value == null ? null : ControllerMobilPoolForm.hm(c.end.value), error: c.errors['end'], onTap: () => _pickTime(false)),
          EssTextField(label: 'Destination'.tr, required: true, controller: c.destination, hint: 'For example: client office in Sudirman'.tr, maxLength: 255, error: c.errors['destination']),
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(
              child: EssTextField(label: 'Passengers'.tr, required: true, controller: c.passengers, keyboardType: TextInputType.number, inputFormatters: [FilteringTextInputFormatter.digitsOnly], error: c.errors['passengers']),
            ),
            SizedBox(width: 10.sp),
            Expanded(
              child: EssTextField(label: 'Number of cars'.tr, required: true, controller: c.cars, keyboardType: TextInputType.number, inputFormatters: [FilteringTextInputFormatter.digitsOnly], error: c.errors['cars']),
            ),
          ]),
          EssInfoNote('Office Management picks the car and tells you the driver. You can cancel until the start time.'.tr),
        ],
      );
    });
  }
}
