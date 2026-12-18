import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/mobil_pool/screen/screen_mobil_pool.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_city_picker.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_location_sheet.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_dinas_detail.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip_dinas_edit.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip_item_edit.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip_return.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_destination_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_item_card.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_status_badges.dart';

// Getter, bukan final: DateFormat memakai bahasa saat dibuat, jadi harus ikut bahasa aplikasi yang aktif.
DateFormat get _long => DateFormat('EEE d MMM y');
DateFormat get _short => DateFormat('EEE d MMM');
const _noPreference = DinasOption(kode: '', nama: 'No preference');

String _day(DateTime? d) => d == null ? '-' : _long.format(d);

/// Pilih dulu untuk siapa trip ini, lalu buka form yang sesuai. Employee muncul bila ada orang lain yang boleh dipilih.
/// Controller baru tiap kali supaya form selalu bersih.
Future<void> openTripForm() async {
  LoadingDialog.show(message: 'Loading...'.tr);
  final people = await ServiceDinas().employees();
  LoadingDialog.hide();
  final hasOthers = DinasEmployee.others(people ?? const [], Session.user?.nik).isNotEmpty;
  final options = TripFor.values.where((x) => x != TripFor.employee || hasOthers);
  final f = await EssBottomSheet.show<TripFor>(
    title: 'Who is this trip for?'.tr,
    child: Column(children: [
      for (final x in options) EssActionRow(icon: x.icon, label: x.label, caption: x.caption, onTap: () => Get.back(result: x)),
    ]),
  );
  if (f == null) return;
  Get.delete<ControllerTripForm>(force: true);
  Get.put(ControllerTripForm(f));
  await Get.to(() => const ScreenTripForm());
}

/// Form Business trip bertahap (canvas row 5b).
class ScreenTripForm extends StatelessWidget {
  const ScreenTripForm({super.key});

  ControllerTripForm get c => Get.find<ControllerTripForm>();

  /// Lepas fokus dari kolom teks sebelum sheet dibuka; kalau tidak, halaman loncat balik ke kolom itu saat sheet ditutup.
  void _unfocus() => FocusManager.instance.primaryFocus?.unfocus();

  Future<DateTime?> _date(String title, DateTime? initial, {DateTime? first, DateTime? last}) {
    _unfocus();
    final today = dateOnly(DateTime.now());
    return DatePickerSheet.show(title: title, initial: initial, firstDate: first ?? today, lastDate: last ?? DateTime(today.year + 10, 12, 31));
  }

  /// Kota dicari dan dimuat per halaman di server.
  Future<DinasOption?> _pickCity(String title, String? selected) async {
    _unfocus();
    // Regional: provinsi dipilih dulu, kotanya dari provinsi itu.
    if (c.isRegional && c.province.value == null) {
      c.provinceError.value = 'Pick the province'.tr;
      CustomToast.error('Pick the province first'.tr);
      return null;
    }
    return TripCityPicker.pick(
      title: title,
      subtitle: c.isRegional ? c.province.value!.nama : null,
      selected: selected,
      domestic: !c.isInternational,
      area: c.cityArea,
      province: c.province.value?.kode,
      international: c.isInternational,
    );
  }

