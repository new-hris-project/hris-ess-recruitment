import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_dinas.dart';

final _day = DateFormat('yyyy-MM-dd');
String _dateTime(DateTime d, TimeOfDay t) => '${_day.format(d)} ${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}:00';

TimeOfDay? _timeOf(String? v) {
  final d = DateTime.tryParse(v ?? '');
  return d == null ? null : TimeOfDay.fromDateTime(d);
}

DateTime? _dateOf(String? v) {
  final d = DateTime.tryParse(v ?? '');
  return d == null ? null : DateTime(d.year, d.month, d.day);
}

/// Pesan setelah menyimpan: revisi naik berarti trip kembali ke approval.
String tripSavedMessage(DinasDetail before, DinasDetail? after) {
  if ((after?.revision ?? before.revision) > before.revision && after?.autoApproved != true) return 'Saved and sent for approval again'.tr;
  return (before.approvedAt ?? '').isEmpty ? 'Saved'.tr : 'Saved. Office Management can see this change.'.tr;
}

/// Tambah atau ubah satu transport pada trip yang sudah ada. [row] null = tambah; yang ditambah selalu
/// transport tambahan (bukan pesawat, tempat berupa teks), tiket utama dibuat bersama trip.
class ControllerTripTransportEdit extends GetxController {
  ControllerTripTransportEdit(this.trip, this.leg, this.row);

  final DinasDetail trip;
  final DinasLeg leg;
  final DinasTransportRow? row;
  final api = ServiceDinas();

  final loading = true.obs;
  final failed = false.obs;
  final saving = false.obs;
  final error = RxnString();
  final otherError = RxnString();
  final transportTypes = <DinasTransportType>[];
  List<DinasOption> providers = const [];

  final type = Rxn<DinasTransportType>();
  final provider = Rxn<DinasOption>();
  final isOtherProvider = false.obs;
  final otherProvider = TextEditingController();
  final fromLocation = Rxn<DinasLocation>();
  final toLocation = Rxn<DinasLocation>();
  final fromPlace = TextEditingController();
  final toPlace = TextEditingController();
  final day = Rxn<DateTime>();
  final time = Rxn<TimeOfDay>();
  final backTime = Rxn<TimeOfDay>();

  /// Sewa mobil: kapan mobil kembali ke agen, dan apakah kembali di tempat ambil.
  final dropDay = Rxn<DateTime>();
  final dropTime = Rxn<TimeOfDay>();
  final returnAtPickup = true.obs;

  /// Bus tambahan baru: pulang-pergi disimpan sebagai dua transport satu arah (api menolak `return_at` di sini).
  final roundTrip = false.obs;
  final backDay = Rxn<DateTime>();
  final note = TextEditingController();
  late final passengers = <int>{...(row?.passengerIds ?? livePassengers.map((p) => p.id))}.obs;

  bool get isExtra => row == null || row!.isExtra;
  List<DinasPassenger> get livePassengers => trip.passengers.where((p) => !p.removed).toList();
  bool get usesLocations => (type.value?.hasLocations ?? false) && (!isExtra || (type.value?.pickByCity ?? false));
  bool get hasReturn => !isExtra && trip.isRoundTrip && (type.value?.isIntercity ?? false);
  bool get isRental => type.value != null && isRentalCar(type.value!);
  bool get isExtraBus => isExtra && type.value != null && isBus(type.value!);

  /// Round trip hanya saat menambah: transport yang sudah ada adalah satu arah.
  bool get canRoundTrip => row == null && isExtraBus;
  bool get isRoundExtra => canRoundTrip && roundTrip.value;
  DateTime? get firstDay => _dateOf(leg.departureDate);
  DateTime? get lastDay => trip.windowEnd(leg);
  String get otherText => isOtherProvider.value ? otherProvider.text.trim() : '';

  @override
  void onInit() {
    _prefill();
    load();
    super.onInit();
  }

