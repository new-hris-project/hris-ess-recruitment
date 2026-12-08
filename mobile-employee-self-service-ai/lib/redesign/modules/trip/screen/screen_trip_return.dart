import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_location_sheet.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_return.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';

/// Buka form tiket pulang; controller baru tiap kali. true = trip berubah, daftar / detail perlu dimuat ulang.
Future<bool> openTripReturn(DinasDetail trip) async {
  Get.delete<ControllerTripReturn>(force: true);
  final c = Get.put(ControllerTripReturn(trip));
  final r = await Get.to(() => const ScreenTripReturn());
  return r == true || c.savedEnd;
}

/// Tiket pulang single trip. Hanya sesudah disetujui OM; form baru tidak meminta tiket pulang.
class ScreenTripReturn extends StatelessWidget {
  const ScreenTripReturn({super.key});

  ControllerTripReturn get c => Get.find<ControllerTripReturn>();

  void _unfocus() => FocusManager.instance.primaryFocus?.unfocus();

  Future<void> _pickType() async {
    _unfocus();
    final x = await SearchPickerSheet.show<DinasTransportType>(
      title: 'Type of transport'.tr,
      items: c.transportTypes,
      label: (x) => x.nama,
      isSelected: (x) => x.kode == c.type.value?.kode,
      searchable: false,
    );
    if (x != null) c.setType(x);
  }

  Future<void> _pickProvider(DinasTransportType t, String label) async {
    _unfocus();
    c.providers = await c.api.operators(t.kode) ?? const [];
    final x = await SearchPickerSheet.show<DinasOption>(
      title: label,
      subtitle: 'Your preference. Office Management picks the final one when booking.'.tr,
      items: [...c.providers, operatorOtherOption],
      label: (x) => x.nama,
      isSelected: (x) => x.kode == (c.isOtherProvider.value ? operatorOtherOption.kode : c.provider.value?.kode),
    );
    if (x == null) return;
    c.clearProvider();
    if (x == operatorOtherOption) {
      c.isOtherProvider.value = true;
    } else {
      c.provider.value = x;
    }
  }

  Future<void> _pickLocation(DinasTransportType t, {required bool from}) async {
    _unfocus();
    final city = from ? c.lastLeg.toCode : c.trip.originCity;
    final cityName = from ? c.lastLeg.to : c.trip.originCityName;
    if (city == null) return;
    if (t.pickByCity) {
      final r = await TripLocationSheet.show(
        title: from ? 'From @placeWord'.trWith({'placeWord': t.placeWord}) : 'To @placeWord'.trWith({'placeWord': t.placeWord}),
        load: (code) async => await c.api.locations(code, locationType: t.locationType) ?? const <DinasLocation>[],
        startCity: DinasOption(kode: city, nama: cityName ?? city),
        domestic: !c.trip.isInternational,
        selected: (from ? c.fromLocation.value : c.toLocation.value)?.kode,
      );
      if (r != null) (from ? c.fromLocation : c.toLocation).value = r.$1;
      return;
    }
    final items = await c.api.locations(city, locationType: t.locationType);
    if (items == null || items.isEmpty) {
      CustomToast.error('No @placeWord found in @value. Pick another type of transport.'.trWith({'placeWord': t.placeWord, 'value': cityName ?? 'this city'.tr}));
      return;
    }
    final x = await SearchPickerSheet.show<DinasLocation>(
      title: from ? 'From @placeWord'.trWith({'placeWord': t.placeWord}) : 'To @placeWord'.trWith({'placeWord': t.placeWord}),
      subtitle: cityName,
      items: items,
      label: (x) => x.label,
      isSelected: (x) => x.kode == (from ? c.fromLocation.value : c.toLocation.value)?.kode,
    );
    if (x == null) return;
    (from ? c.fromLocation : c.toLocation).value = x;
  }

  Future<void> _pickDay() async {
    _unfocus();
    final today = dateOnly(DateTime.now());
    final first = c.firstDay ?? today;
    final d = await DatePickerSheet.show(title: 'Departure date'.tr, initial: c.day.value, firstDate: first, lastDate: DateTime(today.year + 10, 12, 31));
    if (d != null) c.day.value = d;
  }

  Future<void> _pickTime() async {
    _unfocus();
    final x = await TimePickerSheet.show(title: 'Departure time'.tr, initial: c.time.value);
    if (x != null) c.time.value = x;
  }