  Future<DinasOption?> _pick(String title, List<DinasOption> items, String? selected, {String? subtitle, IconData? icon, bool searchable = true}) {
    _unfocus();
    return SearchPickerSheet.show<DinasOption>(title: title, subtitle: subtitle, items: items, label: (x) => x.nama, isSelected: (x) => x.kode == selected, searchable: searchable, icon: icon);
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final steps = c.steps;
      final i = c.step.value.clamp(0, steps.length - 1);
      final name = steps[i];
      final last = i == steps.length - 1;
      final bar = steps.where((s) => s != 'Summary').toList();
      return PopScope(
        canPop: i == 0,
        onPopInvokedWithResult: (didPop, _) {
          if (!didPop) c.back();
        },
        child: EssScaffold(
          // Kunci per langkah: setiap langkah dibuka dari atas.
          key: ValueKey(name),
          header: EssHeader(
            leading: EssHeaderLeading.close,
            actions: [Text('New trip · @label'.trWith({'label': c.tripFor.label}), style: AppText.caption.copyWith(color: appOnDarkFaint))],
            eyebrow: name == 'Summary' ? 'Summary' : null,
            titleWidget: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              if (name != 'Summary') ...[_StepBar(steps: bar, current: i), SizedBox(height: 14.sp)],
              Text(name == 'Main' ? 'Business Trip'.tr : (name == 'Summary' ? 'Check before sending'.tr : name.tr), style: AppText.display.copyWith(fontSize: 30.sp)),
              if (name == 'Main') ...[SizedBox(height: 6.sp), Text('Requested today · @value'.trWith({'value': _day(c.requestDate)}), style: AppText.caption.copyWith(color: appOnDarkFaint))],
            ]),
          ),
          bottomBar: EssBottomBar(children: [
            EssButton(label: i == 0 ? 'Cancel'.tr : 'Back'.tr, variant: EssButtonVariant.secondary, onPressed: i == 0 ? () => Get.back() : c.back),
            EssButton(label: last ? 'Confirm & submit'.tr : (steps[i + 1] == 'Summary' ? 'Summary' : 'Next'.tr), onPressed: c.loading.value || c.loadFailed.value ? null : (last ? c.submit : c.next)),
          ]),
          children: [
            if (c.loading.value)
              const LoadingView(count: 4, itemHeight: 64)
            else if (c.loadFailed.value)
              ErrorView(onRetry: c.load)
            else
              switch (name) {
                'Main' => _main(),
                'Transport' => _transport(),
                'Hotel' => _hotel(),
                _ => _summary(),
              },
          ],
        ),
      );
    });
  }

  // ---------- Main: urutan dari tim, form datar tanpa card ----------
  Widget _main() {
    final f = c.tripFor;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      if (f == TripFor.employee)
        EssPickerRow(
          key: c.fieldKey('who'),
          label: 'Employee'.tr,
          required: true,
          value: c.employee.value?.nama,
          caption: c.employee.value == null ? null : 'NIK ${c.employee.value!.nik}',
          placeholder: 'Pick the employee'.tr,
          error: c.whoError.value,
          onTap: () async {
            if (c.employees.isEmpty) {
              CustomToast.error('There is nobody you can create a trip for'.tr);
              return;
            }
            _unfocus();
            final x = await SearchPickerSheet.show<DinasEmployee>(
              title: 'Employee'.tr,
              items: c.employees,
              label: (x) => '${x.nama} · ${x.nik}',
              isSelected: (x) => x.nik == c.employee.value?.nik,
            );
            if (x != null) c.setEmployee(x);
          },
        ),
      if (f == TripFor.guest) ...[
        KeyedSubtree(key: c.fieldKey('who'), child: _guestList()),
        EssPickerRow(
            label: 'Company'.tr,
            required: true,
            value: c.guestCompany.value?.nama,
            placeholder: 'Pick the company'.tr,
            onTap: () async {
              final x = await _pick('Company'.tr, c.companies, c.guestCompany.value?.kode, icon: Icons.apartment_rounded);
              if (x != null) {
                c.guestCompany.value = x;
                c.whoError.value = null;
              }
            }),
      ],
      EssTextField(key: c.fieldKey('purpose'), label: 'Purpose'.tr, required: true, controller: c.purpose, hint: 'e.g. Audit of field office'.tr, error: c.purposeError.value),
      // Mulai dan akhir trip tidak diisi: diambil dari tanggal di rute.
      EssFormSection('Trip type'.tr, required: true),
      EssSegmented(labels: ['Domestic'.tr, 'International'], selected: c.scope.value.index, onChanged: (i) => c.scope.value = TripScope.values[i]),
      // Domestic: National (antar provinsi) atau Regional (di dalam satu provinsi). Kota From / To mengikuti pilihan ini.
      if (!c.isInternational) ...[
        EssFormSection('Domestic area'.tr, required: true),
        EssSegmented(labels: [for (final a in TripDomesticArea.values) a.label], selected: c.area.value.index, onChanged: (i) => c.setArea(TripDomesticArea.values[i])),
        EssInfoNote(
          c.isRegional
              ? 'Inside one province. Pick the province first, then any city or regency in it.'.tr
              : 'Between provinces. Stations and hotels of the whole province come with the city you pick.'.tr,
          icon: Icons.map_outlined,
        ),
        if (c.isRegional)
          EssPickerRow(
            key: c.fieldKey('province'),
            label: 'Province'.tr,
            required: true,
            value: c.province.value?.nama,
            caption: c.province.value == null ? null : citiesCaption(c.province.value!.cityCount),
            placeholder: 'Pick the province'.tr,
            error: c.provinceError.value,
            onTap: () async {
              _unfocus();
              final p = await TripCityPicker.pickProvince(selected: c.province.value?.kode);
              if (p != null) c.setProvince(p);
            },
          ),
      ],
      EssTextField(label: 'Description'.tr, optional: true, controller: c.description, hint: 'Anything Office Management should know'.tr),
      EssFormSection('Route type'.tr, required: true),
      EssSegmented(labels: [for (final r in TripRouteType.values) r.label], selected: c.routeType.value.index, onChanged: (i) => c.setRouteType(TripRouteType.values[i])),
      EssSectionLabel('Destination'.tr, caps: true, trailing: c.routeType.value == TripRouteType.multi ? _LinkButton(label: 'Add'.tr, onPressed: c.addDestination) : null),
      for (var n = 0; n < c.destinations.length; n++) _destination(n),
      // Single trip: perkiraan tanggal pulang diisi paling akhir, setelah tujuan.
      if (c.routeType.value == TripRouteType.single)
        EssPickerRow(
          key: c.fieldKey('estimate'),
          label: 'Estimated return date'.tr,
          required: true,
          value: c.estimatedReturn.value == null ? null : _day(c.estimatedReturn.value),
          error: c.estimateError.value,
          onTap: () async {
            final d = await _date('Estimated return date'.tr, c.estimatedReturn.value ?? c.destinations.last.depart, first: c.destinations.last.depart);
            if (d != null) {
              c.estimatedReturn.value = d;
              c.estimateError.value = null;
            }
          },
        ),
      EssSwitchRow(title: 'Include transport'.tr, value: c.requestType.value.hasTransport, onChanged: (v) => c.setInclude(transport: v)),
      EssSwitchRow(title: 'Include hotel'.tr, value: c.requestType.value.hasHotel, onChanged: (v) => c.setInclude(hotel: v)),
      SizedBox(height: 14.sp),
      EssInfoNote([
        'Approver: @approver.'.trWith({'approver': c.approver}),
        if (!c.isGuest && !c.isEmployee) 'Company: @company.'.trWith({'company': c.company}),
        switch (c.requestType.value) {
          TripRequestType.transport => 'Office Management books the tickets.'.tr,
          TripRequestType.hotel => 'Office Management books the hotel.'.tr,
          TripRequestType.none => 'There is nothing to book.'.tr,
          TripRequestType.both => 'Office Management books the tickets and hotel.'.tr,
        },
      ].join(' ')),
    ]);
  }

  Widget _destination(int n) {
    final d = c.destinations[n];
    final round = c.routeType.value == TripRouteType.round;
    final rows = <Widget>[
      _PickPair(
        left: (
          'From *'.tr,
          d.from?.nama,
          () async {
            final x = await _pickCity('From city'.tr, d.from?.kode);
            if (x != null) {
              d.from = x;
              d.error = null;
              c.destinations.refresh();
            }
          }
        ),
        right: (
          'To *'.tr,
          d.to?.nama,
          () async {
            final x = await _pickCity('To city'.tr, d.to?.kode);
            if (x != null) {
              d.to = x;
              d.error = null;
              c.destinations.refresh();
            }
          }
        ),
      ),
      // Round trip: Start – Return date. Multi trip: Start – End date di setiap tujuan kecuali yang kembali ke kota asal.
      if (round || c.hasEndDate(d))
        TravelDatePair(
          startLabel: 'Start date *'.tr,
          endLabel: round ? 'Return date *'.tr : 'End date *'.tr,
          start: d.depart,
          end: d.back,
          error: d.error,
          onStart: () => _pickDepart(d),
          onEnd: () async {
            final title = round ? 'Return date'.tr : 'End date'.tr;
            final x = await _date(title, d.back ?? d.depart ?? c.earliestDepart(d), first: d.depart ?? c.earliestDepart(d));
            if (x != null) c.setBack(d, x);
          },
        )
      else
        EssPickerRow(label: 'Start date'.tr, required: true, value: d.depart == null ? null : _day(d.depart), error: d.error, onTap: () => _pickDepart(d)),
    ];
    if (c.destinations.length == 1) return Column(key: c.fieldKey(d), crossAxisAlignment: CrossAxisAlignment.stretch, children: rows);
    return _Group(
      key: c.fieldKey(d),
      title: 'Destination @value'.trWith({'value': '${n + 1}'}),
      trailing: IconButton(tooltip: 'Remove destination'.tr, onPressed: () => c.removeDestination(n), icon: Icon(Icons.delete_outline_rounded, size: 18.sp, color: appDanger)),
      children: rows,
    );
  }

  Future<void> _pickDepart(TripDestination d) async {
    // Tujuan pertama menentukan mulai trip, jadi hanya dibatasi hari ini; tujuan berikutnya mulai paling awal di End date
    // tujuan sebelumnya (atau tanggal berangkatnya bila End date belum diisi).
    // Mengganti tanggal ini mengosongkan tanggal sesudahnya yang jadi lebih awal (ControllerTripForm.setDepart).
    final earliest = c.earliestDepart(d);
    final x = await _date('Start date'.tr, d.depart ?? earliest, first: earliest);
    if (x != null) c.setDepart(d, x);
  }

  /// Daftar tamu ringkas: satu baris per tamu, tombol Add di judul.
  Widget _guestList() => Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        EssSectionLabel('Guests'.tr, caps: true, trailing: _LinkButton(label: 'Add guest'.tr, onPressed: () => _guestSheet(null))),
        for (final g in c.guests) _guestRow(g),
        if (c.whoError.value != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(c.whoError.value!, style: AppText.caption.copyWith(color: appDanger))),
      ]);

  // ---------- Transport ----------
  Widget _transport() {
    final t = c.traveller;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      if (c.isGuest) _guestList() else _PersonRow(initials: t.initials, name: t.name, caption: 'NIK ${t.nik}'),
      for (final (name, p) in c.passports) _passport(name, p),
      SizedBox(height: 10.sp),
      EssPickerRow(
          label: 'Type of transport'.tr,
          required: true,
          value: c.transportType.value?.nama,
          onTap: () async {
            _unfocus();
            final x = await SearchPickerSheet.show<DinasTransportType>(
              title: 'Type of transport'.tr,
              subtitle: c.tickets.length > 1 ? 'Used for every ticket; you can change one ticket below'.tr : null,
              items: c.types.transportTypes,
              label: (x) => x.nama,
              isSelected: (x) => x.kode == c.transportType.value?.kode,
              searchable: false,
            );
            if (x != null) c.setTransportTypeAll(x);
          }),
      for (var n = 0; n < c.tickets.length; n++) ..._ticket(n),
    ]);
  }

  /// Paspor per penumpang, hanya pada penerbangan internasional.
  Widget _passport(String name, TripPassport p) => _Group(
        key: c.fieldKey(p),
        title: 'Passport'.tr,
        subtitle: name,
        margin: 12.sp,
        children: [
          EssTextField(
            label: 'Passport number'.tr,
            required: true,
            controller: p.number,
            error: p.numberError,
            onChanged: (_) {
              if (p.numberError == null) return;
              p.numberError = null;
              c.tickets.refresh();
            },
          ),
          EssPickerRow(
            label: 'Passport expiry'.tr,
            required: true,
            value: p.expiry == null ? null : DateFormat('d MMM y').format(p.expiry!),
            error: p.expiryError,
            onTap: () async {
              final today = dateOnly(DateTime.now());
              final x = await _date('Passport expiry'.tr, p.expiry ?? c.effectiveEnd ?? today, first: c.effectiveEnd, last: DateTime(today.year + 15, 12, 31));
              if (x != null) {
                p.expiry = x;
                p.expiryError = null;
                c.tickets.refresh();
              }
            },
          ),
        ],
      );

  /// Bandara / stasiun / pelabuhan asal atau tujuan. Tidak wajib: boleh kosong, atau "Other" dengan teks bebas bila
  /// tidak ada di daftar. Office Management yang menentukan lokasinya saat booking.
  List<Widget> _locationRows(TripTicket t, TripDestination d, {required bool from}) {
    final place = t.type.placeWord;
    final other = from ? t.fromOther : t.toOther;
    return [
      EssPickerRow(
        label: (from ? 'From @place' : 'To @place').trWith({'place': place}),
        value: other ? locationOtherOption.nama.tr : (from ? t.fromLocation : t.toLocation)?.label,
        caption: (from ? d.from : d.to)?.nama,
        placeholder: 'Any'.tr,
        onTap: () => _pickLocation(t, d, from: from),
      ),
      if (other)
        EssTextField(
          label: 'Other @value'.trWith({'value': place}),
          optional: true,
          controller: from ? t.fromPlace : t.toPlace,
          hint: 'Type the name'.tr,
          maxLength: 150,
        ),
    ];
  }

  void _setLocation(TripTicket t, {required bool from, required DinasLocation location, required String city}) {
    t.clearLocation(from: from);
    if (location == locationOtherOption) {
      (from ? t.fromPlace : t.toPlace).clear();
      from ? t.fromOther = true : t.toOther = true;
    } else if (from) {
      t
        ..fromLocation = location
        ..fromCity = city;
    } else {
      t
        ..toLocation = location
        ..toCity = city;
    }
    t.error = null;
    c.tickets.refresh();
  }

  Future<void> _pickLocation(TripTicket t, TripDestination d, {required bool from}) async {
    final city = from ? d.from : d.to;
    if (city == null) return;
    _unfocus();
    final title = (from ? 'From @placeWord' : 'To @placeWord').trWith({'placeWord': t.type.placeWord});
    final selected = (from ? t.fromOther : t.toOther) ? locationOtherOption.kode : (from ? t.fromLocation : t.toLocation)?.kode;
    if (t.type.pickByCity) {
      final r = await TripLocationSheet.show(
        title: title,
        load: (code) => c.locationsIn(code, t.type.locationType!),
        startCity: city,
        domestic: !c.isInternational,
        selected: selected,
        other: locationOtherOption,
      );
      if (r != null) _setLocation(t, from: from, location: r.$1, city: r.$2);
      return;
    }
    // Daftar kosong tetap dibuka: "Other" selalu ada untuk lokasi yang tidak ada di daftar.
    final items = await c.locationsIn(city.kode, t.type.locationType!);
    final x = await SearchPickerSheet.show<DinasLocation>(
      title: title,
      subtitle: city.nama,
      items: [...items, locationOtherOption],
      label: (x) => x == locationOtherOption ? x.nama.tr : x.label,
      caption: (x) => x == locationOtherOption ? 'Not in the list? Type it yourself.'.tr : null,
      isSelected: (x) => x.kode == selected,
      icon: Icons.location_on_outlined,
    );
    if (x != null) _setLocation(t, from: from, location: x, city: city.kode);
  }

  /// Tanggal tiket utama: berangkat di dalam rentang tujuannya, pulang dari tanggal berangkat tiket sampai tanggal pulang tujuan.
  Future<void> _pickTicketDate(TripTicket t, int n, {required bool back}) async {
    final d = c.destinations[n];
    if (back) {
      final day = await _date('Return date'.tr, c.ticketBackDate(t), first: c.ticketDate(t), last: d.back);
      if (day != null) c.setTicketBackDate(t, day);
    } else {
      final day = await _date('Departure date'.tr, c.ticketDate(t), first: d.depart, last: c.windowEnd(n));
      if (day != null) c.setTicketDate(t, day);
    }
  }

  /// Maskapai / penyedia, dengan "Other" dan teks bebas yang boleh kosong.
  List<Widget> _operatorRows(TripTicket t) {
    if (!asksOperator(t.type)) return const [];
    final provider = providerLabel(t.type);
    return [
      EssPickerRow(
          label: provider,
          value: t.isOtherOperator ? operatorOtherOption.nama : t.operator?.nama,
          placeholder: 'Any'.tr,
          onTap: () async {
            _unfocus();
            final items = await c.operatorsFor(t.type.kode);
            final x = await _pick(provider, [...items, operatorOtherOption], t.isOtherOperator ? operatorOtherOption.kode : t.operator?.kode);
            if (x == null) return;
            c.clearOperator(t);
            if (x == operatorOtherOption) {
              t.isOtherOperator = true;
            } else {
              t.operator = x;
            }
            c.tickets.refresh();
          }),
      if (t.isOtherOperator)
        EssTextField(
          label: 'Other @value'.trWith({'value': provider.toLowerCase()}),
          optional: true,
          controller: t.otherOperator,
          hint: 'Type the name'.tr,
          maxLength: 150,
          error: t.otherOperatorError,
          onChanged: (_) => c.checkOtherOperator(t),
        ),
    ];
  }

  Widget _passengerChips(TripTicket t) => Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        EssFormSection('On this ticket'.tr, required: true),
        Wrap(spacing: 6.sp, runSpacing: 6.sp, children: [
          for (final p in c.passengerNames) EssChip(label: p, selected: t.passengers.contains(p), onTap: () => c.togglePassenger(t, p)),
        ]),
      ]);

  Future<void> _pickTime(TripTicket t, String title, TimeOfDay? initial, void Function(TimeOfDay) set) async {
    _unfocus();
    final x = await TimePickerSheet.show(title: title, initial: initial);
    if (x == null) return;
    set(x);
    t.error = null;
    c.tickets.refresh();
  }

  Future<void> _pickExtraDate(TripTicket x, int n, String title) async {
    final d = c.destinations[n];
    final day = await _date(title, x.date ?? d.depart, first: d.depart, last: c.windowEnd(n));
    if (day == null) return;
    x
      ..date = day
      ..error = null;
    c.tickets.refresh();
  }

  /// Sewa mobil: waktu ambil, waktu kembali ke agen, tempat ambil, dan tempat kembali bila bukan tempat ambil.
  /// [onPickupDate] null = tanggal ambil mengikuti tanggal berangkat tujuan ini.
  List<Widget> _rentalRows(TripTicket t, int n, {required DateTime? pickupDay, VoidCallback? onPickupDate, String? city}) {
    final d = c.destinations[n];
    return [
      _DateTime(
        dateLabel: onPickupDate == null ? 'Pickup date'.tr : 'Pickup date *'.tr,
        date: pickupDay,
        onDate: onPickupDate,
        timeLabel: 'Pickup time *'.tr,
        time: t.departTime,
        onTime: () => _pickTime(t, 'Pickup time'.tr, t.departTime, (v) => t.departTime = v),
      ),
      _DateTime(
        dateLabel: 'Dropoff date *'.tr,
        date: t.dropDate,
        onDate: () async {
          final day = await _date('Dropoff date'.tr, t.dropDate ?? pickupDay ?? d.depart, first: pickupDay ?? d.depart, last: c.windowEnd(n));
          if (day == null) return;
          t
            ..dropDate = day
            ..error = null;
          c.tickets.refresh();
        },
        timeLabel: 'Dropoff time *'.tr,
        time: t.dropTime,
        onTime: () => _pickTime(t, 'Dropoff time'.tr, t.dropTime, (v) => t.dropTime = v),
      ),
      EssTextField(label: 'Pickup location'.tr, required: true, controller: t.fromPlace, hint: city == null ? 'e.g. Airport arrival hall'.tr : 'Pick-up place in @city'.trWith({'city': city}), onChanged: (_) => _clearTicketError(t)),
      CheckboxListTile(
        value: t.returnAtPickup,
        onChanged: (v) {
          t
            ..returnAtPickup = v ?? true
            ..error = null;
          c.tickets.refresh();
        },
        title: Text('Return at the pickup location'.tr, style: AppText.bodyStrong),
        subtitle: Text('Untick to enter a different dropoff place'.tr, style: AppText.caption),
        activeColor: appInk,
        contentPadding: EdgeInsets.zero,
        controlAffinity: ListTileControlAffinity.leading,
      ),
      if (!t.returnAtPickup)
        EssTextField(label: 'Dropoff location (return)'.tr, required: true, controller: t.toPlace, hint: city == null ? 'e.g. Hotel, client office'.tr : 'Drop-off place in @city'.trWith({'city': city}), onChanged: (_) => _clearTicketError(t)),
    ];
  }

  /// Bus tambahan: kota asal dan tujuan, tanggal dan jam berangkat, dan pilihan pulang-pergi
  /// (Round trip menampilkan tanggal dan jam pulang).
  List<Widget> _busRows(TripTicket x, int n) {
    final d = c.destinations[n];
    return [
      Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Expanded(child: EssTextField(label: 'From'.tr, required: true, controller: x.fromPlace, hint: 'City'.tr, onChanged: (_) => _clearTicketError(x))),
        SizedBox(width: 12.sp),
        Expanded(child: EssTextField(label: 'To'.tr, required: true, controller: x.toPlace, hint: 'City'.tr, onChanged: (_) => _clearTicketError(x))),
      ]),
      EssSwitchRow(title: 'Round trip'.tr, value: x.roundTrip, onChanged: (v) => c.setRoundTrip(x, v)),
      _DateTime(
        dateLabel: 'Departure date *'.tr,
        date: x.date,
        onDate: () => _pickExtraDate(x, n, 'Departure date'.tr),
        timeLabel: 'Departure time *'.tr,
        time: x.departTime,
        onTime: () => _pickTime(x, 'Departure time'.tr, x.departTime, (v) => x.departTime = v),
      ),
      if (x.roundTrip)
        _DateTime(
          dateLabel: 'Return date *'.tr,
          date: x.backDate,
          onDate: () async {
            final day = await _date('Return date'.tr, x.backDate ?? x.date ?? d.depart, first: x.date ?? d.depart, last: c.windowEnd(n));
            if (day == null) return;
            x
              ..backDate = day
              ..error = null;
            c.tickets.refresh();
          },
          timeLabel: 'Return time *'.tr,
          time: x.backTime,
          onTime: () => _pickTime(x, 'Return time'.tr, x.backTime, (v) => x.backTime = v),
        ),
    ];
  }

  /// Transport tambahan di tujuan ini: sebelum berangkat (ke bandara) atau di kota tujuan. Tempatnya teks bebas.
  Widget _extra(int n, TripTicket t, int i) {
    final x = t.extras[i];
    final d = c.destinations[n];
    return _Group(
      key: c.fieldKey(x),
      title: 'Other transport @value'.trWith({'value': '${i + 1}'}),
      subtitle: c.tickets.length > 1 ? d.route : null,
      error: x.error,
      margin: 12.sp,
      trailing: IconButton(tooltip: 'Remove transport'.tr, onPressed: () => c.removeExtra(t, x), icon: Icon(Icons.delete_outline_rounded, size: 18.sp, color: appDanger)),
      children: [
        EssPickerRow(
            label: 'Transport'.tr,
            required: true,
            value: x.type.nama,
            onTap: () async {
              _unfocus();
              final type = await SearchPickerSheet.show<DinasTransportType>(
                title: 'Type of transport'.tr,
                items: c.extraTransportTypes,
                label: (x) => x.nama,
                isSelected: (y) => y.kode == x.type.kode,
                searchable: false,
              );
              if (type != null) c.setTicketType(x, type);
            }),
        ..._operatorRows(x),
        if (x.isRental)
          ..._rentalRows(x, n, pickupDay: x.date, onPickupDate: () => _pickExtraDate(x, n, 'Pickup date'.tr))
        else if (x.canRoundTrip)
          ..._busRows(x, n)
        else ...[
          if (x.usesLocations) ...[
            ..._locationRows(x, d, from: true),
            ..._locationRows(x, d, from: false),
          ] else ...[
            EssTextField(label: 'From'.tr, required: true, controller: x.fromPlace, hint: 'Departure city'.tr, onChanged: (_) => _clearTicketError(x)),
            EssTextField(label: 'To'.tr, required: true, controller: x.toPlace, hint: 'Destination city'.tr, onChanged: (_) => _clearTicketError(x)),
          ],
          _DateTime(
            dateLabel: 'Date *'.tr,
            date: x.date,
            onDate: () => _pickExtraDate(x, n, 'Date'.tr),
            timeLabel: 'Time *'.tr,
            time: x.departTime,
            onTime: () => _pickTime(x, 'Time'.tr, x.departTime, (v) => x.departTime = v),
          ),
        ],
        if (c.isGuest && c.guests.length > 1) _passengerChips(x),
        EssTextField(label: 'Notes'.tr, optional: true, controller: x.note, hint: 'Pick-up details...'.tr),
      ],
    );
  }

  /// One framed box per ticket, like the old form. A round trip adds a "Return transport" box for the way back.
  /// After them: the other transport of this destination, and the button to add one.
  List<Widget> _ticket(int n) {
    final t = c.tickets[n];
    final d = c.destinations[n];
    final round = c.hasReturn(t);
    final multi = c.tickets.length > 1;
    // a message about the return time belongs on the Return box; it framed the Departure box (QA 11-12-2026)
    final backError = round && (t.error == 'Pick the return time'.tr || t.error == 'The return time must be after the departure time'.tr);
    final departure = _Group(
      key: c.fieldKey(t),
      title: round ? 'Departure transport'.tr : (multi ? '${t.type.ticketWord} ${n + 1}' : t.type.ticketWord),
      subtitle: d.route,
      error: backError ? null : t.error,
      margin: 12.sp,
      children: [
        if (multi)
          EssPickerRow(
              label: 'Transport'.tr,
              required: true,
              value: t.type.nama,
              onTap: () async {
                _unfocus();
                final x = await SearchPickerSheet.show<DinasTransportType>(
                  title: 'Type of transport'.tr,
                  items: c.types.transportTypes,
                  label: (x) => x.nama,
                  isSelected: (x) => x.kode == t.type.kode,
                  searchable: false,
                );
                if (x != null) c.setTicketType(t, x);
              }),
        ..._operatorRows(t),
        if (t.isRental)
          ..._rentalRows(t, n, pickupDay: d.depart, city: d.to?.nama)
        else ...[
          if (t.type.hasLocations) ...[
            ..._locationRows(t, d, from: true),
            ..._locationRows(t, d, from: false),
          ] else ...[
            // Bus, Train, Ship (antarkota tanpa daftar lokasi): kota asal dan tujuan, berdampingan.
            if (t.type.isIntercity)
              Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Expanded(child: EssTextField(label: 'From'.tr, required: true, controller: t.fromPlace, hint: d.from?.nama ?? 'Departure city'.tr, onChanged: (_) => _clearTicketError(t))),
                SizedBox(width: 12.sp),
                Expanded(child: EssTextField(label: 'To'.tr, required: true, controller: t.toPlace, hint: d.to?.nama ?? 'Destination city'.tr, onChanged: (_) => _clearTicketError(t))),
              ])
            else ...[
              EssTextField(label: 'From'.tr, required: true, controller: t.fromPlace, hint: 'Pick-up place in @value'.trWith({'value': d.from?.nama ?? 'the city'.tr}), onChanged: (_) => _clearTicketError(t)),
              EssTextField(label: 'To'.tr, required: true, controller: t.toPlace, hint: 'Drop-off place in @value'.trWith({'value': d.to?.nama ?? 'the city'.tr}), onChanged: (_) => _clearTicketError(t)),
            ],
          ],
          _DateTime(
            dateLabel: 'Departure date'.tr,
            date: c.ticketDate(t),
            onDate: () => _pickTicketDate(t, n, back: false),
            timeLabel: 'Departure time *'.tr,
            time: t.departTime,
            onTime: () => _pickTime(t, 'Departure time'.tr, t.departTime, (v) => t.departTime = v),
          ),
        ],
        if (c.isGuest && c.guests.length > 1) _passengerChips(t),
        EssTextField(label: 'Notes'.tr, optional: true, controller: t.note, hint: t.type.isIntercity ? 'Seat, baggage...'.tr : 'Anything Office Management should know'.tr),
      ],
    );
    return [
      departure,
      if (round) _Group(
        title: 'Return transport'.tr,
        subtitle: '${d.to?.nama ?? '-'} → ${d.from?.nama ?? '-'}',
        error: backError ? t.error : null,
        margin: 12.sp,
        children: [
          if (t.toText.trim().isNotEmpty && t.fromText.trim().isNotEmpty) EssKeyValue(label: 'Route'.tr, value: '${t.toText} → ${t.fromText}'),
          _DateTime(
            dateLabel: 'Return date'.tr,
            date: c.ticketBackDate(t),
            onDate: () => _pickTicketDate(t, n, back: true),
            timeLabel: 'Return time *'.tr,
            time: t.backTime,
            onTime: () => _pickTime(t, 'Return time'.tr, t.backTime, (v) => t.backTime = v),
          ),
        ],
      ),
      for (var i = 0; i < t.extras.length; i++) _extra(n, t, i),
      _AddButton(label: 'Add other transport'.tr, onPressed: () => c.addExtra(t)),
    ];
  }

  void _clearTicketError(TripTicket t) {
    if (t.error == null) return;
    t.error = null;
    c.tickets.refresh();
  }

  Widget _guestRow(TripGuest g) => _PersonRow(
        initials: g.initials,
        name: g.name,
        caption: [if (g.maskedKtp.isNotEmpty) 'KTP ${g.maskedKtp}', g.phone].nonEmpty.join(' · '),
        onEdit: () => _guestSheet(g),
      );

  Future<void> _guestSheet(TripGuest? g) async {
    _unfocus();
    final result = await EssBottomSheet.show<_GuestResult>(
      title: g == null ? 'Add guest'.tr : 'Guest'.tr,
      showClose: false,
      scrollable: true,
      child: _GuestForm(
        guest: g,
        nameTaken: (n) => c.nameTaken(n, except: g),
      ),
    );
    if (result == null) return;
    if (result.remove && g != null) {
      c.removeGuest(g);
    } else if (result.guest != null) {
      c.saveGuest(result.guest!, replacing: g);
    }
  }

  // ---------- Hotel ----------
  Widget _hotel() {
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      for (var n = 0; n < c.stays.length; n++) _stay(n),
      _AddButton(label: 'Add hotel'.tr, onPressed: c.addStay),
    ]);
  }

  Widget _stay(int n) {
    final s = c.stays[n];
    final city = c.cityOf(s);
    final nights = s.nights;
    // Multi trip: pilih dulu trip mana; hotelnya hanya di kota tujuan trip itu.
    final tripPicker = EssPickerRow(
      label: 'Trip'.tr,
      required: true,
      value: s.leg?.route,
      onTap: () async {
        _unfocus();
        final x = await SearchPickerSheet.show<TripDestination>(title: 'Which trip?'.tr, items: c.hotelLegs, label: (x) => x.route, isSelected: (x) => x == s.leg, searchable: false);
        if (x != null) c.pickStayLeg(s, x);
      },
    );
    return _Group(
        key: c.fieldKey(s),
        title: c.stays.length > 1 ? 'Hotel @value'.trWith({'value': '${n + 1}'}) : 'Hotel'.tr,
        subtitle: city == null && (nights ?? 0) <= 0 ? null : [if (city != null) city.nama, if (nights != null && nights > 0) Format.nights(nights)].join(' · '),
        trailing: c.stays.length > 1 ? IconButton(tooltip: 'Remove hotel'.tr, onPressed: () => c.removeStay(n), icon: Icon(Icons.delete_outline_rounded, size: 18.sp, color: appDanger)) : null,
        error: s.error,
        margin: 12.sp,
        children: c.isMulti && s.leg == null ? [tripPicker] : [
          if (c.isMulti) tripPicker,
          SizedBox(height: 8.sp),
          EssSegmented(
              labels: ['Partner hotel'.tr, 'Other hotel'],
              selected: s.partner ? 0 : 1,
              onChanged: (i) {
                s.partner = i == 0;
                s.error = null;
                c.stays.refresh();
              }),
          if (s.partner)
            EssPickerRow(
                label: 'Preferred hotel'.tr,
                required: true,
                value: s.hotel?.nama,
                onTap: () async {
                  if (city == null) {
                    CustomToast.error('Pick the destination city first'.tr);
                    return;
                  }
                  _unfocus();
                  final items = await c.hotelsIn(city.kode);
                  if (items.isEmpty) {
                    CustomToast.error('No partner hotel in @nama for this employee. Choose Other hotel.'.trWith({'nama': city.nama}));
                    return;
                  }
                  final x = await _pick('Select hotel'.tr, items, s.hotel?.kode, subtitle: 'Partner hotels in @nama'.trWith({'nama': city.nama}), icon: Icons.hotel_outlined);
                  if (x != null) {
                    s.hotel = x;
                    s.hotelCity = city.kode;
                    s.error = null;
                    c.stays.refresh();
                  }
                })
          else
            EssTextField(
              label: 'Hotel name'.tr,
              required: true,
              controller: s.otherName,
              hint: 'Type the hotel name'.tr,
              onChanged: (_) {
                if (s.error == null) return;
                s.error = null;
                c.stays.refresh();
              },
            ),
          TravelDatePair(
            startLabel: 'Check-in *'.tr,
            endLabel: 'Check-out *'.tr,
            start: s.checkIn,
            end: s.checkOut,
            onStart: () async {
              final d = await _date('Check-in'.tr, s.checkIn ?? c.stayStart(s), first: c.stayStart(s), last: c.stayEnd(s));
              if (d != null) {
                s.checkIn = d;
                s.autoDates = false;
                s.error = null;
                if (s.checkOut != null && !s.checkOut!.isAfter(d)) s.checkOut = null;
                c.stays.refresh();
              }
            },
            onEnd: () async {
              final d = await _date('Check-out'.tr, s.checkOut ?? c.stayEnd(s), first: s.checkIn ?? c.stayStart(s), last: c.stayEnd(s));
              if (d != null) {
                s.checkOut = d;
                s.autoDates = false;
                s.error = null;
                c.stays.refresh();
              }
            },
          ),
          TripRoomStepper(
              value: s.rooms,
              onChanged: (v) {
                s.rooms = v;
                c.stays.refresh();
              }),
          EssPickerRow(
              label: 'Breakfast'.tr,
              value: s.breakfast == null ? null : (s.breakfast! ? 'Include breakfast'.tr : 'No breakfast'.tr),
              placeholder: 'No preference'.tr,
              onTap: () async {
                _unfocus();
                final x = await SearchPickerSheet.show<DinasOption>(
                  title: 'Breakfast'.tr,
                  items: [_noPreference, DinasOption(kode: '1', nama: 'Include breakfast'.tr), DinasOption(kode: '0', nama: 'No breakfast'.tr)],
                  label: (x) => x.nama,
                  isSelected: (x) => x.kode == (s.breakfast == null ? '' : (s.breakfast! ? '1' : '0')),
                  searchable: false,
                );
                if (x == null) return;
                s.breakfast = x.kode.isEmpty ? null : x.kode == '1';
                c.stays.refresh();
              }),
          EssSwitchRow(
              title: 'Smoking room'.tr,
              value: s.smoking,
              onChanged: (v) {
                s.smoking = v;
                c.stays.refresh();
              }),
          if (c.isGuest && c.guests.length > 1) ...[
            EssFormSection('Guests in this hotel'.tr, required: true),
            Wrap(spacing: 6.sp, runSpacing: 6.sp, children: [
              for (final p in c.passengerNames) EssChip(label: p, selected: s.guests.contains(p), onTap: () => c.toggleStayGuest(s, p)),
            ]),
          ],
          EssTextField(label: 'Accommodation requests'.tr, optional: true, controller: s.note, hint: 'Late check-in, high floor...'.tr),
        ]);
  }

  // ---------- Summary ----------
  Widget _summary() => TripSummary(
        tripFor: c.tripFor,
        traveller: c.traveller,
        requester: c.self,
        approver: c.approver,
        approvalNote: c.approvalText,
        passports: c.passports,
        company: c.company,
        purpose: c.purpose.text,
        start: c.start,
        end: c.effectiveEnd,
        scope: c.scope.value,
        area: c.cityArea,
        provinceName: c.isRegional ? c.province.value?.nama : null,
        description: c.description.text,
        transportType: c.transportType.value?.nama ?? '',
        requestType: c.requestType.value,
        routeType: c.routeType.value,
        estimatedReturn: c.estimatedReturn.value,
        destinations: c.destinations,
        guests: c.guests,
        tickets: c.requestType.value.hasTransport ? c.tickets : const [],
        stays: c.requestType.value.hasHotel ? c.stays : const [],
        onEdit: c.goTo,
      );
}

