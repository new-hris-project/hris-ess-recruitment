import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_location_sheet.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_item_edit.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip_form.dart';

DateFormat get _dayText => DateFormat('EEE d MMM y');
const _noPreference = DinasOption(kode: '', nama: 'No preference');

void _unfocus() => FocusManager.instance.primaryFocus?.unfocus();

Future<DateTime?> _pickDate(String title, DateTime? initial, DateTime? first, DateTime? last) {
  _unfocus();
  final today = dateOnly(DateTime.now());
  final from = first ?? today;
  return DatePickerSheet.show(title: title, initial: initial ?? from, firstDate: from, lastDate: last ?? DateTime(today.year + 10, 12, 31));
}

String _time(TimeOfDay t) => '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';

/// true = tersimpan, detail perlu dimuat ulang.
Future<bool> openTripTransportEdit(DinasDetail trip, DinasLeg leg, {DinasTransportRow? row}) async {
  Get.delete<ControllerTripTransportEdit>(force: true);
  Get.put(ControllerTripTransportEdit(trip, leg, row));
  return await Get.to(() => const ScreenTripTransportEdit()) == true;
}

Future<bool> openTripHotelEdit(DinasDetail trip, DinasLeg leg, {DinasHotelRow? row}) async {
  Get.delete<ControllerTripHotelEdit>(force: true);
  Get.put(ControllerTripHotelEdit(trip, leg, row));
  return await Get.to(() => const ScreenTripHotelEdit()) == true;
}

class ScreenTripTransportEdit extends StatelessWidget {
  const ScreenTripTransportEdit({super.key});