  @override
  Widget build(BuildContext context) {
    final t = c.trip;
    return Obx(() {
      final header = EssHeader(leading: EssHeaderLeading.close, eyebrow: 'Business Trip · #@id'.trWith({'id': t.id}), title: 'Add return transport'.tr, subtitle: c.route);
      if (c.loading.value) return EssScaffold(header: header, children: const [LoadingView(count: 4, itemHeight: 64)]);
      if (c.failed.value) return EssScaffold(header: header, children: [ErrorView(onRetry: c.load)]);
      final type = c.type.value;
      final provider = type == null ? 'Provider'.tr : providerLabel(type);
      final place = type?.placeWord ?? 'place';
      final people = c.livePassengers;
      return EssScaffold(
        header: header,
        bottomBar: EssBottomBar(children: [
          EssButton(label: 'Cancel'.tr, variant: EssButtonVariant.secondary, onPressed: () => Get.back()),
          EssButton(label: 'Add return'.tr, onPressed: c.saving.value ? null : c.save),
        ]),
        children: [
          EssInfoNote(t.autoApproved ? 'No approval needed. Office Management sees the return next.'.tr : 'Adding the return sends this trip back to @value for approval, then Office Management.'.trWith({'value': t.approverName ?? 'your leader'.tr}), icon: Icons.info_outline_rounded),
          EssPickerRow(label: 'Type of transport'.tr, required: true, value: type?.nama, onTap: _pickType),
          if (type != null) ...[
            if (asksOperator(type)) EssPickerRow(label: provider, value: c.isOtherProvider.value ? operatorOtherOption.nama : c.provider.value?.nama, placeholder: 'Any'.tr, onTap: () => _pickProvider(type, provider)),
            if (asksOperator(type) && c.isOtherProvider.value) EssTextField(label: 'Other @value'.trWith({'value': provider.toLowerCase()}), optional: true, controller: c.otherProvider, hint: 'Type the name'.tr, maxLength: 150),
            if (type.hasLocations) ...[
              EssPickerRow(label: 'From @place'.trWith({'place': place}), placeholder: 'Any'.tr, value: c.fromLocation.value?.label, caption: c.lastLeg.to, onTap: () => _pickLocation(type, from: true)),
              EssPickerRow(label: 'To @place'.trWith({'place': place}), placeholder: 'Any'.tr, value: c.toLocation.value?.label, caption: t.originCityName, onTap: () => _pickLocation(type, from: false)),
            ] else if (type.isIntercity) ...[
              // Bus, Train, Ship: kota asal dan tujuan.
              Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Expanded(child: EssTextField(label: 'From'.tr, required: true, controller: c.fromPlace, hint: c.lastLeg.to)),
                SizedBox(width: 12.sp),
                Expanded(child: EssTextField(label: 'To'.tr, required: true, controller: c.toPlace, hint: t.originCityName ?? 'Destination city'.tr)),
              ]),
            ] else ...[
              EssTextField(label: 'From'.tr, required: true, controller: c.fromPlace, hint: 'Pick-up place in @to'.trWith({'to': c.lastLeg.to})),
              EssTextField(label: 'To'.tr, required: true, controller: c.toPlace, hint: 'Drop-off place in @value'.trWith({'value': t.originCityName ?? 'the city'.tr})),
            ],
          ],
          EssPickerRow(label: 'Departure date'.tr, required: true, value: c.day.value == null ? null : DateFormat('EEE d MMM y').format(c.day.value!), onTap: _pickDay),
          EssPickerRow(label: 'Departure time'.tr, required: true, value: c.time.value == null ? null : '${c.time.value!.hour.toString().padLeft(2, '0')}:${c.time.value!.minute.toString().padLeft(2, '0')}', onTap: _pickTime),
          if (c.movesEnd) EssInfoNote('This is after the trip end date. The end date moves to this day.'.tr, icon: Icons.event_outlined),
          if (people.length > 1) ...[
            EssFormSection('On this ticket'.tr, required: true),
            Wrap(spacing: 6.sp, runSpacing: 6.sp, children: [
              for (final p in people) EssChip(label: p.name, selected: c.passengers.contains(p.id), onTap: () => c.togglePassenger(p.id)),
            ]),
          ],
          EssTextField(label: 'Notes'.tr, optional: true, controller: c.note, hint: 'Seat, baggage...'.tr),
          if (c.error.value != null) Text(c.error.value!, style: AppText.caption.copyWith(color: appDanger)),
        ],
      );
    });
  }
}