/// Ringkasan pengajuan di langkah Summary (sebelum dikirim).
class TripSummary extends StatelessWidget {
  const TripSummary({
    super.key,
    required this.tripFor,
    required this.traveller,
    required this.requester,
    required this.approver,
    required this.approvalNote,
    required this.passports,
    required this.company,
    required this.purpose,
    required this.start,
    required this.end,
    required this.scope,
    this.area,
    this.provinceName,
    required this.description,
    required this.transportType,
    required this.requestType,
    required this.routeType,
    required this.estimatedReturn,
    required this.destinations,
    required this.guests,
    required this.tickets,
    required this.stays,
    this.onEdit,
  });

  final TripFor tripFor;
  final TripPerson traveller;
  final TripPerson requester;
  final String approver;
  final String approvalNote;
  final List<(String, TripPassport)> passports;
  final String company;
  final String purpose;
  final DateTime? start;
  final DateTime? end;
  final TripScope scope;

  /// Domestic National / Regional; [provinceName] hanya untuk Regional.
  final TripDomesticArea? area;
  final String? provinceName;
  final String description;
  final String transportType;
  final TripRequestType requestType;
  final TripRouteType routeType;
  final DateTime? estimatedReturn;
  final List<TripDestination> destinations;
  final List<TripGuest> guests;
  final List<TripTicket> tickets;
  final List<TripStay> stays;
  final void Function(String step)? onEdit;

  String _time(TimeOfDay? t) => t == null ? '-' : formatTime24(t);

  @override
  Widget build(BuildContext context) {
    final round = routeType == TripRouteType.round;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      EssInfoNote(approvalNote, icon: Icons.how_to_reg_outlined),
      _SummaryCard(title: 'Trip information'.tr, onEdit: onEdit == null ? null : () => onEdit!('Main'), rows: [
        ('For'.tr, tripFor.label),
        if (tripFor == TripFor.guest) ('Guests'.tr, guests.map((g) => g.name).join(', ')) else ('Traveller'.tr, '@name · NIK @nik'.trWith({'name': traveller.name, 'nik': traveller.nik})),
        if (tripFor != TripFor.myself) ('Requested by'.tr, '@name (you)'.trWith({'name': requester.name})),
        ('Approver'.tr, approver),
        if (company.isNotEmpty) ('Company'.tr, company),
        ('Purpose'.tr, purpose),
        ('Trip date'.tr, '${_day(start)} – ${_day(end)}'),
        ('Trip type'.tr, scope == TripScope.domestic ? ['Domestic'.tr, if (area != null) area!.label, if ((provinceName ?? '').isNotEmpty) provinceName!].join(' · ') : 'International'.tr),
        ('Request'.tr, requestType.label),
        ('Route type'.tr, routeType.label),
        if (estimatedReturn != null) ('Est. return'.tr, _day(estimatedReturn)),
        for (final d in destinations) ('Route'.tr, round ? '${d.from?.nama} ⇄ ${d.to?.nama}' : d.route),
        if (description.trim().isNotEmpty) ('Description'.tr, description),
      ]),
      if (tickets.isNotEmpty)
        _SummaryCard(title: 'Transport'.tr, onEdit: onEdit == null ? null : () => onEdit!('Transport'), rows: [
          ('Passengers'.tr, tripFor == TripFor.guest ? guests.map((g) => g.name).join(', ') : traveller.name),
          for (final (name, p) in passports) ('Passport'.tr, '@name · @value · exp @value2'.trWith({'name': name, 'value': p.number.text.trim(), 'value2': p.expiry == null ? '-' : DateFormat('d MMM y').format(p.expiry!)})),
        ], sections: [
          for (var n = 0; n < tickets.length && n < destinations.length; n++) ...[
            (destinations.length > 1 ? '${tickets[n].type.ticketWord} ${n + 1}' : tickets[n].type.ticketWord, _ticketRows(tickets[n], tickets[n].type.nama, destinations[n], round: round)),
            for (final (i, x) in tickets[n].extras.indexed) ('Other transport @value'.trWith({'value': '${i + 1}'}), _ticketRows(x, x.type.nama, destinations[n])),
          ],
        ]),
      if (stays.isNotEmpty)
        _SummaryCard(title: 'Accommodation'.tr, onEdit: onEdit == null ? null : () => onEdit!('Hotel'), rows: const [], sections: [
          for (final (i, s) in stays.indexed)
            (
              stays.length > 1 ? 'Hotel @value'.trWith({'value': '${i + 1}'}) : null,
              [
                if (s.leg != null) ('Trip'.tr, s.leg!.route),
                ('Hotel'.tr, s.hotelName),
                (
                  'Dates'.tr,
                  '${s.checkIn == null ? '-' : _short.format(s.checkIn!)} – ${s.checkOut == null ? '-' : _short.format(s.checkOut!)}${s.nights == null ? '' : ' · ${Format.nights(s.nights!)}'}'
                ),
                ('Rooms'.tr, '${s.rooms}'),
                ('Room'.tr, s.smoking ? 'Smoking'.tr : 'Non-smoking'.tr),
                if (s.breakfast != null) ('Wish'.tr, s.breakfast! ? 'with breakfast'.tr : 'no breakfast'.tr),
                ('Guests'.tr, s.guests.join(', ')),
                if (s.note.text.trim().isNotEmpty) ('Requests'.tr, s.note.text.trim()),
              ],
            ),
        ]),
    ]);
  }

  /// Baris satu tiket di kartu Transport. [round] hanya untuk tiket utama.
  List<(String, String)> _ticketRows(TripTicket t, String type, TripDestination d, {bool round = false}) {
    final day = t.date ?? d.depart;
    // "Any" airport/station leaves the place empty: show the trip city like the form does; the route read "→" alone (QA 11-12-2026)
    final from = t.fromText.isNotEmpty ? t.fromText : (d.from?.nama ?? '');
    final to = t.toText.isNotEmpty ? t.toText : (d.to?.nama ?? '');
    return [
      ('Transport'.tr, t.operatorText.isEmpty ? type : '$type · ${t.operatorText}'),
      if (t.isRental) ...[
        ('Pickup'.tr, '$from · ${day == null ? '' : _short.format(day)} ${_time(t.departTime)}'),
        ('Dropoff'.tr, '$to · ${t.dropDate == null ? '' : _short.format(t.dropDate!)} ${_time(t.dropTime)}'),
      ] else ...[
        ('Route'.tr, '$from → $to'),
        ('Depart'.tr, '${day == null ? '' : _short.format(day)} ${_time(t.departTime)}'.trim()),
      ],
      if (t.isRoundExtra) ('Return'.tr, '$to → $from · ${t.backDate == null ? '' : _short.format(t.backDate!)} ${_time(t.backTime)}'),
      if (round && t.type.isIntercity) ('Return'.tr, '$to → $from · ${(t.backDate ?? d.back) == null ? '' : _short.format((t.backDate ?? d.back)!)} ${_time(t.backTime)}'),
      if (guests.length > 1) ('On ticket'.tr, t.passengers.join(', ')),
      if (t.note.text.trim().isNotEmpty) ('Notes'.tr, t.note.text.trim()),
    ];
  }
}