  ControllerTripTransportEdit get c => Get.find<ControllerTripTransportEdit>();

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
    final code = from ? c.leg.fromCode : c.leg.toCode;
    final city = from ? c.leg.from : c.leg.to;
    if (code == null) return;
    _unfocus();
    if (t.pickByCity) {
      final r = await TripLocationSheet.show(
        title: from ? 'From @placeWord'.trWith({'placeWord': t.placeWord}) : 'To @placeWord'.trWith({'placeWord': t.placeWord}),
        load: (city) async => await c.api.locations(city, locationType: t.locationType) ?? const <DinasLocation>[],
        startCity: DinasOption(kode: code, nama: city),
        domestic: !c.trip.isInternational,
        selected: (from ? c.fromLocation.value : c.toLocation.value)?.kode,
      );
      if (r != null) (from ? c.fromLocation : c.toLocation).value = r.$1;
      return;
    }
    final items = await c.api.locations(code, locationType: t.locationType) ?? const <DinasLocation>[];
    if (items.isEmpty) {
      CustomToast.error('No @placeWord found in @city.'.trWith({'placeWord': t.placeWord, 'city': city}));
      return;
    }
    final x = await SearchPickerSheet.show<DinasLocation>(
      title: from ? 'From @placeWord'.trWith({'placeWord': t.placeWord}) : 'To @placeWord'.trWith({'placeWord': t.placeWord}),
      subtitle: city,
      items: items,
      label: (x) => x.label,
      isSelected: (x) => x.kode == (from ? c.fromLocation.value?.kode : c.toLocation.value?.kode),
      icon: Icons.location_on_outlined,
    );
    if (x != null) (from ? c.fromLocation : c.toLocation).value = x;
  }

  Future<void> _pickTime(String title, Rxn<TimeOfDay> target) async {
    _unfocus();
    final x = await TimePickerSheet.show(title: title, initial: target.value);
    if (x != null) target.value = x;
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final header = EssHeader(leading: EssHeaderLeading.close, eyebrow: 'Business Trip · #@id'.trWith({'id': c.trip.id}), title: c.row == null ? 'Add transport'.tr : 'Edit transport'.tr, subtitle: '${c.leg.from} → ${c.leg.to}');
      if (c.loading.value) return EssScaffold(header: header, children: const [LoadingView(count: 4, itemHeight: 64)]);
      if (c.failed.value) return EssScaffold(header: header, children: [ErrorView(onRetry: c.load)]);
      final type = c.type.value;
      final provider = type == null ? 'Provider'.tr : providerLabel(type);
      final place = type?.placeWord ?? 'place';
      final people = c.livePassengers;
      final dateLabel = c.isRental ? 'Pickup date'.tr : 'Departure date'.tr;
      final timeLabel = c.isRental ? 'Pickup time'.tr : 'Departure time'.tr;
      return EssScaffold(
        header: header,
        bottomBar: EssBottomBar(children: [
          EssButton(label: 'Cancel'.tr, variant: EssButtonVariant.secondary, onPressed: () => Get.back()),
          EssButton(label: 'Save'.tr, onPressed: c.saving.value ? null : c.save),
        ]),
        children: [
          EssPickerRow(
            label: 'Type of transport'.tr,
            required: true,
            value: type?.nama,
            onTap: () async {
              _unfocus();
              final x = await SearchPickerSheet.show<DinasTransportType>(title: 'Type of transport'.tr, items: c.transportTypes, label: (x) => x.nama, isSelected: (x) => x.kode == type?.kode, searchable: false);
              if (x != null) c.setType(x);
            },
          ),
          if (type != null) ...[
            if (asksOperator(type)) EssPickerRow(label: provider, value: c.isOtherProvider.value ? operatorOtherOption.nama : c.provider.value?.nama, placeholder: 'Any'.tr, onTap: () => _pickProvider(type, provider)),
            if (asksOperator(type) && c.isOtherProvider.value)
              EssTextField(label: 'Other @value'.trWith({'value': provider.toLowerCase()}), optional: true, controller: c.otherProvider, hint: 'Type the name'.tr, maxLength: 150, error: c.otherError.value, onChanged: (_) => c.checkOther()),
            if (c.isRental) ...[
              EssTextField(label: 'Pickup location'.tr, required: true, controller: c.fromPlace, hint: 'Pick-up place in @to'.trWith({'to': c.leg.to})),
              CheckboxListTile(
                value: c.returnAtPickup.value,
                onChanged: (v) => c.returnAtPickup.value = v ?? true,
                title: Text('Return at the pickup location'.tr, style: AppText.bodyStrong),
                subtitle: Text('Untick to enter a different dropoff place'.tr, style: AppText.caption),
                activeColor: appInk,
                contentPadding: EdgeInsets.zero,
                controlAffinity: ListTileControlAffinity.leading,
              ),
              if (!c.returnAtPickup.value) EssTextField(label: 'Dropoff location (return)'.tr, required: true, controller: c.toPlace, hint: 'Drop-off place in @to'.trWith({'to': c.leg.to})),
            ] else if (c.usesLocations) ...[
              EssPickerRow(label: 'From @place'.trWith({'place': place}), placeholder: 'Any'.tr, value: c.fromLocation.value?.label, caption: c.leg.from, onTap: () => _pickLocation(type, from: true)),
              EssPickerRow(label: 'To @place'.trWith({'place': place}), placeholder: 'Any'.tr, value: c.toLocation.value?.label, caption: c.leg.to, onTap: () => _pickLocation(type, from: false)),
            ] else if (c.isExtraBus) ...[
              Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Expanded(child: EssTextField(label: 'From'.tr, required: true, controller: c.fromPlace, hint: 'City'.tr)),
                SizedBox(width: 12.sp),
                Expanded(child: EssTextField(label: 'To'.tr, required: true, controller: c.toPlace, hint: 'City'.tr)),
              ]),
              if (c.canRoundTrip)
                EssSwitchRow(
                    title: 'Round trip'.tr,
                    value: c.roundTrip.value,
                    onChanged: (v) {
                      c.roundTrip.value = v;
                      if (!v) {
                        c.backDay.value = null;
                        c.backTime.value = null;
                      }
                    }),
            ] else ...[
              EssTextField(label: 'From'.tr, required: true, controller: c.fromPlace, hint: 'Departure city'.tr),
              EssTextField(label: 'To'.tr, required: true, controller: c.toPlace, hint: 'Destination city'.tr),
            ],
          ],
          EssPickerRow(
            label: dateLabel,
            required: true,
            value: c.day.value == null ? null : _dayText.format(c.day.value!),
            onTap: () async {
              final d = await _pickDate(dateLabel, c.day.value, c.firstDay, c.lastDay);
              if (d != null) c.day.value = d;
            },
          ),
          EssPickerRow(label: timeLabel, required: true, value: c.time.value == null ? null : _time(c.time.value!), onTap: () => _pickTime(timeLabel, c.time)),
          if (c.isRoundExtra) ...[
            EssPickerRow(
              label: 'Return date'.tr,
              required: true,
              value: c.backDay.value == null ? null : _dayText.format(c.backDay.value!),
              onTap: () async {
                final d = await _pickDate('Return date'.tr, c.backDay.value ?? c.day.value, c.day.value ?? c.firstDay, c.lastDay);
                if (d != null) c.backDay.value = d;
              },
            ),
            EssPickerRow(label: 'Return time'.tr, required: true, value: c.backTime.value == null ? null : _time(c.backTime.value!), onTap: () => _pickTime('Return time'.tr, c.backTime)),
          ],
          if (c.isRental) ...[
            EssPickerRow(
              label: 'Dropoff date'.tr,
              required: true,
              value: c.dropDay.value == null ? null : _dayText.format(c.dropDay.value!),
              onTap: () async {
                final d = await _pickDate('Dropoff date'.tr, c.dropDay.value ?? c.day.value, c.day.value ?? c.firstDay, c.lastDay);
                if (d != null) c.dropDay.value = d;
              },
            ),
            EssPickerRow(label: 'Dropoff time'.tr, required: true, value: c.dropTime.value == null ? null : _time(c.dropTime.value!), onTap: () => _pickTime('Dropoff time'.tr, c.dropTime)),
          ],
          if (c.hasReturn) EssPickerRow(label: 'Return time'.tr, required: true, value: c.backTime.value == null ? null : _time(c.backTime.value!), onTap: () => _pickTime('Return time'.tr, c.backTime)),
          if (people.length > 1) ...[
            EssFormSection('On this ticket'.tr, required: true),
            Wrap(spacing: 6.sp, runSpacing: 6.sp, children: [
              for (final p in people) EssChip(label: p.name, selected: c.passengers.contains(p.id), onTap: () => c.togglePassenger(p.id)),
            ]),
          ],
          EssTextField(label: 'Notes'.tr, optional: true, controller: c.note, hint: 'Seat, baggage, pick-up details...'.tr),
          if (c.error.value != null) Padding(padding: EdgeInsets.only(top: 10.sp), child: Text(c.error.value!, style: AppText.caption.copyWith(color: appDanger))),
        ],
      );
    });
  }
}

