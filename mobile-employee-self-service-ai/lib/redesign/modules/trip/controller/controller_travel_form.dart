import 'package:mobile_employee_self_service/redesign/helper/form_jump.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/hotel/model/model_hotel.dart';
import 'package:mobile_employee_self_service/redesign/modules/transport/model/model_transport.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_travel_history.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_travel.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

final _day = DateFormat('yyyy-MM-dd');

/// "yyyy-MM-dd HH:mm:ss" seperti appData.formatDateTime di aplikasi lama.
String apiDateTime(DateTime d, TimeOfDay t) => DateFormat('yyyy-MM-dd HH:mm:ss').format(DateTime(d.year, d.month, d.day, t.hour, t.minute));

/// Form transport untuk perjalanan yang sudah disetujui (canvas TransportForm, TripSelectSheet, PickerSheet).
class ControllerTransportForm extends GetxController {
  final isLoading = true.obs;
  final trips = <ModelTrip>[].obs;

  final trip = Rxn<ModelTrip>();
  final type = 0.obs;
  final from = Rxn<ModelCity>();
  final to = Rxn<ModelCity>();
  final date = Rxn<DateTime>();
  final time = Rxn<TimeOfDay>();
  final note = TextEditingController();
  final errors = <String, String>{}.obs;

  @override
  void onInit() {
    load();
    super.onInit();
  }

  @override
  void onClose() {
    note.dispose();
    super.onClose();
  }

  Future<void> load() async {
    isLoading.value = true;
    trips.value = await ServiceTravel().getActiveTrips() ?? [];
    isLoading.value = false;
  }

  void setCity(ModelCity c, {required bool isFrom}) {
    final other = isFrom ? to.value : from.value;
    if (other != null && other.code == c.code) {
      CustomToast.error('Departure and arrival city cannot be the same.'.tr);
      return;
    }
    (isFrom ? from : to).value = c;
    errors.remove(isFrom ? 'from' : 'to');
  }

  bool _validate() {
    errors.clear();
    if (trip.value == null) errors['trip'] = 'Pick the business trip'.tr;
    if (from.value == null) errors['from'] = 'Departure city is required'.tr;
    if (to.value == null) errors['to'] = 'Arrival city is required'.tr;
    if (date.value == null || time.value == null) errors['when'] = 'Departure date and time are required'.tr;
    return errors.isEmpty;
  }

  Future<void> submit() async {
    if (!_validate()) {
      CustomToast.error('Check the highlighted fields'.tr);
      jumpToError(errors.values);
      return;
    }
    final ok = await ConfirmDialog.show(
      title: 'Send this transport request?'.tr,
      message: '@name → @name2 · @value @value2. HR books it, then you confirm the e-Ticket.'.trWith({'name': '${from.value!.name}', 'name2': '${to.value!.name}', 'value': DateFormat('EEE d MMM').format(date.value!), 'value2': formatTime24(time.value)}),
      confirmText: 'Submit'.tr,
      cancelText: 'Check again'.tr,
      icon: transportIcon(transportTypes[type.value]),
    );
    if (!ok) return;
    LoadingDialog.show(message: 'Submitting transport request...'.tr);
    final (success, message) = await ServiceTravel().createTransport(ModelTransport(
      idDinas: trip.value!.id,
      jenisTransport: transportTypes[type.value],
      departureCity: from.value!.code,
      arrivalCity: to.value!.code,
      departureDate: apiDateTime(date.value!, time.value!),
      deskripsi: note.text.trim(),
    ));
    LoadingDialog.hide();
    if (!success) {
      CustomToast.error(message.isEmpty ? 'Failed to submit transport request'.tr : message);
      return;
    }
    Get.back();
    findOrPutController(() => ControllerTransportHistory()).load();
    CustomToast.success(message.isEmpty ? 'Transport request sent'.tr : message);
  }
}

/// Form hotel untuk perjalanan yang sudah disetujui (canvas HotelForm, HotelSheet).
class ControllerHotelForm extends GetxController {
  final isLoading = true.obs;
  final trips = <ModelTrip>[].obs;
  final hotels = <ModelHotel>[].obs;