/// Detail business trip dari server: ringkasan, penumpang, rute dengan transport dan hotel (tiket, harga, file),
/// riwayat persetujuan. Tombol mengikuti `can_cancel` dari server; trip ditutup OM di HRIS (Close Trip), tidak dari mobile.
class ScreenTripDinasDetail extends StatelessWidget {
  const ScreenTripDinasDetail({super.key, required this.id, this.tag});

  final String id;

  /// Tag controller. Default id trip; push memberi tag sendiri supaya tidak memakai controller halaman yang sudah terbuka.
  final String? tag;

  String _date(String? v) {
    final d = DateTime.tryParse(v ?? '');
    return d == null ? (v ?? '-') : _long.format(d);
  }

  /// Same wording as the form. Read from the flags, because the no-booking type's name also says ticket and hotel.
  String _requestLabel(DinasDetail t) => switch ((t.allowTicket, t.allowHotel)) {
        (true, true) => TripRequestType.both.label,
        (true, false) => TripRequestType.transport.label,
        (false, true) => TripRequestType.hotel.label,
        (false, false) => TripRequestType.none.label,
      };

  String _dateTime(String? v) {
    final d = DateTime.tryParse(v ?? '');
    return d == null ? (v ?? '-') : DateFormat('EEE d MMM, HH:mm').format(d);
  }

  /// "Mon 16 – Fri 20 Nov 2026": header detail selalu dengan tahun (canvas TripTabHeaders).
  String _rangeWithYear(DinasDetail t) {
    final r = Format.dateRange(t.startDate, t.endDate);
    final y = DateTime.tryParse(t.endDate)?.year ?? DateTime.tryParse(t.startDate)?.year;
    return y == null || r.endsWith('$y') ? r : '$r $y';
  }

  /// Judul header: rute. ⇄ pergi-pulang di rute yang sama, → satu arah; multi trip satu baris per tujuan (canvas TripTabHeaders).
  List<String> _routeLines(DinasDetail t) {
    final l = t.activeLegs;
    if (l.isEmpty) return [t.purpose];
    if (t.isRoundTrip && l.length == 1) return ['${l.first.from} ⇄ ${l.first.to}'];
    // Single trip yang sudah ditambah transport pulang terbaca seperti round trip.
    if (t.endDateEstimable && l.length == 2 && l[0].fromCode != null && l[1].toCode == l[0].fromCode && l[1].fromCode == l[0].toCode) {
      return ['${l[0].from} ⇄ ${l[0].to}'];
    }
    return [for (final x in l) '${x.from} → ${x.to}'];
  }

  /// Yang menyetujui pembatalan: `cancellation.nama_approver` (atasan pemohon), untuk semua jenis trip.
  /// Tanpa nama dari server: trip untuk orang lain (Employee) disebut "your leader", karena approver trip bukan orangnya.
  String _approverName(DinasDetail t) {
    if ((t.cancellationApproverName ?? '').isNotEmpty) return t.cancellationApproverName!;
    final forSomeoneElse = t.employeeTravels && t.requesterName != null && t.requesterName != t.employeeName;
    return forSomeoneElse ? 'your leader'.tr : (t.approverName ?? 'your leader'.tr);
  }

  /// Menunggu atasan (bukan OM) menyetujui trip ini.
  bool _waitingLeader(DinasDetail t) {
    final s = t.status.toLowerCase();
    return s.startsWith('pending') && !s.contains('om');
  }

  String _withReason(String text, String? reason) => (reason ?? '').trim().isEmpty ? text : '$text\n${'Reason: @reason'.trWith({'reason': reason!.trim()})}';