class ScreenTripHotelEdit extends StatelessWidget {
  const ScreenTripHotelEdit({super.key});

  ControllerTripHotelEdit get c => Get.find<ControllerTripHotelEdit>();

  Future<void> _pickHotel() async {
    final code = c.leg.toCode;
    if (code == null) return;
    _unfocus();
    final items = await c.api.hotels(code, nik: c.hotelNik) ?? const <DinasOption>[];
    if (items.isEmpty) {
      CustomToast.error('No partner hotel in @to for this employee. Choose Other hotel.'.trWith({'to': c.leg.to}));
      return;
    }
    final x = await SearchPickerSheet.show<DinasOption>(title: 'Select hotel'.tr, subtitle: 'Partner hotels in @to'.trWith({'to': c.leg.to}), items: items, label: (x) => x.nama, isSelected: (x) => x.kode == c.hotel.value?.kode, icon: Icons.hotel_outlined);
    if (x != null) c.hotel.value = x;
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final people = c.trip.passengers.where((p) => !p.removed).toList();
      return EssScaffold(
        header: EssHeader(leading: EssHeaderLeading.close, eyebrow: 'Business Trip · #@id'.trWith({'id': c.trip.id}), title: c.row == null ? 'Add hotel'.tr : 'Edit hotel'.tr, subtitle: c.leg.to),
        bottomBar: EssBottomBar(children: [
          EssButton(label: 'Cancel'.tr, variant: EssButtonVariant.secondary, onPressed: () => Get.back()),
          EssButton(label: 'Save'.tr, onPressed: c.saving.value ? null : c.save),
        ]),
        children: [
          SizedBox(height: 8.sp),
          EssSegmented(labels: ['Partner hotel'.tr, 'Other hotel'], selected: c.partner.value ? 0 : 1, onChanged: (i) => c.partner.value = i == 0),
          if (c.partner.value)
            EssPickerRow(label: 'Preferred hotel'.tr, required: true, value: c.hotel.value?.nama, onTap: _pickHotel)
          else
            EssTextField(label: 'Hotel name'.tr, required: true, controller: c.otherName, hint: 'Type the hotel name'.tr),
          TravelDatePair(
            startLabel: 'Check-in *'.tr,
            endLabel: 'Check-out *'.tr,
            start: c.checkIn.value,
            end: c.checkOut.value,
            onStart: () async {
              final d = await _pickDate('Check-in'.tr, c.checkIn.value, c.firstDay, c.lastDay);
              if (d == null) return;
              c.checkIn.value = d;
              if (c.checkOut.value != null && !c.checkOut.value!.isAfter(d)) c.checkOut.value = null;
            },
            onEnd: () async {
              final d = await _pickDate('Check-out'.tr, c.checkOut.value, c.checkIn.value ?? c.firstDay, c.lastDay);
              if (d != null) c.checkOut.value = d;
            },
          ),
          if (c.roomsLocked)
            EssKeyValue(label: 'Rooms'.tr, value: '@value. Office Management can change this.'.trWith({'value': '${c.rooms.value}'}), labelWidth: 96)
          else
            TripRoomStepper(value: c.rooms.value, onChanged: (v) => c.rooms.value = v),
          EssPickerRow(
            label: 'Breakfast'.tr,
            value: c.breakfast.value == null ? null : (c.breakfast.value! ? 'Include breakfast'.tr : 'No breakfast'.tr),
            placeholder: 'No preference'.tr,
            onTap: () async {
              _unfocus();
              final x = await SearchPickerSheet.show<DinasOption>(
                title: 'Breakfast'.tr,
                items: [_noPreference, DinasOption(kode: '1', nama: 'Include breakfast'.tr), DinasOption(kode: '0', nama: 'No breakfast'.tr)],
                label: (x) => x.nama,
                isSelected: (x) => x.kode == (c.breakfast.value == null ? '' : (c.breakfast.value! ? '1' : '0')),
                searchable: false,
              );
              if (x != null) c.breakfast.value = x.kode.isEmpty ? null : x.kode == '1';
            },
          ),
          EssSwitchRow(title: 'Smoking room'.tr, value: c.smoking.value, onChanged: (v) => c.smoking.value = v),
          if (people.length > 1) ...[
            EssFormSection('Guests in this hotel'.tr, required: true),
            Wrap(spacing: 6.sp, runSpacing: 6.sp, children: [
              for (final p in people) EssChip(label: p.name, selected: c.guests.contains(p.id), onTap: () => c.toggleGuest(p.id)),
            ]),
          ],
          EssTextField(label: 'Accommodation requests'.tr, optional: true, controller: c.note, hint: 'Late check-in, high floor...'.tr),
          if (c.error.value != null) Padding(padding: EdgeInsets.only(top: 10.sp), child: Text(c.error.value!, style: AppText.caption.copyWith(color: appDanger))),
        ],
      );
    });
  }
}

