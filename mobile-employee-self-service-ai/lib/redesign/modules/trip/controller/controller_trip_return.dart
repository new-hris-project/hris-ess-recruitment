import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_dinas.dart';

/// Tiket pulang single trip, ditambah sesudah disetujui OM: tujuan baru dari kota terakhir ke kota asal
/// (POST /dinas_request/destination). Pulang lewat tanggal akhir: tanggal akhir digeser dulu (PUT /dinas_request/header).
class ControllerTripReturn extends GetxController {
  ControllerTripReturn(this.trip);

  final DinasDetail trip;
  final api = ServiceDinas();

  final loading = true.obs;
  final failed = false.obs;
  final saving = false.obs;
  final transportTypes = <DinasTransportType>[];

  final type = Rxn<DinasTransportType>();
  final provider = Rxn<DinasOption>();

  /// Memilih "Other": teksnya boleh kosong, tapi tidak boleh sudah ada di [providers].
  final isOtherProvider = false.obs;
  final otherProvider = TextEditingController();
  List<DinasOption> providers = const [];
  final fromLocation = Rxn<DinasLocation>();
  final toLocation = Rxn<DinasLocation>();
  final day = Rxn<DateTime>();
  final time = Rxn<TimeOfDay>();
  final fromPlace = TextEditingController();
  final toPlace = TextEditingController();
  final note = TextEditingController();
  late final passengers = <int>{...livePassengers.map((p) => p.id)}.obs;
  final error = RxnString();

  List<DinasPassenger> get livePassengers => trip.passengers.where((p) => !p.removed).toList();
  DinasLeg get lastLeg => trip.activeLegs.last;
  DateTime? get firstDay => DateTime.tryParse(lastLeg.departureDate);
  DateTime? get endDay => DateTime.tryParse(trip.endDate);
  String get route => '${lastLeg.to} → ${trip.originCityName ?? '-'}';

  /// Tanggal pulang lewat tanggal akhir trip: tanggal akhirnya ikut bergeser.
  bool get movesEnd => day.value != null && endDay != null && day.value!.isAfter(endDay!);

  static final _date = DateFormat('yyyy-MM-dd');

  @override
  void onInit() {
    load();
    super.onInit();
  }

  Future<void> load() async {
    loading.value = true;
    failed.value = false;
    final t = await api.types();
    if (t == null) {
      failed.value = true;
    } else {
      transportTypes
        ..clear()
        ..addAll(t.transportTypes);
      // Mulai dari jenis transport tiket berangkat.
      final used = lastLeg.transports.where((x) => !x.canceled).map((x) => x.type);
      type.value ??= transportTypes.where((x) => used.contains(x.nama)).firstOrNull;
    }
    loading.value = false;
  }

  void setType(DinasTransportType t) {
    if (type.value?.kode == t.kode) return;
    type.value = t;
    clearProvider();
    fromLocation.value = null;
    toLocation.value = null;
    error.value = null;
  }

  void clearProvider() {
    provider.value = null;
    isOtherProvider.value = false;
    otherProvider.clear();
  }

  String get otherProviderText => isOtherProvider.value ? otherProvider.text.trim() : '';

  void togglePassenger(int id) {
    passengers.contains(id) ? passengers.remove(id) : passengers.add(id);
  }

  String? _validate() {
    final t = type.value;
    if (t == null) return 'Pick the type of transport'.tr;
    if (operatorExists(otherProviderText, providers)) return operatorExistsMessage(t);
    // Bandara / stasiun / pelabuhan tidak wajib (2026-11-17): boleh kosong, Office Management yang menentukan saat booking.
    if (!t.hasLocations && (fromPlace.text.trim().isEmpty || toPlace.text.trim().isEmpty)) {
      return 'Fill in where you leave from and arrive at'.tr;
    }
    if (day.value == null || time.value == null) return 'Pick the departure date and time'.tr;
    if (passengers.isEmpty) return 'Choose at least one passenger'.tr;
    final d = day.value!, at = time.value!;
    return trip.ticketClash(lastLeg.seq + 1, DateTime(d.year, d.month, d.day, at.hour, at.minute), passengers);
  }

  Map<String, dynamic> _body() {
    final t = type.value!;
    final d = _date.format(day.value!);
    final at = time.value!;
    return {
      'id_dinas': trip.id,
      'origin_city': lastLeg.toCode,
      'destination_city': trip.originCity,
      'departure_date': d,
      'transports': [
        {
          'kode_transport_type': t.kode,
          if (provider.value != null) 'kode_operator_requested': provider.value!.kode,
          if (otherProviderText.isNotEmpty) 'operator_requested_text': otherProviderText,
          if (t.hasLocations) ...{
            if (fromLocation.value != null) 'origin_location': fromLocation.value!.kode,
            if (toLocation.value != null) 'destination_location': toLocation.value!.kode,
          } else ...{'origin_text': fromPlace.text.trim(), 'destination_text': toPlace.text.trim()},
          'departure_at': '$d ${at.hour.toString().padLeft(2, '0')}:${at.minute.toString().padLeft(2, '0')}:00',
          if (note.text.trim().isNotEmpty) 'deskripsi': note.text.trim(),
          'passengers': [for (final id in passengers) '$id'],
        }
      ],
    };
  }

  Future<void> save() async {
    error.value = _validate();
    if (error.value != null) return;
    final shown = DateFormat('d MMM y').format(day.value!);
    final ok = await ConfirmDialog.show(
      title: trip.autoApproved ? 'Add the return?'.tr : 'Send this trip for approval again?'.tr,
      message: '@value@value2. Bookings already made stay.'.trWith({'value': movesEnd ? 'The trip end date moves to @shown. '.trWith({'shown': shown}) : '', 'value2': trip.autoApproved ? 'No approval needed, Office Management sees it next'.tr : '${trip.approverName ?? 'Your leader'} approves it again'}),
      confirmText: 'Add return'.tr,
      cancelText: 'Back'.tr,
      icon: Icons.edit_note_rounded,
    );
    if (!ok) return;

    saving.value = true;
    LoadingDialog.show(message: 'Adding return transport...'.tr);
    var changed = false;
    var (done, message) = (true, '');
    if (movesEnd) {
      (done, message) = await api.updateHeader(trip.id, {'end_date': _date.format(day.value!)});
      changed = done;
    }
    if (done) (done, message) = await api.addDestination(_body());
    LoadingDialog.hide();
    saving.value = false;

    if (!done) {
      // End date moved but the ticket was refused: leave the form open, the trip detail reloads when it closes.
      CustomToast.error(message.isEmpty ? 'Failed to add the return transport'.tr : message);
      savedEnd = savedEnd || changed;
      return;
    }
    Get.back(result: true);
    CustomToast.success('Return transport added and sent for approval'.tr);
  }

  /// Tanggal akhir sudah tersimpan walau tiketnya ditolak: halaman sebelumnya perlu dimuat ulang.
  bool savedEnd = false;

  @override
  void onClose() {
    fromPlace.dispose();
    toPlace.dispose();
    note.dispose();
    otherProvider.dispose();
    super.onClose();
  }
}