  @override
  Widget build(BuildContext context) {
    final c = Get.put(ControllerTripDinasDetail(id), tag: tag ?? id);
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) Get.back(result: c.changed);
      },
      child: Obx(() {
        final t = c.trip.value;
        if (c.loading.value) return EssScaffold(header: EssHeader(title: 'Business Trip'.tr), children: const [LoadingView(count: 4, itemHeight: 80)]);
        if (t == null) return EssScaffold(header: EssHeader(title: 'Business Trip'.tr), children: [ErrorView(onRetry: c.load)]);
        final s = t.appStatus;
        final tab = c.tab.value;
        // Tombol bawah milik tab Trip (canvas TripTabNotes "Bottom buttons").
        final actions = tab == 0 ? _bottomActions(c, t) : const <Widget>[];
        return EssScaffold(
          // Tarik ke bawah memuat ulang trip (booking/issue dari OM HRIS).
          onRefresh: c.load,
          header: EssHeader(
            bright: true,
            eyebrow: 'Business Trip · @id'.trWith({'id': t.id}),
            actions: [
              // Satu baris: badge panjang (mis. "Transport Reschedule Rejected") mengecil sedikit, tidak overflow / menimpa judul.
              Flexible(
                flex: 8,
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: Alignment.centerRight,
                  child: Row(mainAxisSize: MainAxisSize.min, children: [
                    for (final (i, b) in (t.badges.isNotEmpty ? t.badges : [s == AppStatus.unknown ? t.status : s.label]).indexed) ...[
                      if (i > 0) SizedBox(width: 6.sp),
                      TripHeaderPill(b),
                    ],
                  ]),
                ),
              ),
            ],
            titleWidget: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              for (final line in _routeLines(t)) Text(line, style: AppText.display.copyWith(fontSize: 26.sp, letterSpacing: -0.5, height: 1.15)),
            ]),
            subtitle: '${_rangeWithYear(t)}${t.endDateEstimated ? ' (${'estimated'.tr})' : ''}',
          ),
          bottomBar: actions.isEmpty ? null : EssBottomBar(children: actions),
          children: [
            EssSegmented(labels: const ['Trip', 'Itinerary', 'Transport', 'Hotel'], selected: tab, onChanged: (i) => c.tab.value = i),
            SizedBox(height: 6.sp),
            ...switch (tab) {
              1 => _itineraryTab(c, t),
              2 => _itemsTab(c, t, hotel: false),
              3 => _itemsTab(c, t, hotel: true),
              _ => _tripTab(c, t),
            },
          ],
        );
      }),
    );
  }

  /// Confirm all, Add return transport, Finish trip, Cancel trip: mengikuti izin dari server.
  List<Widget> _bottomActions(ControllerTripDinasDetail c, DinasDetail t) => [
        if (t.bookingsToCheck.length > 1) EssButton(label: 'Confirm all'.tr, size: EssButtonSize.medium, onPressed: c.confirmAll),
        if (t.canAddReturn)
          EssButton(
            label: 'Add return transport'.tr,
            size: EssButtonSize.medium,
            onPressed: () async {
              if (await openTripReturn(t)) {
                c.changed = true;
                await c.load();
              }
            },
          ),
        if (t.canCancel)
          TripOutlineButton(label: 'Cancel trip'.tr, danger: true, large: true, onTap: c.cancel)
        // Masih terbuka tetapi server menolak, misalnya ada booking aktif: tombol tetap ada supaya alasannya terbaca.
        else if (t.canEdit && (t.cancelDenialReason ?? '').isNotEmpty)
          TripOutlineButton(label: 'Cancel trip'.tr, danger: true, large: true, onTap: () => CustomToast.error(t.cancelDenialReason!)),
      ];

  /// Catatan status di atas Trip info (canvas TripTabNotes). Bisa lebih dari satu.
  List<Widget> _tripNotes(DinasDetail t) {
    const wait = Icons.hourglass_empty_rounded;
    return [
      if (!t.cancellationPending && t.status.toLowerCase().startsWith('pending'))
        EssInfoNote(_waitingLeader(t) ? 'Waiting for @value to approve.'.trWith({'value': t.approverName ?? 'your leader'.tr}) : 'Your leader approved. Office Management books next.'.tr, icon: wait),
      if (t.cancellationPending)
        EssInfoNote(
            t.cancellationWithOm
                ? 'Waiting OM for cancellation. Your booking or ticket stays valid until then.'.tr
                // Belum ada yang dibooking: tidak perlu menyebut booking / tiket.
                : (t.hasBooking ? 'Waiting for @value to approve the cancellation. Your booking or ticket stays valid until then.' : 'Waiting for @value to approve the cancellation.').trWith({'value': _approverName(t)}),
            icon: wait),
      if (!t.cancellationPending && t.cancellationNotAvailable) EssInfoNote(_withReason('Your cancellation was rejected, your trip stays open.'.tr, t.cancellationNotAvailableReason), icon: Icons.block_rounded),
      if (!t.cancellationPending && t.cancellationRejectedReason != null)
        EssInfoNote(_withReason(t.isRequester ? 'Your cancellation was rejected, your trip stays open.'.tr : 'The cancellation was rejected, the trip stays open.'.tr, t.cancellationRejectedReason), icon: Icons.block_rounded),
      if (t.rescheduleRejected)
        EssInfoNote(
            (t.badges.contains(tripBadgeRescheduleRejectedTransport)
                    ? 'The transport reschedule was rejected. The current ticket stays valid, and that item cannot be rescheduled again.'
                    : t.badges.contains(tripBadgeRescheduleRejectedHotel)
                        ? 'The hotel reschedule was rejected. The current booking stays valid, and that item cannot be rescheduled again.'
                        : 'A reschedule was rejected. The current ticket stays valid, and that item cannot be rescheduled again.')
                .tr,
            icon: Icons.block_rounded),
      if ((t.rejectedReason ?? '').isNotEmpty) EssInfoNote('Rejected: @rejectedReason. Create a new request if you still need to travel.'.trWith({'rejectedReason': '${t.rejectedReason}'}), icon: Icons.block_rounded),
      if (t.appStatus == AppStatus.canceled || (t.canceledReason ?? '').isNotEmpty) EssInfoNote(_withReason('Trip was canceled.'.tr, t.canceledReason), icon: Icons.cancel_outlined),
      if (t.isFinished) EssInfoNote(_closedText(t), icon: Icons.flag_outlined),
      if ((t.lateReturnDays ?? 0) > 0)
        EssInfoNote('You came back @lateReturnDays @value after the planned end date. Those days count as absent, not business trip.'.trWith({'lateReturnDays': '${t.lateReturnDays}', 'value': t.lateReturnDays == 1 ? 'day'.tr : 'days'.tr}),
            icon: Icons.event_busy_outlined),
    ];
  }

  /// Tab Trip: catatan status, booking yang perlu dicek, Trip info, pelaku perjalanan, riwayat approval.
  List<Widget> _tripTab(ControllerTripDinasDetail c, DinasDetail t) {
    final checks = t.bookingsToCheck;
    final notes = _tripNotes(t);
    final ownTrip = t.requesterName == null || t.requesterName == t.employeeName;
    return [
      ...notes,
      if (notes.isNotEmpty) SizedBox(height: 12.sp),
      if (checks.isNotEmpty) ...[
        _CapsCard(title: "What's next".tr, children: [
          Text('Check your booking'.tr, style: AppText.bodyStrong),
          SizedBox(height: 2.sp),
          Text('Confirm or reject each one. Your trip stays open.'.tr, style: AppText.caption),
        ]),
        _CapsCard(title: 'Bookings to check'.tr, children: [
          for (final b in checks)
            TripBookingBox(
              title: 'Booking awaiting your approval'.tr,
              rejectLabel: 'Reject'.tr,
              confirmLabel: 'Confirm'.tr,
              text: _checkText(c, t, b),
              viewLabel: b.bookingFilePaths.length > 1 ? 'View @value files'.trWith({'value': '${b.bookingFilePaths.length}'}) : 'Open booking file'.tr,
              onView: b.bookingFilePaths.isEmpty
                  ? null
                  : b.bookingFilePaths.length == 1
                      ? () => c.openFile(b.bookingFilePaths.first)
                      : () => _filesSheet(c, 'Booking'.tr, b.bookingFilePaths, (i) => 'Booking @value'.trWith({'value': '${i + 1}'})),
              onReject: () => c.rejectBooking(b),
              onConfirm: () => c.confirmBooking(b),
            ),
        ]),
      ],
      _SummaryCard(title: 'Trip info'.tr, action: !t.canEdit ? null : _LinkButton(label: 'Edit'.tr, onPressed: () => _after(c, openTripDinasEdit(t))), rows: [
        // Jenis trip menurut peminta (requester = traveller → Myself), bukan menurut siapa yang membuka (approver).
        ('For'.tr, !t.employeeTravels ? 'Guest'.tr : (ownTrip ? 'Myself'.tr : 'Employee'.tr)),
        if (!t.employeeTravels)
          ('Requested by'.tr, t.employeeName ?? '-')
        else if (ownTrip)
          ('Requester'.tr, t.employeeName ?? '-')
        else ...[
          ('Employee'.tr, t.employeeName ?? '-'),
          ('Requested by'.tr, t.requesterName!),
        ],
        ('Approver'.tr, t.approverName ?? (t.autoApproved ? 'No approval needed'.tr : '-')),
        if ((t.company ?? '').isNotEmpty) ('Company'.tr, t.company!),
        ('Purpose'.tr, t.purpose),
        ('Return date'.tr, '${_shortDate(t.endDate)}${t.endDateEstimated ? ' (${'estimated'.tr})' : ''}'),
        if ((t.actualReturnDate ?? '').isNotEmpty) ('Back on'.tr, _shortDate(t.actualReturnDate)),
        ('Trip type'.tr, t.tripType.tr),
        ('Route'.tr, t.routeType.tr),
        ('Request'.tr, _requestLabel(t)),
        if ((t.description ?? '').isNotEmpty) ('Description'.tr, t.description!),
      ]),
      _CapsCard(title: t.employeeTravels ? 'Travellers'.tr : 'Guests'.tr, trailing: t.canEdit && !t.employeeTravels ? _LinkButton(label: 'Add guest'.tr, onPressed: () => _guestSheet(c, t, null)) : null, children: [
        for (final p in t.passengers.where((p) => !p.removed))
          _PersonRow(
            plain: true,
            onEdit: t.canEdit && !p.isEmployee ? () => _guestSheet(c, t, p) : null,
            onPassport: t.canEdit && t.isInternational ? () => _passportSheet(c, p) : null,
            initials: p.name.trim().split(RegExp(r'\s+')).take(2).map((w) => w.isEmpty ? '' : w[0].toUpperCase()).join(),
            name: p.name,
            caption: [
              if (p.isEmployee && (p.passport ?? '').isEmpty) 'Employee'.tr,
              if (p.isEmployee) 'NIK ${p.nik}' else if ((p.ktp ?? '').isNotEmpty) 'KTP ${p.ktp}',
              p.phone,
              if ((p.passport ?? '').isNotEmpty) 'Passport @passport'.trWith({'passport': '${p.passport}'}),
            ].nonEmpty.join(' · '),
          ),
      ]),
      if (t.approvals.isNotEmpty)
        _SummaryCard(title: 'Approval history'.tr, rows: [
          for (final a in t.approvals)
            (
              a.auto ? 'Automatic'.tr : (a.step == 'superior' ? 'Leader'.tr : 'O.M'),
              // Otomatis: yang tercatat adalah pembuat trip, jadi namanya tidak ditampilkan sebagai yang menyetujui.
              '${a.action == 'approved' ? 'Approved'.tr : 'Rejected'.tr}${a.auto ? '' : ' · ${a.by}'} · ${_dateTime(a.at)}${(a.reason ?? '').isEmpty ? '' : '\n${a.reason}'}',
            ),
        ]),
    ];
  }

  /// Catatan trip yang sudah ditutup (Finish trip), dengan tanggal dan siapa yang menutup bila server mengirimnya.
  String _closedText(DinasDetail t) {
    final at = DateTime.tryParse(t.finishedAt ?? '');
    if (at == null) return 'This business trip is closed.'.tr;
    final date = DateFormat('d MMM y').format(at);
    final by = t.finishedByName ?? '';
    return by.isEmpty
        ? 'This business trip was closed on @date.'.trWith({'date': date})
        : 'This business trip was closed on @date by @name.'.trWith({'date': date, 'name': by});
  }

  String _shortDate(String? v) {
    final d = DateTime.tryParse(v ?? '');
    return d == null ? (v ?? '-') : _short.format(d);
  }

  /// Tab Itinerary: per tujuan, urut hari, semua transport dan hotel (canvas TripTabItinerary, TripTabItineraryCases).
  List<Widget> _itineraryTab(ControllerTripDinasDetail c, DinasDetail t) {
    final legs = t.activeLegs;
    final start = DateTime.tryParse(t.startDate);
    DateTime? lastDay;
    final out = <Widget>[];
    // "Day 1 · Mon, 16 Nov", sekali per hari.
    void dayLabel(DateTime? at) {
      if (at == null) return;
      final day = dateOnly(at);
      if (day == lastDay) return;
      lastDay = day;
      final n = start == null ? null : day.difference(dateOnly(start)).inDays + 1;
      out.add(Padding(
        padding: EdgeInsets.only(top: 12.sp, bottom: 8.sp),
        child: Text([if (n != null && n > 0) 'Day @value'.trWith({'value': '$n'}), DateFormat('EEE, d MMM').format(day)].join(' · '), style: AppText.caption),
      ));
    }

    // Tiket pulang round trip: satu baris di server, kartu sendiri di hari pulangnya (canvas TripTabItinerary, Excel 2026-11-10).
    final returns = [
      for (final leg in legs)
        for (final x in leg.transports)
          if (_splitReturn(x)) (leg, x),
    ]..sort((a, b) => a.$2.returnAt!.compareTo(b.$2.returnAt!));
    for (final leg in legs) {
      dayLabel(DateTime.tryParse(leg.departureDate));
      final removable = t.canEdit && legs.length > 1 && leg.transports.every((x) => x.canceled || x.status == 'Pending') && leg.hotels.every((x) => x.canceled || x.status == 'Pending');
      final legActions = t.canEdit && (t.canEditDestination(leg) || t.canInsertBefore(leg) || removable);
      if (legs.length > 1 || legActions) {
        out.add(Padding(
          padding: EdgeInsets.only(bottom: 8.sp),
          child: Row(children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('Destination @seq · @from → @to'.trWith({'seq': '${leg.seq}', 'from': leg.from, 'to': leg.to}), style: AppText.label.copyWith(color: appInkSoft, fontWeight: FontWeight.w600)),
                // Multi trip: Start – End date tujuan ini.
                if (t.isMultiTrip && (leg.returnDate ?? '').isNotEmpty) Text(_legDates(leg), style: AppText.caption),
              ]),
            ),
            if (legActions) _MoreButton(tooltip: 'Destination actions'.tr, onPressed: () => _destinationActions(c, t, leg, removable: removable)),
          ]),
        ));
      }
      for (final x in leg.transports) {
        out.add(_transportCard(c, t, leg, x));
      }
      for (final h in leg.hotels) {
        out.add(_hotelCard(c, t, leg, h));
      }
      if (leg.transports.isEmpty && leg.hotels.isEmpty) out.add(Padding(padding: EdgeInsets.only(bottom: 10.sp), child: Text('No transport or hotel on this destination.'.tr, style: AppText.caption)));
    }
    for (final (leg, x) in returns) {
      dayLabel(DateTime.tryParse(x.returnAt!));
      out.add(_transportCard(c, t, leg, x, back: true));
    }
    return [...out, ..._addButtons(c, t, transport: true, hotel: true)];
  }

  String _legDates(DinasLeg leg) {
    final f = DateFormat('EEE d MMM y');
    final from = DateTime.tryParse(leg.departureDate), to = DateTime.tryParse(leg.returnDate ?? '');
    return [from, to].map((d) => d == null ? '-' : f.format(d)).join(' – ');
  }

  /// Tab Transport / Hotel: hanya jenis itu, kartu terbuka, dengan Notes.
  List<Widget> _itemsTab(ControllerTripDinasDetail c, DinasDetail t, {required bool hotel}) {
    final cards = <Widget>[
      for (final leg in t.activeLegs)
        if (hotel) ...[for (final h in leg.hotels) _hotelCard(c, t, leg, h)] else ...[for (final x in leg.transports) _transportCard(c, t, leg, x)],
      if (!hotel)
        for (final leg in t.activeLegs)
          for (final x in leg.transports)
            if (_splitReturn(x)) _transportCard(c, t, leg, x, back: true),
    ];
    return [
      if (cards.isEmpty) Padding(padding: EdgeInsets.symmetric(vertical: 16.sp), child: Text(hotel ? 'No hotel on this trip.'.tr : 'No transport on this trip.'.tr, style: AppText.caption, textAlign: TextAlign.center)),
      ...cards,
      ..._addButtons(c, t, transport: !hotel, hotel: hotel),
      // Mobil Pool selama trip (18-12-2026): beberapa pengajuan, tanggal di dalam trip; OM melihatnya sesudah trip disetujui.
      if (!hotel) MobilPoolTripSection(tripId: t.id, canAdd: _poolOpen(t)),
    ];
  }

  /// Pengajuan Mobil Pool baru: trip masih berjalan (tidak dibatalkan, ditolak atau ditutup) dan belum lewat.
  bool _poolOpen(DinasDetail t) {
    final s = t.status.toLowerCase();
    if (t.isFinished || s.contains('cancel') || s.contains('reject')) return false;
    final end = DateTime.tryParse(t.endDate);
    final now = DateTime.now();
    return end == null || !end.isBefore(DateTime(now.year, now.month, now.day));
  }

  /// Tombol Add transport / Add hotel di bawah tab. Lebih dari satu tujuan: pilih tujuannya dulu.
  List<Widget> _addButtons(ControllerTripDinasDetail c, DinasDetail t, {required bool transport, required bool hotel}) {
    if (!t.canEdit) return const [];
    final legs = t.activeLegs;
    final hotelLegs = [for (final l in legs) if (t.allowHotel && l.toCode != t.originCity) l];
    final buttons = [
      if (transport && t.allowTicket && legs.isNotEmpty)
        EssButton(label: 'Add transport'.tr, icon: Icons.add_rounded, size: EssButtonSize.medium, variant: EssButtonVariant.secondary, onPressed: () => _addItem(c, t, legs, hotel: false)),
      if (hotel && hotelLegs.isNotEmpty)
        EssButton(label: 'Add hotel'.tr, icon: Icons.add_rounded, size: EssButtonSize.medium, variant: EssButtonVariant.secondary, onPressed: () => _addItem(c, t, hotelLegs, hotel: true)),
    ];
    if (buttons.isEmpty) return const [];
    return [
      Padding(
        padding: EdgeInsets.only(top: 6.sp),
        child: Row(children: [
          for (final (i, b) in buttons.indexed) ...[if (i > 0) SizedBox(width: 8.sp), Expanded(child: b)],
        ]),
      ),
    ];
  }

  Future<void> _addItem(ControllerTripDinasDetail c, DinasDetail t, List<DinasLeg> legs, {required bool hotel}) async {
    final leg = legs.length == 1
        ? legs.first
        : await EssBottomSheet.show<DinasLeg>(
            title: hotel ? 'Add hotel'.tr : 'Add transport'.tr,
            subtitle: 'Which destination?'.tr,
            child: Column(children: [
              for (final l in legs)
                EssActionRow(
                  icon: Icons.place_outlined,
                  label: 'Destination @seq · @from → @to'.trWith({'seq': '${l.seq}', 'from': l.from, 'to': l.to}),
                  caption: _date(l.departureDate),
                  onTap: () => Get.back(result: l),
                ),
            ]),
          );
    if (leg == null) return;
    await _after(c, hotel ? openTripHotelEdit(t, leg) : openTripTransportEdit(t, leg));
  }

  /// Isi kotak booking: apa yang dipesan OM dan kapan.
  /// Teks satu booking yang perlu dicek, ditambah biaya reschedule dan alasan OM untuk penawaran baru.
  String _checkText(ControllerTripDinasDetail c, DinasDetail t, DinasBookingCheck b) {
    final fee = b.reschedule?.fee;
    final reason = b.idRound == null ? null : c.offerReasons[b.idRound];
    return [
      _checkBase(t, b),
      if ((fee ?? 0) > 0) '${'Reschedule fee'.tr}: ${Format.rupiah(fee)}',
      if ((reason ?? '').isNotEmpty) 'Reason: @reason'.trWith({'reason': reason!}),
    ].join('\n');
  }

  String _checkBase(DinasDetail t, DinasBookingCheck b) {
    final h = b.hotelRow;
    if (h != null) {
      final rooms = h.roomCount == null ? '' : ' · ${h.roomCount} ${h.roomCount == 1 ? 'room' : 'rooms'}';
      final r = b.reschedule;
      return '@name@rooms\n@value @value2 · check-out @value3'.trWith({'name': h.name, 'rooms': rooms, 'value': r == null ? 'Check-in'.tr : 'New check-in'.tr, 'value2': _date(r?.checkIn ?? h.checkIn), 'value3': _date(r?.checkOut ?? h.checkOut)});
    }
    final r = b.reschedule;
    if (r != null) return '@name\nNew depart @value@value2'.trWith({'name': _checkName(t, b.transportRow!), 'value': _dateTime(r.departureAt), 'value2': (r.returnAt ?? '').isEmpty ? '' : ' · new return @value'.trWith({'value': _dateTime(r.returnAt)})});
    return '@name\nDepart @value'.trWith({'name': _checkName(t, b.transportRow!), 'value': _dateTime(b.transportRow!.departureAt)});
  }

  /// "AirAsia · Jakarta → Pekanbaru": nama kota, bukan kode bandara (canvas TripTabTripCheck).
  String _checkName(DinasDetail t, DinasTransportRow x) {
    final leg = t.activeLegs.firstWhereOrNull((l) => l.transports.contains(x));
    final (from, to) = x.isExtra || leg == null ? (x.from, x.to) : (leg.from, leg.to);
    return '${x.operator ?? x.operatorRequested ?? x.type} · $from → $to';
  }

  /// Buka form ubah; kalau tersimpan, muat ulang detail.
  Future<void> _after(ControllerTripDinasDetail c, Future<bool> open) async {
    if (!await open) return;
    c.changed = true;
    await c.load();
  }

  Future<void> _guestSheet(ControllerTripDinasDetail c, DinasDetail t, DinasPassenger? p) async {
    final others = t.passengers.where((x) => !x.removed && x.id != p?.id).map((x) => x.name.trim().toLowerCase()).toSet();
    final result = await EssBottomSheet.show<_GuestResult>(
      title: p == null ? 'Add guest'.tr : 'Guest'.tr,
      showClose: false,
      scrollable: true,
      child: _GuestForm(guest: p == null ? null : TripGuest(name: p.name, ktp: p.ktp, phone: p.phone), nameTaken: (n) => others.contains(n.trim().toLowerCase())),
    );
    if (result == null) return;
    if (result.remove && p != null) {
      await c.run(() => c.api.deleteGuest(p.id));
    } else if (result.guest != null) {
      final g = result.guest!;
      final body = {'guest_name': g.name, 'guest_ktp': g.ktp, 'guest_phone': g.phone};
      await c.run(() => p == null ? c.api.addGuest({'id_dinas': t.id, ...body}) : c.api.updatePassenger({'id': p.id, ...body}));
    }
  }

  Future<void> _passportSheet(ControllerTripDinasDetail c, DinasPassenger p) async {
    final result = await EssBottomSheet.show<(String, String)>(title: 'Passport'.tr, subtitle: p.name, showClose: false, scrollable: true, child: _PassportForm(number: p.passport, expiry: p.passportExpiry));
    if (result == null) return;
    await c.run(() => c.api.updatePassenger({'id': p.id, 'passport_number': result.$1, 'passport_expiry': result.$2}));
  }

  Future<void> _reschedule(ControllerTripDinasDetail c, {required bool hotel, bool rental = false, required int id, required int? idRound, DateTime? first, DateTime? second, TimeOfDay? time, bool hasReturn = false, String? Function(DateTime at)? clash, DateTime? firstDay, DateTime? lastDay}) async {
    if (idRound == null) return;
    final r = await EssBottomSheet.show<TripReschedule>(title: 'Reschedule', showClose: false, scrollable: true, child: TripRescheduleForm(hotel: hotel, rental: rental, hasReturn: hasReturn, first: first, second: second, time: time, clash: clash, firstDay: firstDay, lastDay: lastDay));
    if (r == null) return;
    final day = DateFormat('yyyy-MM-dd');
    String at(DateTime d, TimeOfDay t) => '${day.format(d)} ${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}:00';
    final body = {
      'id': id,
      'id_round': idRound,
      'reason': r.reason,
      if (hotel) ...{'check_in': day.format(r.first), 'check_out': day.format(r.second!)} else ...{
        'departure_at': at(r.first, r.time!),
        if (r.second != null) 'return_at': at(r.second!, r.secondTime ?? r.time!),
      },
    };
    await c.run(() => c.api.requestReschedule(hotel: hotel, body: body), failure: 'Failed to request the reschedule'.tr, success: (hotel ? 'Reschedule requested. Your booking stays valid for now.' : rental ? 'Reschedule requested. Your rental car stays valid for now.' : 'Reschedule requested. Your ticket stays valid for now.').tr);
  }

  /// Tombol di bawah satu transport / hotel (canvas TripTabItinerary).
  /// Pending: Edit dan Cancel. Booked: Reschedule (ubah) dan Request refund. Issued: Reschedule dan Request refund.
  List<TripItemAction> _itemActions({required DinasDetail t, required bool hotel, required String status, required DinasRowCapabilities caps, required bool refundRequested, bool changePending = false, String? confirmation, VoidCallback? onEdit, VoidCallback? onRemove, VoidCallback? onRefund, VoidCallback? onReschedule, VoidCallback? onWithdrawChange}) {
    final issued = isIssuedStatus(status);
    // Booking ditolak: tunggu penawaran baru dari OM dulu, belum ada yang bisa di-reschedule atau di-refund.
    final booked = isBookedRow(status) && !needsNewOffer(status, confirmation);
    final edit = t.canEdit && (status == 'Pending' || (booked && caps.canEditBooked));
    return [
      // Sudah dibooking, belum issued: ubah jadwal lewat Edit, disebut Reschedule (Excel, 2026-11-10).
      if (edit && onEdit != null && !changePending) (label: booked ? 'Reschedule' : 'Edit'.tr, danger: false, onTap: onEdit),
      if (changePending && t.canEdit && caps.canEditBooked && onWithdrawChange != null) (label: 'Withdraw change'.tr, danger: false, onTap: onWithdrawChange),
      if (issued && !refundRequested && caps.canRequestReschedule && onReschedule != null) (label: 'Reschedule', danger: false, onTap: onReschedule),
      if ((issued || booked) && !refundRequested && caps.canRequestCancellation && onRefund != null) (label: 'Request refund'.tr, danger: true, onTap: onRefund),
      if (t.canEdit && status == 'Pending' && onRemove != null) (label: hotel ? 'Cancel hotel'.tr : 'Cancel transport'.tr, danger: true, onTap: onRemove),
    ];
  }

  /// Catatan di bawah satu transport / hotel: siapa yang memegang langkah berikutnya.
  /// [rental]: sewa mobil tidak melalui booking dan persetujuan penawaran; OM langsung issue (UAT OM, 2026-12-15).
  List<TripNote> _itemNotes(DinasDetail t, {required bool hotel, bool rental = false, required String status, required bool refundRequested, required bool changePending, required bool outOfRange, DinasReschedule? reschedule, String? confirmation, String? offerReason, bool rescheduleRejected = false, String? rescheduleRejectedReason, String? rescheduleUnavailableReason, String? refundRejectedReason}) {
    final booked = isBookedRow(status);
    // Jawaban atas penawaran OM menggantikan baris "Booked." (canvas TripCaseItemMore). Selama perubahan menunggu, tidak relevan.
    final answer = changePending ? null : bookingConfirmationLabel(status, confirmation);
    TripNote info(String text) => (text: text, wait: false);
    TripNote wait(String text) => (text: text, wait: true);
    return [
      if (status == 'Pending' && !changePending)
        info(_waitingLeader(t) ? 'Requested. Waiting for @value to approve.'.trWith({'value': t.approverName ?? 'your leader'.tr}) : (rental ? 'Waiting for Office Management to issue the rental car.' : 'Waiting for OM to book.').tr),
      if (changePending) wait('Your change is waiting for approval.'.tr),
      if (answer != null)
        info(confirmation == 'confirmed' && !changePending && reschedule == null ? (hotel ? 'Accepted. Waiting for Office Management to confirm the hotel.'.tr : 'Accepted. Waiting for Office Management to issue the ticket.'.tr) : (answer.endsWith('.') ? answer : '$answer.'))
      else if (booked && rental)
        info('Waiting for Office Management to issue the rental car.'.tr)
      else if (booked)
        info(hotel ? 'Booked. Office Management has booked the hotel.'.tr : 'Booked. Office Management has booked the ticket.'.tr),
      // Penawaran baru sesudah ditolak / booking ulang: alasan OM (event offer / rebooked di riwayat booking).
      if (booked && !changePending && !needsNewOffer(status, confirmation) && (offerReason ?? '').isNotEmpty) info('New offer from Office Management. Reason: @reason'.trWith({'reason': offerReason!})),
      if (reschedule != null) wait('@label Your booking or ticket stays valid until then.'.trWith({'label': rental && reschedule.status == 'issuing' ? 'Office Management is issuing the rental car for the new schedule.'.tr : reschedule.label})),
      // Reschedule item ini ditolak atasan: catatan di kartu itu sendiri, bukan hanya badge trip.
      if (reschedule == null && rescheduleRejected)
        info(_withReason((hotel ? 'Reschedule rejected by your leader. This booking stays valid and cannot be rescheduled again.' : 'Reschedule rejected by your leader. This ticket stays valid and cannot be rescheduled again.').tr, rescheduleRejectedReason)),
      // OM menjawab reschedule terakhir "not available" (F-F): booking lama tetap berlaku, boleh mengajukan lagi.
      if (reschedule == null && rescheduleUnavailableReason != null)
        info(_withReason((hotel ? 'Reschedule not available. Office Management could not get the new dates; this booking stays valid.' : 'Reschedule not available. Office Management could not get the new schedule; this ticket stays valid.').tr, rescheduleUnavailableReason)),
      // OM menolak refund baris ini: booking tetap berlaku, alasannya tampil di kartu itu sendiri.
      if (!refundRequested && refundRejectedReason != null) info(_withReason('Refund rejected by Office Management. This booking stays valid.'.tr, refundRejectedReason)),
      if (refundRequested) wait('Refund requested. Office Management is checking with the agent.'.tr),
      if (outOfRange) info('These dates are outside the trip dates. Office Management will fix them.'.tr),
    ];
  }

  IconData _transportIcon(DinasTransportRow x) {
    final k = '${x.typeCode} ${x.type}'.toLowerCase();
    if (k.contains('rental') || k.contains('car') || k.contains('mobil')) return Icons.directions_car_outlined;
    if (k.contains('train') || k.contains('kereta')) return Icons.train_outlined;
    if (k.contains('ship') || k.contains('kapal') || k.contains('ferry') || k.contains('speed')) return Icons.directions_boat_outlined;
    if (k.contains('bus') || k.contains('travel')) return Icons.directions_bus_outlined;
    if (k.contains('plane') || k.contains('pesawat') || k.contains('air') || k.contains('flight')) return Icons.flight_rounded;
    return Icons.commute_rounded;
  }

  /// Biaya reschedule dari OM berlaku untuk tiap penumpang tiket ini.
  String _feeText(num fee, int people) => people > 1 ? '@value per passenger'.trWith({'value': Format.rupiah(fee)}) : Format.rupiah(fee);

  /// Satu file: baris label + Open. Dua file atau lebih: satu baris "View N files" yang membuka daftar file (Excel, 2026-11-11).
  List<Widget> _fileRows(ControllerTripDinasDetail c, String label, List<String> paths, String Function(int) itemLabel) {
    if (paths.isEmpty) return const [];
    if (paths.length == 1) return [_openRow(c, label, paths.first)];
    return [
      TripKv(label: label, child: TripLink(label: 'View @value files'.trWith({'value': '${paths.length}'}), onTap: () => _filesSheet(c, label, paths, itemLabel))),
    ];
  }

  void _filesSheet(ControllerTripDinasDetail c, String title, List<String> paths, String Function(int) itemLabel) {
    EssBottomSheet.show(
      title: title,
      child: Column(children: [
        for (final (i, path) in paths.indexed) EssActionRow(icon: Icons.description_outlined, label: itemLabel(i), onTap: () => c.openFile(path), showDivider: i < paths.length - 1),
      ]),
    );
  }

  /// Baris label + tombol Open untuk satu file.
  Widget _openRow(ControllerTripDinasDetail c, String label, String path) => _bookingFile(c, path, label: label);

  /// Hasil refund yang sudah diselesaikan OM: cara refund, biaya, uang kembali, catatan OM dan bukti dari supplier.
  List<Widget> _refundRows(ControllerTripDinasDetail c, DinasRefund? r, List<DinasRowPassenger> people) {
    if (r == null) return const [];
    num? sum(num? Function(DinasRowPassenger) f) {
      final v = [for (final p in people) if (f(p) != null) f(p)!];
      return v.isEmpty ? null : v.fold<num>(0, (a, b) => a + b);
    }

    final fee = sum((p) => p.refundFee), back = sum((p) => p.refundAmount);
    return [
      if (r.option != null) TripKv(label: 'Refund'.tr, value: r.option == 'voucher' ? 'Voucher'.tr : 'Money'.tr),
      if (fee != null) TripKv(label: 'Refund fee'.tr, value: Format.rupiah(fee)),
      if (back != null) TripKv(label: 'Refund amount'.tr, value: Format.rupiah(back)),
      if ((r.note ?? '').trim().isNotEmpty) TripKv(label: 'Office Management note'.tr, value: r.note!.trim()),
      if ((r.filePath ?? '').isNotEmpty) _openRow(c, 'Refund proof'.tr, r.filePath!),
    ];
  }

  /// Kartu satu transport. Itinerary: penumpang tertutup; tab Transport: terbuka, dengan Notes.
  /// Tiket pergi-pulang (bukan sewa mobil): pulangnya tampil sebagai kartu sendiri.
  bool _splitReturn(DinasTransportRow x) => x.typeCode != 'RENTAL' && DateTime.tryParse(x.returnAt ?? '') != null;

  /// [back]: kartu pulang dari tiket pergi-pulang. Status, penumpang dan tombolnya sama dengan kartu pergi,
  /// karena server menyimpan keduanya sebagai satu tiket.
  Widget _transportCard(ControllerTripDinasDetail c, DinasDetail t, DinasLeg leg, DinasTransportRow x, {bool back = false}) {
    // On a canceled / rejected trip the server leaves rows on "Pending"; don't show that.
    final closed = t.appStatus == AppStatus.canceled || t.appStatus == AppStatus.rejected;
    final rental = x.typeCode == 'RENTAL';
    final pending = x.status == 'Pending';
    final isReturn = !x.isExtra && t.endDateEstimable && !t.isRoundTrip && leg.toCode != null && leg.toCode == t.originCity;
    final depart = DateTime.tryParse(x.departureAt);
    final split = _splitReturn(x);
    final r = x.reschedule;
    final people = x.passengers.where((p) => !p.removed).toList();
    final name = '${x.type} · ${x.from} → ${x.to}';
    final actions = x.canceled || closed
        ? const <TripItemAction>[]
        : _itemActions(
            t: t,
            hotel: false,
            status: x.status,
            caps: x.capabilities,
            refundRequested: x.cancellationPending,
            changePending: x.changePending,
            confirmation: x.confirmationStatus,
            onWithdrawChange: () => c.withdrawChange(hotel: false, id: x.id, idRound: x.idRound, offerVersion: x.offerVersion, name: name),
            onEdit: () => _after(c, openTripTransportEdit(t, leg, row: x)),
            onRemove: () => c.removeItem('this transport'.tr, (reason) => c.api.deleteTransport(x.id, reason), title: 'Cancel this transport?'.tr, confirmText: 'Cancel transport'.tr),
            onRefund: () => c.requestRefund(hotel: false, id: x.id, idRound: x.idRound, name: name, issued: isIssuedStatus(x.status)),
            onReschedule: () {
              final back = DateTime.tryParse(x.returnAt ?? '');
              _reschedule(c, hotel: false, rental: rental, id: x.id, idRound: x.idRound, first: depart, second: back, time: depart == null ? null : TimeOfDay.fromDateTime(depart), hasReturn: back != null, clash: x.isExtra ? null : (at) => t.ticketClash(leg.seq, at, x.passengerIds, exceptRow: x.id), firstDay: DateTime.tryParse(leg.departureDate), lastDay: t.windowEnd(leg));
            },
          );
    // Penumpang: nama, nomor tiket, file tiket, harga. Agen dan file booking sekali untuk semua.
    final shared = <Widget>[
      if ((x.travelAgent ?? '').isNotEmpty) TripKv(label: 'Travel agent'.tr, value: x.travelAgent!),
      ..._fileRows(c, 'Booking'.tr, [for (final f in DinasFile.latest(x.bookingFiles)) f.path], (i) => 'Booking @value'.trWith({'value': '${i + 1}'})),
    ];
    // Sewa mobil yang sudah terbit: satu mobil untuk semua tampil sekali di kartu; mobil berbeda tampil di tiap penumpang.
    final oneCar = DinasRentalInfo.sameFor(people);
    List<Widget> rentalRows(DinasRowPassenger p) => [for (final (label, value) in p.rental?.rows ?? const <(String, String)>[]) TripKv(label: label.tr, value: value)];
    List<Widget> person(DinasRowPassenger p) => [
          TripKv(label: 'Passenger'.tr, value: p.name),
          if (people.length == 1) ...shared,
          if (!oneCar) ...rentalRows(p),
          if ((p.number ?? '').isNotEmpty) TripKv(label: (rental ? 'Rental no.' : 'Ticket no.').tr, value: p.number!),
          ..._fileRows(c, (rental ? 'Rental file' : 'Issued Ticket').tr, [for (final f in p.ticketFiles) f.path], (i) => '${(rental ? 'Rental file' : 'Issued Ticket').tr} ${i + 1}'),
          // Sewa mobil boleh terbit tanpa file.
          if (p.ticketFiles.isEmpty && !pending && !rental) TripKv(label: 'Issued Ticket'.tr, value: 'Not issued yet'.tr, muted: true),
          if (p.price != null) TripKv(label: 'Amount'.tr, value: Format.rupiah(p.price)),
          if ((p.rental?.additionalPrice ?? 0) > 0) TripKv(label: 'Additional price'.tr, value: Format.rupiah(p.rental!.additionalPrice)),
          if ((p.rescheduleFee ?? 0) > 0) TripKv(label: 'Reschedule fee'.tr, value: Format.rupiah(p.rescheduleFee)),
        ];
    final more = <Widget>[
      if (people.length != 1) ...shared,
      for (final (i, p) in people.indexed) ...[if (i > 0) const _RowDivider(), ...person(p)],
    ];
    final key = '${back ? 'tr' : 't'}${x.id}';
    // Nama kota dari leg; x.from / x.to adalah kode lokasi (PKU), dipakai hanya bila leg tanpa kota.
    final fromCity = leg.from == '-' ? x.from : leg.from, toCity = leg.to == '-' ? x.to : leg.to;
    final when = back ? DateTime.tryParse(x.returnAt!) : depart;
    return TripItemCard(
      icon: _transportIcon(x),
      kind: '${x.isExtra ? 'Other transport'.tr : isReturn ? 'Return transport'.tr : 'Transport'.tr} · ${x.type}',
      // Tanpa maskapai / operator (No preference): nama jenis transport. Kota sudah ada di baris rute di bawahnya (Excel, 2026-11-11).
      title: x.operator ?? x.operatorRequested ?? (rental ? '@type in @city'.trWith({'type': x.type, 'city': leg.to}) : x.type),
      when: rental ? Format.dateRange(x.departureAt, x.returnAt) : (when == null ? '' : DateFormat('EEE d MMM · HH:mm').format(when)),
      badge: closed && !x.canceled ? null : tripItemBadge(status: x.status, canceled: x.canceled, refund: x.cancellationPending, reschedule: r != null, newOffer: needsNewOffer(x.status, x.confirmationStatus), rebooked: (x.offerVersion ?? 1) > 1),
      route: rental
          ? null
          : x.isExtra
              ? TripRouteEnds(from: x.from, to: x.to, icon: _transportIcon(x))
              : back
                  ? TripRouteEnds(from: toCity, fromCode: x.to, to: fromCity, toCode: x.from, icon: _transportIcon(x))
                  : TripRouteEnds(from: fromCity, fromCode: x.from, to: toCity, toCode: x.to, icon: _transportIcon(x)),
      details: [
        if (rental) ...[
          TripKv(label: 'Pickup'.tr, value: '${x.from} · ${_dateTime(x.departureAt)}'),
          TripKv(label: 'Dropoff'.tr, value: (x.returnAt ?? '').isEmpty ? x.to : '${x.to} · ${_dateTime(x.returnAt)}'),
          if (!x.canceled && oneCar) ...rentalRows(people.first),
        ] else if (!split && (x.returnAt ?? '').isNotEmpty)
          TripKv(label: 'Return'.tr, value: _dateTime(x.returnAt)),
        if (!back && (r?.departureAt ?? '').isNotEmpty) TripKv(label: rental ? 'New pickup'.tr : 'New depart'.tr, value: _dateTime(r!.departureAt)),
        if ((!split || back) && (r?.returnAt ?? '').isNotEmpty) TripKv(label: rental ? 'New dropoff'.tr : 'New return'.tr, value: _dateTime(r!.returnAt)),
        if ((r?.bookingFile ?? '').isNotEmpty) _openRow(c, 'New booking'.tr, r!.bookingFile!),
        if ((r?.fee ?? 0) > 0) TripKv(label: 'Reschedule fee'.tr, value: _feeText(r!.fee!, people.length)),
        // Dari OM saat Book (handover 2026-11-10 #6): nomor penerbangan (pesawat saja) dan tanggal pesan.
        if ((x.flightNumber ?? '').trim().isNotEmpty) TripKv(label: 'Flight no.'.tr, value: x.flightNumber!.trim()),
        if ((x.orderDate ?? '').isNotEmpty) TripKv(label: 'Booked on'.tr, value: _date(x.orderDate)),
        if (c.tab.value == 2 && (x.note ?? '').trim().isNotEmpty) TripKv(label: 'Notes'.tr, value: x.note!.trim()),
        if (x.canceled && !back) ..._refundRows(c, x.refund, people),
      ],
      moreLabel: x.canceled || people.isEmpty || (pending && people.length == 1) ? null : (people.length == 1 ? '1 Passenger'.tr : '@value Passengers'.trWith({'value': '${people.length}'})),
      expanded: c.isOpen(key),
      onToggle: () => c.toggle(key),
      more: more,
      notes: x.canceled || closed
          ? const []
          : _itemNotes(t, hotel: false, rental: rental, status: x.status, refundRequested: x.cancellationPending, changePending: x.changePending, outOfRange: x.outOfRange, reschedule: r, confirmation: x.confirmationStatus, offerReason: x.idRound == null ? null : c.offerReasons[x.idRound], rescheduleRejected: x.rescheduleRejected, rescheduleRejectedReason: x.rescheduleRejectedReason, rescheduleUnavailableReason: x.rescheduleUnavailableReason, refundRejectedReason: x.refundRejectedReason),
      actions: actions,
    );
  }

  /// Kartu satu hotel. Bagian buka-tutup: kamar, tamu, agen, booking, harga.
  Widget _hotelCard(ControllerTripDinasDetail c, DinasDetail t, DinasLeg leg, DinasHotelRow h) {
    final closed = t.appStatus == AppStatus.canceled || t.appStatus == AppStatus.rejected;
    final r = h.reschedule;
    final people = h.passengers.where((p) => !p.removed).toList();
    final checkIn = DateTime.tryParse(h.checkIn), checkOut = DateTime.tryParse(h.checkOut);
    final nights = checkIn == null || checkOut == null ? null : dateOnly(checkOut).difference(dateOnly(checkIn)).inDays;
    final rooms = h.roomCount ?? (h.rooms.isEmpty ? null : h.rooms.length);
    final numbers = [for (final p in people) if ((p.number ?? '').isNotEmpty) p.number!];
    final files = [for (final p in people) ...p.ticketFiles];
    final prices = [for (final p in people) if (p.price != null) p.price!];
    final fees = [for (final p in people) if ((p.rescheduleFee ?? 0) > 0) p.rescheduleFee!];
    // Hotel kerja sama: Guarantee Letter dari OM. Hotel lain: voucher yang diunggah OM.
    final fileLabel = h.partner ? 'Guarantee Letter'.tr : 'Voucher'.tr;
    final actions = h.canceled || closed
        ? const <TripItemAction>[]
        : _itemActions(
            t: t,
            hotel: true,
            status: h.status,
            caps: h.capabilities,
            refundRequested: h.cancellationPending,
            changePending: h.changePending,
            confirmation: h.confirmationStatus,
            onWithdrawChange: () => c.withdrawChange(hotel: true, id: h.id, idRound: h.idRound, offerVersion: h.offerVersion, name: h.name),
            onEdit: () => _after(c, openTripHotelEdit(t, leg, row: h)),
            onRemove: () => c.removeItem('this hotel'.tr, (reason) => c.api.deleteHotel(h.id, reason), title: 'Cancel this hotel?'.tr, confirmText: 'Cancel hotel'.tr),
            onRefund: () => c.requestRefund(hotel: true, id: h.id, idRound: h.idRound, name: h.name, issued: isIssuedStatus(h.status)),
            onReschedule: () => _reschedule(c, hotel: true, id: h.id, idRound: h.idRound, first: checkIn, second: checkOut, firstDay: DateTime.tryParse(leg.departureDate), lastDay: t.windowEnd(leg)),
          );
    final more = <Widget>[
      for (var i = 0; i < h.rooms.length; i++) TripKv(label: 'Room @value'.trWith({'value': '${i + 1}'}), value: _roomText(h.rooms[i])),
      // Trip lama belum punya baris kamar: tipe dan sarapan masih di baris hotel.
      if (h.rooms.isEmpty && (h.room ?? h.roomRequested ?? '').isNotEmpty) TripKv(label: h.room != null ? 'Room'.tr : 'Room wish'.tr, value: h.room ?? h.roomRequested!),
      if (h.rooms.isEmpty && h.breakfastIncluded != null)
        TripKv(label: 'Breakfast'.tr, value: h.breakfastIncluded! ? 'Included'.tr : 'Not included'.tr)
      else if (h.breakfastRequested != null && h.rooms.every((r) => r.breakfastIncluded == null))
        TripKv(label: 'Breakfast wish'.tr, value: h.breakfastRequested! ? 'Include breakfast'.tr : 'No breakfast'.tr),
      // Kamar belum dibuat OM: tampilkan keinginan smoking pemohon.
      if (h.rooms.isEmpty && h.smokingRequested != null) TripKv(label: 'Room wish'.tr, value: h.smokingRequested! ? 'Smoking'.tr : 'Non-smoking'.tr),
      if (people.isNotEmpty) TripKv(label: people.length == 1 ? 'Guest'.tr : 'Guests'.tr, value: people.map((p) => p.name).join(', ')),
      if ((h.travelAgent ?? '').isNotEmpty) TripKv(label: 'Travel agent'.tr, value: h.travelAgent!),
      ..._fileRows(c, fileLabel, [for (final f in DinasFile.latest(h.bookingFiles)) f.path], (i) => '$fileLabel ${i + 1}'),
      if (numbers.isNotEmpty) TripKv(label: 'Booking no.'.tr, value: numbers.join(', ')),
      // Hanya trip lama: sejak 15-12-2026 voucher diunggah sekali saat Book.
      ..._fileRows(c, 'Issued booking'.tr, [for (final f in files) f.path], (i) => '${'Issued booking'.tr} ${i + 1}'),
      if (prices.isNotEmpty) TripKv(label: 'Amount'.tr, value: Format.rupiah(prices.fold<num>(0, (a, b) => a + b))),
      if (fees.isNotEmpty) TripKv(label: 'Reschedule fee'.tr, value: Format.rupiah(fees.fold<num>(0, (a, b) => a + b))),
    ];
    final key = 'h${h.id}';
    return TripItemCard(
      icon: Icons.hotel_outlined,
      kind: '${'Hotel'.tr} · ${leg.to}',
      title: h.name,
      when: [Format.dateRange(h.checkIn, h.checkOut), if (nights != null && nights > 0) (nights == 1 ? '1 night'.tr : '@value nights'.trWith({'value': '$nights'}))].join(' · '),
      badge: closed && !h.canceled ? null : tripItemBadge(status: h.status, canceled: h.canceled, refund: h.cancellationPending, reschedule: r != null, newOffer: needsNewOffer(h.status, h.confirmationStatus), rebooked: (h.offerVersion ?? 1) > 1),
      details: [
        if ((r?.checkIn ?? '').isNotEmpty) TripKv(label: 'New dates'.tr, value: '${_date(r!.checkIn)} – ${_date(r.checkOut)}'),
        if ((r?.bookingFile ?? '').isNotEmpty) _openRow(c, 'New booking'.tr, r!.bookingFile!),
        if ((r?.fee ?? 0) > 0) TripKv(label: 'Reschedule fee'.tr, value: _feeText(r!.fee!, people.length)),
        if (h.partner && (h.glNumber ?? '').isNotEmpty) TripKv(label: 'GL no.'.tr, value: h.glNumber!),
        if ((h.orderDate ?? '').isNotEmpty) TripKv(label: 'Booked on'.tr, value: _date(h.orderDate)),
        if (c.tab.value == 3 && (h.note ?? '').trim().isNotEmpty) TripKv(label: 'Notes'.tr, value: h.note!.trim()),
        if (h.canceled) ..._refundRows(c, h.refund, people),
      ],
      moreLabel: h.canceled || more.isEmpty
          ? null
          : [
              if (rooms != null) rooms == 1 ? '1 Room'.tr : '@value Rooms'.trWith({'value': '$rooms'}),
              if (people.isNotEmpty) people.length == 1 ? '1 Guest'.tr : '@value Guests'.trWith({'value': '${people.length}'}),
            ].join(' · ').ifEmpty('Details'.tr),
      expanded: c.isOpen(key),
      onToggle: () => c.toggle(key),
      more: more,
      notes: h.canceled || closed
          ? const []
          : _itemNotes(t, hotel: true, status: h.status, refundRequested: h.cancellationPending, changePending: h.changePending, outOfRange: h.outOfRange, reschedule: r, confirmation: h.confirmationStatus, offerReason: h.idRound == null ? null : c.offerReasons[h.idRound], rescheduleRejected: h.rescheduleRejected, rescheduleRejectedReason: h.rescheduleRejectedReason, rescheduleUnavailableReason: h.rescheduleUnavailableReason, refundRejectedReason: h.refundRejectedReason),
      actions: actions,
    );
  }

  /// Sheet "Destination actions": ubah kota / tanggal, sisipkan tujuan sebelumnya, hapus tujuan.
  void _destinationActions(ControllerTripDinasDetail c, DinasDetail t, DinasLeg leg, {required bool removable}) {
    EssBottomSheet.show(
      title: 'Destination actions'.tr,
      subtitle: 'Destination @seq · @from → @to'.trWith({'seq': '${leg.seq}', 'from': leg.from, 'to': leg.to}),
      child: Column(children: [
        if (t.canEditDestination(leg))
          EssActionRow(icon: Icons.edit_outlined, label: 'Edit destination'.tr, caption: 'Change the city or departure date'.tr, onTap: () {
            Get.back();
            _editDestination(c, t, leg);
          }),
        if (t.canInsertBefore(leg))
          EssActionRow(icon: Icons.add_location_alt_outlined, label: 'Add destination before'.tr, caption: 'Stop in another city before @to'.trWith({'to': leg.to}), onTap: () {
            Get.back();
            _insertDestination(c, t, leg);
          }),
        if (removable)
          EssActionRow(icon: Icons.delete_outline_rounded, label: 'Remove destination'.tr, danger: true, onTap: () {
            Get.back();
            c.removeItem('this destination'.tr, (reason) => c.api.deleteDestination(leg.id, reason));
          }),
      ]),
    );
  }

  Future<void> _editDestination(ControllerTripDinasDetail c, DinasDetail t, DinasLeg leg) async {
    final locked = t.isReturnLeg(leg);
    final after = t.legAfter(leg);
    final r = await EssBottomSheet.show<TripDestinationEdit>(
      title: 'Edit destination'.tr,
      subtitle: '${leg.from} → ${leg.to}',
      showClose: false,
      scrollable: true,
      child: TripDestinationForm(
        takenCities: {leg.fromCode, after?.toCode},
        international: t.isInternational,
        area: TripDomesticArea.fromApi(t.domesticArea),
        province: t.originProvince,
        city: DinasOption(kode: leg.toCode ?? '', nama: leg.to),
        cityLocked: locked,
        depart: DateTime.tryParse(leg.departureDate),
        back: DateTime.tryParse(leg.returnDate ?? ''),
        hasReturn: t.isRoundTrip || t.hasEndDate(leg),
        endLabel: t.isRoundTrip ? 'Return' : 'End date',
        first: t.earliestStart(leg),
        last: DateTime.parse(after?.departureDate ?? t.endDate),
        saveLabel: 'Save'.tr,
      ),
    );
    if (r == null) return;
    final day = DateFormat('yyyy-MM-dd');
    await c.saveDestination(() => c.api.updateDestination({
          'id': leg.id,
          if (r.cityCode != leg.toCode) 'destination_city': r.cityCode,
          'departure_date': day.format(r.depart),
          if (r.back != null) 'return_date': day.format(r.back!),
        }));
  }

  Future<void> _insertDestination(ControllerTripDinasDetail c, DinasDetail t, DinasLeg leg) async {
    final r = await EssBottomSheet.show<TripDestinationEdit>(
      title: 'Add destination'.tr,
      subtitle: 'Before @to'.trWith({'to': leg.to}),
      showClose: false,
      scrollable: true,
      child: TripDestinationForm(
        takenCities: {leg.fromCode, leg.toCode},
        international: t.isInternational,
        area: TripDomesticArea.fromApi(t.domesticArea),
        province: t.originProvince,
        // Tujuan sisipan bukan yang terakhir, jadi multi trip ikut punya End date.
        hasReturn: t.isMultiTrip,
        endLabel: 'End date',
        first: t.earliestStart(leg),
        last: DateTime.parse(leg.departureDate),
        saveLabel: 'Add'.tr,
      ),
    );
    if (r == null) return;
    final day = DateFormat('yyyy-MM-dd');
    await c.saveDestination(() => c.api.insertDestination({
          'id_dinas': t.id,
          'before_id': leg.id,
          'destination_city': r.cityCode,
          'departure_date': day.format(r.depart),
          if (r.back != null) 'return_date': day.format(r.back!),
        }));
  }

  /// Satu kamar: tipe, smoking, dan sarapan bila sudah dikonfirmasi OM.
  String _roomText(DinasHotelRoom r) => [
        r.type ?? 'Type not set yet'.tr,
        r.smoking ? 'Smoking'.tr : 'Non-smoking'.tr,
        if (r.breakfastIncluded != null) r.breakfastIncluded! ? 'Breakfast'.tr : 'No breakfast'.tr,
      ].join(' · ');

  /// File booking milik seluruh baris (diunggah OM saat booking), di luar tiket per penumpang.
  /// Nama file tidak ditampilkan, hanya label dan tombol Open (Excel, 2026-11-10).
  Widget _bookingFile(ControllerTripDinasDetail c, String path, {String label = 'Booking'}) => TripKv(label: label, child: TripLink(label: 'Open'.tr, onTap: () => c.openFile(path)));

}