  void _prefill() {
    final r = row;
    day.value = _dateOf(r?.departureAt) ?? firstDay;
    if (r == null) return;
    time.value = _timeOf(r.departureAt);
    backTime.value = _timeOf(r.returnAt);
    fromPlace.text = r.originText ?? '';
    toPlace.text = r.destinationText ?? '';
    if (r.typeCode == 'RENTAL') {
      dropDay.value = _dateOf(r.returnAt);
      dropTime.value = _timeOf(r.returnAt);
      backTime.value = null;
      returnAtPickup.value = toPlace.text.trim().isEmpty || toPlace.text.trim() == fromPlace.text.trim();
    }
    note.text = r.note ?? '';
    if ((r.operatorRequestedCode ?? '').isNotEmpty) {
      provider.value = DinasOption(kode: r.operatorRequestedCode!, nama: r.operatorRequested ?? r.operatorRequestedCode!);
    } else if ((r.operatorRequestedText ?? '').isNotEmpty) {
      isOtherProvider.value = true;
      otherProvider.text = r.operatorRequestedText!;
    }
  }

  Future<void> load() async {
    loading.value = true;
    failed.value = false;
    final t = await api.types();
    if (t == null) {
      failed.value = true;
      loading.value = false;
      return;
    }
    transportTypes
      ..clear()
      ..addAll(t.transportTypes.where((x) => !isExtra || x.kode != 'AIRPLANE'));
    type.value = transportTypes.firstWhereOrNull((x) => x.kode == row?.typeCode) ?? transportTypes.firstOrNull;
    final r = row;
    if (r != null && usesLocations) {
      final kind = type.value!.locationType!;
      final results = await Future.wait([api.locations(leg.fromCode ?? '', locationType: kind), api.locations(leg.toCode ?? '', locationType: kind)]);
      fromLocation.value = results[0]?.firstWhereOrNull((x) => x.kode == r.originLocationCode);
      toLocation.value = results[1]?.firstWhereOrNull((x) => x.kode == r.destinationLocationCode);
    }
    loading.value = false;
  }

  void setType(DinasTransportType t) {
    if (type.value?.kode == t.kode) return;
    type.value = t;
    clearProvider();
    fromLocation.value = null;
    toLocation.value = null;
    if (!t.isIntercity) backTime.value = null;
    roundTrip.value = false;
    backDay.value = null;
    if (isExtra) backTime.value = null;
    if (!isRentalCar(t)) {
      dropDay.value = null;
      dropTime.value = null;
      returnAtPickup.value = true;
    }
    error.value = null;
  }

  void clearProvider() {
    provider.value = null;
    isOtherProvider.value = false;
    otherProvider.clear();
    otherError.value = null;
  }

  void checkOther() {
    final t = type.value;
    otherError.value = t != null && operatorExists(otherText, providers) ? operatorExistsMessage(t) : null;
  }

  void togglePassenger(int id) {
    passengers.contains(id) ? passengers.remove(id) : passengers.add(id);
  }

  String? validate() {
    final t = type.value;
    if (t == null) return 'Pick the type of transport'.tr;
    checkOther();
    if (otherError.value != null) return otherError.value;
    if (isRental) {
      if (fromPlace.text.trim().isEmpty || (!returnAtPickup.value && toPlace.text.trim().isEmpty)) {
        return returnAtPickup.value ? 'Fill in the pickup location'.tr : 'Fill in the pickup and dropoff locations'.tr;
      }
    } else if (!usesLocations && (fromPlace.text.trim().isEmpty || toPlace.text.trim().isEmpty)) {
      // Bandara / stasiun / pelabuhan tidak wajib (2026-11-17): boleh kosong, Office Management yang menentukan saat booking.
      return 'Fill in where you leave from and arrive at'.tr;
    }
    if (day.value == null || time.value == null) return isRental ? 'Pick the pickup date and time'.tr : 'Pick the date and time'.tr;
    final first = firstDay, last = lastDay;
    if ((first != null && day.value!.isBefore(first)) || (last != null && day.value!.isAfter(last))) return 'This date is outside this destination'.tr;
    if (isRental) {
      if (dropDay.value == null || dropTime.value == null) return 'Pick the dropoff date and time'.tr;
      if (last != null && dropDay.value!.isAfter(last)) return 'The dropoff date is outside this destination'.tr;
      final pick = day.value!, pt = time.value!, drop = dropDay.value!, dt = dropTime.value!;
      if (!DateTime(drop.year, drop.month, drop.day, dt.hour, dt.minute).isAfter(DateTime(pick.year, pick.month, pick.day, pt.hour, pt.minute))) {
        return 'The dropoff must be after the pickup'.tr;
      }
    }
    if (isRoundExtra) {
      if (backDay.value == null || backTime.value == null) return 'Pick the return date and time'.tr;
      if (last != null && backDay.value!.isAfter(last)) return 'The return date is outside this destination'.tr;
      final go = day.value!, gt = time.value!, back = backDay.value!, bt = backTime.value!;
      if (!DateTime(back.year, back.month, back.day, bt.hour, bt.minute).isAfter(DateTime(go.year, go.month, go.day, gt.hour, gt.minute))) {
        return 'The return must be after the departure'.tr;
      }
    }
    if (hasReturn && backTime.value == null) return 'Pick the return time'.tr;
    if (passengers.isEmpty) return 'Choose at least one passenger'.tr;
    if (isExtra) return null;
    final d = day.value!, at = time.value!;
    return trip.ticketClash(leg.seq, DateTime(d.year, d.month, d.day, at.hour, at.minute), passengers, exceptRow: row?.id);
  }