  final trip = Rxn<ModelTrip>();
  final partner = true.obs;
  final hotel = Rxn<ModelHotel>();
  final otherName = TextEditingController();
  final start = Rxn<DateTime>();
  final end = Rxn<DateTime>();
  final note = TextEditingController();
  final errors = <String, String>{}.obs;

  @override
  void onInit() {
    load();
    super.onInit();
  }

  @override
  void onClose() {
    otherName.dispose();
    note.dispose();
    super.onClose();
  }

  Future<void> load() async {
    isLoading.value = true;
    trips.value = await ServiceTravel().getActiveTrips() ?? [];
    isLoading.value = false;
  }

  /// Hotel partner untuk trip terpilih: level jabatan, plus semua kota tujuannya kalau trip
  /// punya transport. Dimuat ulang tiap trip berganti; hotel yang sudah dipilih dikosongkan.
  Future<void> pickTrip(ModelTrip t) async {
    if (trip.value?.id == t.id) return;
    trip.value = t;
    hotel.value = null;
    hotels.clear();
    start.value = DateTime.tryParse(t.startDate ?? '');
    end.value = DateTime.tryParse(t.endDate ?? '');
    errors.remove('trip');
    LoadingDialog.show(message: 'Loading hotels...'.tr);
    final list = await ServiceTravel().getHotels(cityCodes: [for (final c in t.destinations) if (c.code != null) c.code!]);
    LoadingDialog.hide();
    if (trip.value?.id == t.id) hotels.value = list ?? [];
  }

  /// Nama kota tujuan trip terpilih untuk subjudul picker hotel; null = tanpa saring lokasi.
  String? get destinationNames {
    final names = [for (final c in trip.value?.destinations ?? const <ModelCity>[]) if (c.name != null) c.name!];
    return names.isEmpty ? null : names.join(', ');
  }

  int get nights => start.value == null || end.value == null ? 0 : end.value!.difference(start.value!).inDays;

  bool _validate() {
    errors.clear();
    if (trip.value == null) errors['trip'] = 'Pick the business trip'.tr;
    if (partner.value && hotel.value == null) errors['hotel'] = 'Pick a partner hotel, or switch to Other hotel'.tr;
    if (!partner.value && otherName.text.trim().isEmpty) errors['hotel'] = 'Write the hotel name'.tr;
    if (start.value == null || end.value == null) {
      errors['dates'] = 'Start and end date are required'.tr;
    } else if (end.value!.isBefore(start.value!)) {
      errors['dates'] = 'End date must be after the start date'.tr;
    }
    return errors.isEmpty;
  }

  Future<void> submit() async {
    if (!_validate()) {
      CustomToast.error('Check the highlighted fields'.tr);
      jumpToError(errors.values);
      return;
    }
    final name = partner.value ? hotel.value!.name : otherName.text.trim();
    final ok = await ConfirmDialog.show(
      title: 'Send this hotel request?'.tr,
      message: '$name · ${Format.dateRange(_day.format(start.value!), _day.format(end.value!))} · ${Format.nights(nights)}. ${'HR books it and sends the e-Voucher for you to confirm.'.tr}',
      confirmText: 'Submit'.tr,
      cancelText: 'Check again'.tr,
      icon: Icons.hotel_outlined,
    );
    if (!ok) return;
    LoadingDialog.show(message: 'Submitting accommodation request...'.tr);
    final (success, message) = await ServiceTravel().createAccommodation(ModelAccommodation(
      idDinas: trip.value!.id,
      kodeHotel: partner.value ? hotel.value?.code : null,
      hotelLainnya: partner.value ? null : otherName.text.trim(),
      startDate: _day.format(start.value!),
      endDate: _day.format(end.value!),
      deskripsi: note.text.trim(),
    ));
    LoadingDialog.hide();
    if (!success) {
      CustomToast.error(message.isEmpty ? 'Failed to submit hotel request'.tr : message);
      return;
    }
    Get.back();
    findOrPutController(() => ControllerHotelHistory()).load();
    CustomToast.success(message.isEmpty ? 'Hotel request sent'.tr : message);
  }
}