// ---------- bagian kecil ----------

/// Garis pemisah antar transport / hotel dalam satu card.
class _RowDivider extends StatelessWidget {
  const _RowDivider();

  @override
  Widget build(BuildContext context) => Divider(height: 20.sp, thickness: 1, color: appLine);
}

/// Card dengan judul huruf kapital (gaya General info / canvas TripV2).
extension on List<String?> {
  /// Hanya teks yang terisi, supaya tidak ada " · " menggantung.
  Iterable<String> get nonEmpty => whereType<String>().where((s) => s.trim().isNotEmpty);
}

extension on String {
  String ifEmpty(String other) => isEmpty ? other : this;
}

class _CapsCard extends StatelessWidget {
  const _CapsCard({required this.title, required this.children, this.trailing});

  final String title;
  final List<Widget> children;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return EssCard(
      padding: EdgeInsets.fromLTRB(14.sp, 2.sp, 14.sp, 12.sp),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        EssSectionLabel(title, caps: true, trailing: trailing),
        ...children,
      ]),
    );
  }
}

/// Satu baris orang: avatar, nama, keterangan satu baris, Edit.
class _PersonRow extends StatelessWidget {
  const _PersonRow({required this.initials, required this.name, required this.caption, this.onEdit, this.onPassport, this.plain = false});