/// Isi permintaan reschedule, dikirim oleh detail trip. Atasan menyetujui dulu, lalu OM.
class TripReschedule {
  const TripReschedule({required this.first, required this.second, this.time, this.secondTime, required this.reason});

  /// Transport: tanggal berangkat. Hotel: check-in.
  final DateTime first;

  /// Hotel: check-out. Transport: tanggal pulang bila ada.
  final DateTime? second;
  final TimeOfDay? time;

  /// Jam pulang / dropoff. Sebelumnya jam berangkat ikut dikirim sebagai jam pulang (2026-12-15).
  final TimeOfDay? secondTime;
  final String reason;
}

/// Form reschedule tiket atau hotel yang sudah issued.
class TripRescheduleForm extends StatefulWidget {
  const TripRescheduleForm({super.key, required this.hotel, this.rental = false, this.hasReturn = false, this.first, this.second, this.time, this.clash, this.firstDay, this.lastDay});

  final bool hotel;

  /// Sewa mobil: label Pickup / Dropoff, dan OM langsung issue.
  final bool rental;
  final bool hasReturn;
  final DateTime? first;
  final DateTime? second;
  final TimeOfDay? time;

  /// Rentang tanggal tujuan ini (keberangkatan tujuan s/d tujuan berikutnya / akhir trip). Tanggal baru harus di dalamnya.
  final DateTime? firstDay;
  final DateTime? lastDay;