  /// Kolom yang tidak dipakai dikirim null supaya isi lamanya terhapus saat jenis transport berganti.
  Map<String, dynamic> get body {
    final back = _dateOf(leg.returnDate);
    return {
      if (row == null) 'id_destination': leg.id else 'id': row!.id,
      'kode_transport_type': type.value!.kode,
      'kode_operator_requested': provider.value?.kode,
      'operator_requested_text': otherText.isEmpty ? null : otherText,
      if (isExtra) 'is_extra': 1,
      'origin_location': usesLocations ? fromLocation.value?.kode : null,
      'destination_location': usesLocations ? toLocation.value?.kode : null,
      // Lokasi kosong: teks "Other" yang diketik saat pengajuan tetap disimpan.
      'origin_text': usesLocations ? (fromLocation.value == null ? row?.originText : null) : fromPlace.text.trim(),
      'destination_text': usesLocations ? (toLocation.value == null ? row?.destinationText : null) : (isRental && returnAtPickup.value ? fromPlace.text.trim() : toPlace.text.trim()),
      'departure_at': _dateTime(day.value!, time.value!),
      'return_at': isRental ? _dateTime(dropDay.value!, dropTime.value!) : (hasReturn && back != null ? _dateTime(back, backTime.value!) : null),
      'deskripsi': note.text.trim().isEmpty ? null : note.text.trim(),
      'passengers': [for (final id in passengers) '$id'],
    };
  }

  /// Bus pulang-pergi: perjalanan pulang, arah dibalik, pada tanggal dan jam pulang.
  Map<String, dynamic> get returnBody => {
        ...body,
        'origin_text': toPlace.text.trim(),
        'destination_text': fromPlace.text.trim(),
        'departure_at': _dateTime(backDay.value!, backTime.value!),
        'return_at': null,
      };

  Future<void> save() async {
    error.value = validate();
    if (error.value != null) return;
    saving.value = true;
    LoadingDialog.show(message: 'Saving...'.tr);
    var (done, after, message) = row == null ? await api.addTransport(body) : await api.updateTransport(body);
    if (done && isRoundExtra) {
      final (backDone, backAfter, backMessage) = await api.addTransport(returnBody);
      if (!backDone) {
        LoadingDialog.hide();
        saving.value = false;
        // Pergi sudah tersimpan; tutup layar supaya tidak tersimpan dua kali, dan minta tambah pulangnya sendiri.
        Get.back(result: true);
        CustomToast.error(backMessage.isEmpty ? 'The departure was saved, but the return failed. Add the return as another transport.'.tr : 'The departure was saved, but the return failed: @backMessage'.trWith({'backMessage': backMessage}));
        return;
      }
      after = backAfter ?? after;
    }
    LoadingDialog.hide();
    saving.value = false;
    if (!done) {
      CustomToast.error(message.isEmpty ? 'Failed to save the transport'.tr : message);
      return;
    }
    Get.back(result: true);
    CustomToast.success(tripSavedMessage(trip, after));
  }