  /// Detail trip (canvas TripTabTrip): avatar abu satu huruf, tanpa garis bawah.
  final bool plain;

  final String initials;
  final String name;
  final String caption;
  final VoidCallback? onEdit;
  final VoidCallback? onPassport;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(vertical: plain ? 5.sp : 10.sp),
      decoration: plain ? null : const BoxDecoration(border: Border(bottom: BorderSide(color: appLine))),
      child: Row(children: [
        if (plain)
          Container(
            width: 36.sp,
            height: 36.sp,
            alignment: Alignment.center,
            decoration: const BoxDecoration(color: appSurfaceMuted, shape: BoxShape.circle),
            child: Text(initials.isEmpty ? '' : initials[0], style: AppText.bodyStrong.copyWith(color: appInkSoft, fontWeight: FontWeight.w600)),
          )
        else
          EssAvatar(initials: initials, size: 36),
        SizedBox(width: plain ? 12.sp : 10.sp),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(name, style: AppText.bodyStrong),
            if (caption.isNotEmpty) ...[SizedBox(height: 2.sp), Text(caption, style: AppText.caption, maxLines: 1, overflow: TextOverflow.ellipsis)],
          ]),
        ),
        if (onPassport != null) TextButton(onPressed: onPassport, child: Text('Passport'.tr, style: AppText.label.copyWith(color: appBlue))),
        if (onEdit != null) TextButton(onPressed: onEdit, child: Text('Edit'.tr, style: AppText.label.copyWith(color: appBlue))),
      ]),
    );
  }
}