  /// Pesan bila waktu baru bentrok dengan tiket lain di trip ini.
  final String? Function(DateTime at)? clash;

  @override
  State<TripRescheduleForm> createState() => _TripRescheduleFormState();
}

class _TripRescheduleFormState extends State<TripRescheduleForm> {
  late DateTime? _first = widget.first;
  late DateTime? _second = widget.second;
  late TimeOfDay? _time = widget.time;
  late TimeOfDay? _secondTime = _needsSecondTime && widget.second != null ? TimeOfDay.fromDateTime(widget.second!) : null;
  final _reason = TextEditingController();
  String? _error;

  bool get _needsSecond => widget.hotel || widget.hasReturn;
  bool get _needsSecondTime => !widget.hotel && widget.hasReturn;

  /// Pulang / dropoff tidak setelah berangkat / pickup.
  bool get _secondNotAfter {
    final a = _first, b = _second, t = _time, u = _secondTime;
    if (!_needsSecondTime || a == null || b == null || t == null || u == null) return false;
    return !DateTime(b.year, b.month, b.day, u.hour, u.minute).isAfter(DateTime(a.year, a.month, a.day, t.hour, t.minute));
  }

  /// Jadwal yang dipilih sama persis dengan jadwal sekarang.
  bool get _unchanged =>
      widget.first != null &&
      dateOnly(_first!) == dateOnly(widget.first!) &&
      (widget.hotel || _time == widget.time) &&
      (!_needsSecond || widget.second == null || dateOnly(_second!) == dateOnly(widget.second!)) &&
      (!_needsSecondTime || widget.second == null || _secondTime == TimeOfDay.fromDateTime(widget.second!));

  /// Jam 24 jam, sama dengan layar lain (08:00, bukan 8:00 AM).
  String? _hm(TimeOfDay? t) => t == null ? null : '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';

  /// Hari pertama yang boleh dipilih: awal rentang, tapi tidak sebelum hari ini (kecuali seluruh rentang sudah lewat).
  DateTime? get _min {
    final start = widget.firstDay == null ? null : dateOnly(widget.firstDay!);
    final today = dateOnly(DateTime.now());
    final end = widget.lastDay == null ? null : dateOnly(widget.lastDay!);
    if (start == null || start.isAfter(today)) return start;
    return end != null && today.isAfter(end) ? start : today;
  }

  DateTime? get _max => widget.lastDay == null ? null : dateOnly(widget.lastDay!);

  bool _inRange(DateTime d) {
    final day = dateOnly(d);
    return !(_min != null && day.isBefore(_min!)) && !(_max != null && day.isAfter(_max!));
  }