  @override
  void onClose() {
    otherProvider.dispose();
    fromPlace.dispose();
    toPlace.dispose();
    note.dispose();
    super.onClose();
  }
}

/// Tambah atau ubah satu hotel pada trip yang sudah ada. [row] null = tambah.
class ControllerTripHotelEdit extends GetxController {
  ControllerTripHotelEdit(this.trip, this.leg, this.row);

  final DinasDetail trip;
  final DinasLeg leg;
  final DinasHotelRow? row;
  final api = ServiceDinas();

  final saving = false.obs;
  final error = RxnString();
  late final partner = (row == null || (row!.hotelCode ?? '').isNotEmpty).obs;
  late final hotel = Rxn<DinasOption>((row?.hotelCode ?? '').isEmpty ? null : DinasOption(kode: row!.hotelCode!, nama: row!.name));
  late final otherName = TextEditingController(text: row?.otherHotel ?? '');
  late final checkIn = Rxn<DateTime>(_dateOf(row?.checkIn) ?? _dateOf(leg.departureDate));
  late final checkOut = Rxn<DateTime>(_dateOf(row?.checkOut) ?? trip.windowEnd(leg));
  late final rooms = (row?.roomCount ?? TripStay.minRooms).obs;
  late final breakfast = Rxn<bool>(row?.breakfastRequested);
  late final smoking = (row?.smokingRequested ?? false).obs;
  late final note = TextEditingController(text: row?.note ?? '');
  late final guests = <int>{...(row?.passengerIds ?? trip.passengers.where((p) => !p.removed).map((p) => p.id))}.obs;

  /// Sesudah kamar dibuat, jumlahnya hanya bisa diubah OM.
  bool get roomsLocked => row?.rooms.isNotEmpty ?? false;
  DateTime? get firstDay => _dateOf(leg.departureDate);
  DateTime? get lastDay => trip.windowEnd(leg);
  String get hotelNik => trip.nik;

  void toggleGuest(int id) {
    guests.contains(id) ? guests.remove(id) : guests.add(id);
  }

  String? validate() {
    if (partner.value ? hotel.value == null : otherName.text.trim().isEmpty) return partner.value ? 'Pick the hotel'.tr : 'Type the hotel name'.tr;
    if (checkIn.value == null || checkOut.value == null || !checkOut.value!.isAfter(checkIn.value!)) return 'Check-out must be after check-in'.tr;
    final first = firstDay, last = lastDay;
    if ((first != null && checkIn.value!.isBefore(first)) || (last != null && checkOut.value!.isAfter(last))) return 'These dates are outside this destination'.tr;
    if (guests.isEmpty) return 'Pick at least one guest'.tr;
    return null;
  }

  Map<String, dynamic> get body => {
        if (row == null) 'id_destination': leg.id else 'id': row!.id,
        'kode_hotel': partner.value ? hotel.value!.kode : null,
        'hotel_lainnya': partner.value ? null : otherName.text.trim(),
        if (!roomsLocked) 'jumlah_kamar': rooms.value,
        'breakfast_requested': breakfast.value == null ? null : (breakfast.value! ? 1 : 0),
        'smoking_requested': smoking.value ? 1 : 0,
        'check_in': _day.format(checkIn.value!),
        'check_out': _day.format(checkOut.value!),
        'deskripsi': note.text.trim().isEmpty ? null : note.text.trim(),
        'passengers': [for (final id in guests) '$id'],
      };

  Future<void> save() async {
    error.value = validate();
    if (error.value != null) return;
    saving.value = true;
    LoadingDialog.show(message: 'Saving...'.tr);
    final (done, after, message) = row == null ? await api.addHotel(body) : await api.updateHotel(body);
    LoadingDialog.hide();
    saving.value = false;
    if (!done) {
      CustomToast.error(message.isEmpty ? 'Failed to save the hotel'.tr : message);
      return;
    }
    Get.back(result: true);
    CustomToast.success(tripSavedMessage(trip, after));
  }

  @override
  void onClose() {
    otherName.dispose();
    note.dispose();
    super.onClose();
  }
}