/// Dua pilihan berdampingan, label di atas nilai (sama dengan pasangan tanggal).
class _PickPair extends StatelessWidget {
  const _PickPair({required this.left, this.right});

  final (String, String?, VoidCallback) left;
  final (String, String?, VoidCallback)? right;

  Widget _tile((String, String?, VoidCallback) x) => InkWell(
        onTap: x.$3,
        child: Padding(
          padding: EdgeInsets.symmetric(vertical: 14.sp),
          child: Row(children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(x.$1, style: AppText.label),
                SizedBox(height: 4.sp),
                Text(x.$2 ?? 'City'.tr, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.input.copyWith(fontWeight: FontWeight.w500, color: x.$2 == null ? appTextFaint : appInk)),
              ]),
            ),
            Icon(Icons.chevron_right_rounded, size: 18.sp, color: appTextFaint),
          ]),
        ),
      );

  @override
  Widget build(BuildContext context) => Container(
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appLine))),
        child: Row(children: [
          Expanded(child: _tile(left)),
          SizedBox(width: 12.sp),
          Expanded(child: right == null ? const SizedBox.shrink() : _tile(right!)),
        ]),
      );
}

class _LinkButton extends StatelessWidget {
  const _LinkButton({required this.label, required this.onPressed});

  final String label;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => TextButton(
        onPressed: onPressed,
        style: TextButton.styleFrom(padding: EdgeInsets.symmetric(horizontal: 8.sp), minimumSize: Size(0, 32.sp), tapTargetSize: MaterialTapTargetSize.shrinkWrap),
        child: Text(label, style: AppText.label.copyWith(color: appBlue, fontWeight: FontWeight.w500)),
      );
}

/// Tombol ⋯ kecil di judul tujuan dan di judul transport / hotel; membuka sheet aksinya.
class _MoreButton extends StatelessWidget {
  const _MoreButton({required this.tooltip, required this.onPressed});

  final String tooltip;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => IconButton(
        tooltip: tooltip,
        onPressed: onPressed,
        padding: EdgeInsets.zero,
        constraints: BoxConstraints.tightFor(width: 36.sp, height: 32.sp),
        icon: Icon(Icons.more_horiz_rounded, size: 20.sp, color: appInkSoft),
      );
}

/// Kotak bergaris tipis untuk satu tujuan di multi trip (sama dengan leg di form trip lama).
class _Group extends StatelessWidget {
  const _Group({super.key, required this.title, required this.children, this.trailing, this.subtitle, this.error, this.margin});

  final String title;
  final List<Widget> children;
  final Widget? trailing;
  final String? subtitle;
  final String? error;
  final double? margin;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: EdgeInsets.only(top: margin ?? 8.sp),
      padding: EdgeInsets.fromLTRB(14.sp, 4.sp, 4.sp, 8.sp),
      decoration: BoxDecoration(borderRadius: BorderRadius.circular(radiusCard), border: Border.all(color: error != null ? appDanger : appLine)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        ConstrainedBox(
          constraints: BoxConstraints(minHeight: 40.sp),
          child: Row(children: [
            Expanded(child: Text(title, style: AppText.bodyStrong.copyWith(fontWeight: FontWeight.w600))),
            if (subtitle != null) Padding(padding: EdgeInsets.only(right: 10.sp), child: Text(subtitle!, style: AppText.caption)),
            if (trailing != null) trailing!,
          ]),
        ),
        Padding(padding: EdgeInsets.only(right: 10.sp), child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: children)),
        if (error != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(error!, style: AppText.caption.copyWith(color: appDanger))),
      ]),
    );
  }
}

/// Fixed date (from the Main step) with a time to pick, same look as the old form's date + time row.
class _DateTime extends StatelessWidget {
  const _DateTime({required this.dateLabel, required this.date, required this.timeLabel, required this.time, required this.onTime, this.onDate});

  final String dateLabel;
  final DateTime? date;
  final String timeLabel;
  final TimeOfDay? time;
  final VoidCallback onTime;

  /// Null = tanggal tetap dari langkah Main.
  final VoidCallback? onDate;

  Widget _tile(String label, String? value, VoidCallback? onTap) => InkWell(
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

  @override
  Widget build(BuildContext context) => Container(
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appLine))),
        child: Row(children: [
          Expanded(child: _tile(dateLabel, date == null ? null : DateFormat('EEE d MMM').format(date!), onDate)),
          SizedBox(width: 12.sp),
          Expanded(child: _tile(timeLabel, time == null ? null : formatTime24(time), onTime)),
        ]),
      );
}

/// Jumlah kamar: tombol kurang dan tambah, dari [TripStay.minRooms] sampai [TripStay.maxRooms].
class TripRoomStepper extends StatelessWidget {
  const TripRoomStepper({super.key, required this.value, required this.onChanged});

  final int value;
  final ValueChanged<int> onChanged;

  Widget _button(String tooltip, IconData icon, int? next) => IconButton(
        tooltip: tooltip,
        onPressed: next == null ? null : () => onChanged(next),
        icon: Icon(icon, size: 20.sp),
        color: appInk,
        disabledColor: appTextFaint,
        constraints: BoxConstraints.tightFor(width: 44.sp, height: 44.sp),
        padding: EdgeInsets.zero,
        style: IconButton.styleFrom(side: const BorderSide(color: appLine)),
      );

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(vertical: 10.sp),
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appLine))),
      child: Row(children: [
        Expanded(
          child: Text.rich(TextSpan(text: 'Room quantity'.tr, style: AppText.label.copyWith(fontSize: 14.sp), children: [
            TextSpan(text: '\u00A0*', style: AppText.label.copyWith(color: appDanger, fontSize: 14.sp)),
          ])),
        ),
        _button('Fewer rooms'.tr, Icons.chevron_left_rounded, value > TripStay.minRooms ? value - 1 : null),
        SizedBox(
          width: 40.sp,
          child: Text('$value', textAlign: TextAlign.center, style: AppText.bodyStrong),
        ),
        _button('More rooms'.tr, Icons.chevron_right_rounded, value < TripStay.maxRooms ? value + 1 : null),
      ]),
    );
  }
}

class _AddButton extends StatelessWidget {
  const _AddButton({required this.label, required this.onPressed});

  final String label;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.only(top: 12.sp),
        child: EssButton(label: label, icon: Icons.add_rounded, variant: EssButtonVariant.secondary, size: EssButtonSize.medium, onPressed: onPressed),
      );
}

class _SummaryCard extends StatelessWidget {
  const _SummaryCard({required this.title, required this.rows, this.sections = const [], this.onEdit, this.action});

  final String title;
  final List<(String, String)> rows;

  /// Satu bagian per tiket / hotel, dipisah garis: judul (boleh kosong) dan barisnya.
  final List<(String?, List<(String, String)>)> sections;
  final VoidCallback? onEdit;

  /// Trip detail: tombol di judul card.
  final Widget? action;

  /// Detail trip: baris canvas (14px, jarak 4); ringkasan form: baris lama.
  List<Widget> _rows(List<(String, String)> rows) => [
        for (final r in rows)
          onEdit == null
              ? Padding(padding: EdgeInsets.only(bottom: 4.sp), child: TripKv(label: r.$1, value: r.$2))
              : EssKeyValue(label: r.$1, value: r.$2.trim().isEmpty ? '-' : r.$2, labelWidth: 96),
      ];

  @override
  Widget build(BuildContext context) {
    final children = [
      ..._rows(rows),
      for (final (i, s) in sections.indexed) ...[
        if (i > 0 || rows.isNotEmpty) const _RowDivider(),
        if (s.$1 != null) Padding(padding: EdgeInsets.only(bottom: 4.sp), child: Text(s.$1!, style: AppText.bodyStrong)),
        ..._rows(s.$2),
      ],
    ];
    // Trip detail keeps its caps cards.
    if (onEdit == null) return _CapsCard(title: title, trailing: action, children: children);
    // Form summary: same look as the old form, plain title, Edit jumps back to that step.
    return _Group(
      title: title,
      margin: 12.sp,
      trailing: _LinkButton(label: 'Edit'.tr, onPressed: onEdit!),
      children: children,
    );
  }
}

class _StepBar extends StatelessWidget {
  const _StepBar({required this.steps, required this.current});

  final List<String> steps;
  final int current;

  @override
  Widget build(BuildContext context) {
    return Column(children: [
      Row(children: [
        for (var i = 0; i < steps.length; i++) ...[
          if (i > 0) SizedBox(width: 4.sp),
          Expanded(child: Container(height: 3, decoration: BoxDecoration(color: i <= current ? appWhite : appOnDarkLine, borderRadius: BorderRadius.circular(radiusPill)))),
        ],
      ]),
      SizedBox(height: 6.sp),
      Row(children: [
        for (var i = 0; i < steps.length; i++) ...[
          if (i > 0) SizedBox(width: 4.sp),
          Expanded(child: Text(steps[i].tr.toUpperCase(), style: AppText.eyebrow.copyWith(fontSize: 10.sp, color: i == current ? appOnDark : appOnDarkFaint))),
        ],
      ]),
    ]);
  }
}

/// Nomor dan masa berlaku paspor satu penumpang, dari detail trip.
class _PassportForm extends StatefulWidget {
  const _PassportForm({this.number, this.expiry});

  final String? number;
  final String? expiry;

  @override
  State<_PassportForm> createState() => _PassportFormState();
}

class _PassportFormState extends State<_PassportForm> {
  late final _number = TextEditingController(text: widget.number);
  late DateTime? _expiry = DateTime.tryParse(widget.expiry ?? '');
  String? _error;

  @override
  void dispose() {
    _number.dispose();
    super.dispose();
  }

  void _save() {
    final n = _number.text.trim();
    if (n.isEmpty || _expiry == null) {
      setState(() => _error = 'Enter the passport number and expiry date'.tr);
      return;
    }
    Get.back(result: (n, DateFormat('yyyy-MM-dd').format(_expiry!)));
  }

  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      EssTextField(label: 'Passport number'.tr, required: true, controller: _number, error: _error),
      EssPickerRow(
        label: 'Passport expiry'.tr,
        required: true,
        value: _expiry == null ? null : DateFormat('d MMM y').format(_expiry!),
        onTap: () async {
          final today = dateOnly(DateTime.now());
          final x = await DatePickerSheet.show(title: 'Passport expiry'.tr, initial: _expiry ?? today, firstDate: today, lastDate: DateTime(today.year + 15, 12, 31));
          if (x != null) setState(() => _expiry = x);
        },
      ),
      SizedBox(height: 16.sp),
      EssButton(label: 'Save passport'.tr, onPressed: _save),
    ]);
  }
}

class _GuestResult {
  const _GuestResult({this.guest, this.remove = false});

  final TripGuest? guest;
  final bool remove;
}

/// Form tamu di bottom sheet: nama, NIK KTP (16 digit) dan telepon wajib. Paspor diisi di langkah Transport.
class _GuestForm extends StatefulWidget {
  const _GuestForm({this.guest, required this.nameTaken});

  final TripGuest? guest;
  final bool Function(String name) nameTaken;

  @override
  State<_GuestForm> createState() => _GuestFormState();
}

class _GuestFormState extends State<_GuestForm> {
  late final _name = TextEditingController(text: widget.guest?.name);
  late final _ktp = TextEditingController(text: widget.guest?.ktp);
  late final _phone = TextEditingController(text: widget.guest?.phone);
  String? _error;
  String? _ktpError;
  String? _phoneError;

  @override
  void dispose() {
    _name.dispose();
    _ktp.dispose();
    _phone.dispose();
    super.dispose();
  }

  void _save() {
    String? v(TextEditingController x) => x.text.trim().isEmpty ? null : x.text.trim();
    final ktp = _ktp.text.replaceAll(RegExp(r'\D'), '');
    setState(() {
      _error = v(_name) == null ? 'Enter the guest name'.tr : (widget.nameTaken(_name.text) ? 'Another guest has this name. Add a family name or initial.'.tr : null);
      // NIK karyawan hanya 10 digit; NIK KTP selalu 16 digit.
      _ktpError = ktp.length != 16 ? 'The KTP NIK has 16 digits'.tr : null;
      _phoneError = v(_phone) == null ? 'Enter the phone number'.tr : null;
    });
    if ([_error, _ktpError, _phoneError].any((e) => e != null)) return;
    Get.back(result: _GuestResult(guest: TripGuest(name: v(_name)!, ktp: ktp, phone: v(_phone), passport: widget.guest?.passport)));
  }

  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      EssTextField(label: 'Guest name'.tr, required: true, controller: _name, hint: 'As on KTP or passport'.tr, error: _error),
      EssTextField(label: 'KTP NIK'.tr, required: true, controller: _ktp, hint: '16-digit NIK on the ID card'.tr, keyboardType: TextInputType.number, maxLength: 16, error: _ktpError),
      EssTextField(label: 'Phone number'.tr, required: true, controller: _phone, hint: 'e.g. 0813 2222 0101'.tr, keyboardType: TextInputType.phone, error: _phoneError),
      SizedBox(height: 16.sp),
      Row(children: [
        if (widget.guest != null) ...[
          Expanded(child: EssButton(label: 'Remove'.tr, variant: EssButtonVariant.dangerOutline, onPressed: () => Get.back(result: const _GuestResult(remove: true)))),
          SizedBox(width: 10.sp),
        ],
        Expanded(child: EssButton(label: 'Save guest'.tr, onPressed: _save)),
      ]),
    ]);
  }
}