  /// Tanggal lama di luar rentang tidak dipakai sebagai pilihan awal kalender.
  DateTime? _initial(DateTime? d) => d != null && _inRange(d) ? d : null;

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  void _save() {
    final reason = _reason.text.trim();
    setState(() {
      _error = _first == null || (_needsSecond && _second == null) || (!widget.hotel && _time == null) || (_needsSecondTime && _secondTime == null)
          ? 'Pick the new dates'.tr
          : (!_inRange(_first!) || (_second != null && _needsSecond && !_inRange(_second!)))
          ? 'The new dates must stay within @value – @value2'.trWith({'value': _dayText.format(_min ?? _first!), 'value2': _max == null ? 'the trip end'.tr : _dayText.format(_max!)})
          : (widget.hotel && !_second!.isAfter(_first!)
              ? 'Check-out must be after check-in'.tr
              : (_secondNotAfter ? (widget.rental ? 'The dropoff must be after the pickup' : 'The return must be after the departure').tr : (_unchanged ? 'The new schedule is the same as the current one'.tr : (reason.isEmpty ? 'Enter the reason'.tr : null))));
    });
    if (_error != null) return;
    final d = _first!, t = _time;
    final clash = t == null ? null : widget.clash?.call(DateTime(d.year, d.month, d.day, t.hour, t.minute));
    if (clash != null) {
      setState(() => _error = clash);
      return;
    }
    Get.back(result: TripReschedule(first: _first!, second: _needsSecond ? _second : null, time: _time, secondTime: _needsSecondTime ? _secondTime : null, reason: reason));
  }

  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      EssPickerRow(
        label: widget.hotel ? 'New check-in'.tr : (widget.rental ? 'New pickup date' : 'New departure date').tr,
        required: true,
        value: _first == null ? null : _dayText.format(_first!),
        onTap: () async {
          final d = await _pickDate('Date'.tr, _initial(_first), _min, _max);
          if (d != null) setState(() => _first = d);
        },
      ),
      if (!widget.hotel)
        EssPickerRow(
          label: (widget.rental ? 'New pickup time' : 'New departure time').tr,
          required: true,
          value: _hm(_time),
          onTap: () async {
            _unfocus();
            final x = await TimePickerSheet.show(title: (widget.rental ? 'Pickup time' : 'Departure time').tr, initial: _time);
            if (x != null) setState(() => _time = x);
          },
        ),
      if (_needsSecond)
        EssPickerRow(
          label: widget.hotel ? 'New check-out'.tr : (widget.rental ? 'New dropoff date' : 'New return date').tr,
          required: true,
          value: _second == null ? null : _dayText.format(_second!),
          onTap: () async {
            final d = await _pickDate('Date'.tr, _initial(_second), _first ?? _min, _max);
            if (d != null) setState(() => _second = d);
          },
        ),
      if (_needsSecondTime)
        EssPickerRow(
          label: (widget.rental ? 'New dropoff time' : 'New return time').tr,
          required: true,
          value: _hm(_secondTime),
          onTap: () async {
            _unfocus();
            final x = await TimePickerSheet.show(title: (widget.rental ? 'Dropoff time' : 'Return time').tr, initial: _secondTime);
            if (x != null) setState(() => _secondTime = x);
          },
        ),
      EssTextField(label: 'Reason'.tr, required: true, controller: _reason, hint: 'e.g. The meeting moved'.tr, maxLines: 2),
      EssInfoNote(
          (widget.hotel
                  ? 'Your leader approves first, then Office Management checks with the hotel. Your booking stays valid during this request.'
                  : widget.rental
                  ? 'Your leader approves first, then Office Management arranges the new schedule. Your rental car stays valid during this request.'
                  : 'Your leader approves first, then Office Management checks with the agent. Your ticket stays valid during this request.')
              .tr,
          icon: Icons.info_outline_rounded),
      if (_error != null) Padding(padding: EdgeInsets.only(top: 8.sp), child: Text(_error!, style: AppText.caption.copyWith(color: appDanger))),
      SizedBox(height: 16.sp),
      EssButton(label: 'Send request'.tr, onPressed: _save),
    ]);
  }
}
