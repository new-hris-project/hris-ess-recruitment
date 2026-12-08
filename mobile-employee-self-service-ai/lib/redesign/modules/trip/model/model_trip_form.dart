import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';

/// Business trip (canvas row 5b: Main → Transport → Hotel → Summary), dikirim ke `POST /dinas_request`.

/// Untuk siapa trip ini, dipilih pertama kali sebelum form dibuka.
/// Myself: diri sendiri. Employee: orang yang boleh dipilih pengguna ini, dari `GET /employee_option`.
/// Guest: satu atau lebih tamu.
enum TripFor {
  myself('Myself', 'You travel', Icons.person_outline_rounded),
  employee('Employee', 'Someone you can request a trip for', Icons.badge_outlined),
  guest('Guest', 'People outside the company, e.g. family', Icons.group_outlined);

  const TripFor(this._label, this._caption, this.icon);
  final String _label;
  String get label => _label.tr;
  final String _caption;
  String get caption => _caption.tr;
  final IconData icon;
}

enum TripScope { domestic, international }

/// Trip Domestic: National = antar provinsi (kota dari daftar National), Regional = di dalam satu provinsi.
/// Nilai [apiValue] dikirim sebagai domestic_area (api-employee-self-service docs/api/dinas.md).
enum TripDomesticArea {
  national('National', 'NATIONAL'),
  regional('Regional', 'REGIONAL');

  const TripDomesticArea(this._label, this.apiValue);
  final String _label;
  String get label => _label.tr;
  final String apiValue;

  static TripDomesticArea? fromApi(String? value) {
    for (final x in values) {
      if (x.apiValue == value?.toUpperCase()) return x;
    }
    return null;
  }
}

enum TripRequestType {
  transport('Transport'),
  hotel('Hotel'),
  both('Transport & hotel'),
  none('No booking');

  const TripRequestType(this._label);
  final String _label;
  String get label => _label.tr;
  bool get hasTransport => this == transport || this == both;
  bool get hasHotel => this == hotel || this == both;
}

enum TripRouteType {
  single('Single trip', 'One way. Give an estimated return date.'),
  round('Round trip', 'Out and back on one return ticket.'),
  multi('Multi trip', 'Several destinations in one trip.');

  const TripRouteType(this._label, this._caption);
  final String _label;
  String get label => _label.tr;
  final String _caption;
  String get caption => _caption.tr;
}

/// Karyawan yang mengajukan trip.
class TripPerson {
  const TripPerson({required this.nik, required this.name, this.isSelf = false});

  final String nik;
  final String name;
  final bool isSelf;

  String get initials => name.trim().split(RegExp(r'\s+')).take(2).map((w) => w.isEmpty ? '' : w[0].toUpperCase()).join();
}

/// Paspor satu penumpang, diisi di langkah Transport pada penerbangan internasional.
class TripPassport {
  final number = TextEditingController();
  DateTime? expiry;
  String? numberError;
  String? expiryError;
}

/// Tamu (bukan karyawan), hanya di trip Guest. NIK KTP (16 digit), nama dan telepon wajib.
/// NIK karyawan hanya 10 digit, jadi KTP tidak akan sama dengan NIK karyawan.
class TripGuest {
  TripGuest({required this.name, this.ktp, this.phone, TripPassport? passport}) : passport = passport ?? TripPassport();

  String name;
  String? ktp;
  String? phone;
  final TripPassport passport;

  String get initials => name.trim().split(RegExp(r'\s+')).take(2).map((w) => w.isEmpty ? '' : w[0].toUpperCase()).join();
  String get maskedKtp => (ktp ?? '').length < 8 ? (ktp ?? '') : '${ktp!.substring(0, 4)} •••• ${ktp!.substring(ktp!.length - 4)}';
}

/// Satu tujuan (dari kota → ke kota). Kota dipilih dari daftar kota server (kode + nama).
class TripDestination {
  TripDestination({this.from, this.to, this.depart, this.back});

  DinasOption? from;
  DinasOption? to;
  DateTime? depart;

  /// Round trip: tanggal pulang. Multi trip: tanggal selesai di tujuan ini (End date), kecuali tujuan yang kembali ke kota asal.
  DateTime? back;
  String? error;

  String get route => '${from?.nama ?? '-'} → ${to?.nama ?? '-'}';
}

/// Baris "Other" di daftar maskapai / penyedia; tidak pernah dikirim ke server.
const operatorOtherOption = DinasOption(kode: '__other__', nama: 'Other');

/// Baris "Other" di daftar bandara / stasiun / pelabuhan: lokasinya tidak ada di daftar. Tidak pernah dikirim ke server.
const locationOtherOption = DinasLocation(kode: '__other__', nama: 'Other');

/// Nama tanpa beda huruf besar/kecil, spasi dan tanda baca: "GARUDA-indonesia" sama dengan "Garuda Indonesia".
String normalizeName(String name) => name.toLowerCase().replaceAll(RegExp(r'[\s\p{P}\p{S}]', unicode: true), '');

/// Teks "Other" yang ternyata sudah ada di daftar.
bool operatorExists(String name, List<DinasOption> items) {
  final key = normalizeName(name);
  return key.isNotEmpty && items.any((x) => normalizeName(x.nama) == key);
}

String operatorExistsMessage(DinasTransportType type) => 'This @value already exists. Pick it from the list.'.trWith({'value': providerLabel(type).toLowerCase()});

String providerLabel(DinasTransportType type) => type.kode == 'AIRPLANE' ? 'Airline'.tr : 'Provider'.tr;

/// Hanya pesawat yang menanyakan maskapai; jenis lain tidak punya pilihan penyedia.
bool asksOperator(DinasTransportType type) => type.kode == 'AIRPLANE';

/// Sewa mobil: waktu ambil dan waktu kembali ke agen, tempat ambil dan tempat kembali (boleh sama dengan tempat ambil).
bool isRentalCar(DinasTransportType type) => type.kode == 'RENTAL';

/// Bus sebagai transport tambahan: tempat berupa kota, dan boleh pulang-pergi (Round trip).
bool isBus(DinasTransportType type) => type.kode == 'BUS';

/// Tiket untuk satu tujuan. [extras] = transport tambahan di tujuan yang sama (ke bandara, di kota tujuan, ...).
class TripTicket {
  TripTicket({required this.type, this.isExtra = false, this.date});

  DinasTransportType type;

  /// Transport tambahan: bukan pesawat, satu arah, tempat berupa teks, tanggal dipilih sendiri.
  final bool isExtra;

  /// Tanggal berangkat tiket. Tiket utama: null = sama dengan tanggal berangkat tujuannya; boleh diganti di dalam rentang tujuan itu.
  DateTime? date;
  final extras = <TripTicket>[];

  /// Maskapai / penyedia pilihan pemohon (OM menentukan yang final saat booking).
  DinasOption? operator;

  /// Memilih "Other": teksnya boleh kosong.
  bool isOtherOperator = false;
  final otherOperator = TextEditingController();
  String? otherOperatorError;

  /// Jenis yang punya daftar lokasi (bandara, stasiun, ...) memakai ini; yang lain memakai teks di bawah.
  /// Lokasi tidak wajib: boleh kosong, atau "Other" ([fromOther] / [toOther]) dengan teks bebas di [fromPlace] / [toPlace];
  /// Office Management yang menentukan lokasinya saat booking.
  DinasLocation? fromLocation;
  DinasLocation? toLocation;
  bool fromOther = false;
  bool toOther = false;

  /// Kota yang dipakai saat lokasi dipilih, supaya lokasi lama dibuang kalau kota leg diganti.
  String? fromCity;
  String? toCity;
  final fromPlace = TextEditingController();
  final toPlace = TextEditingController();
  TimeOfDay? departTime;
  TimeOfDay? backTime;

  /// Sewa mobil: kapan mobil harus kembali ke agen (dikirim sebagai `return_at`).
  DateTime? dropDate;
  TimeOfDay? dropTime;

  /// Sewa mobil: mobil dikembalikan di tempat ambil, jadi tempat kembali tidak diisi terpisah.
  bool returnAtPickup = true;

  bool get isRental => isRentalCar(type);

  /// Bus tambahan pulang-pergi: tanggal dan jam pulang dipilih sendiri. Dikirim sebagai dua transport satu arah,
  /// karena api menolak `return_at` pada transport tambahan selain sewa mobil.
  bool roundTrip = false;

  /// Tanggal pulang. Tiket utama round trip: null = tanggal pulang tujuannya; boleh lebih awal, tidak boleh sesudahnya.
  DateTime? backDate;
  bool get canRoundTrip => isExtra && isBus(type);
  bool get isRoundExtra => canRoundTrip && roundTrip;

  /// Nama penumpang di tiket ini (karyawan + tamu yang dipilih).
  final passengers = <String>{};
  final note = TextEditingController();
  String? error;

  bool get usesLocations => type.hasLocations && (!isExtra || type.pickByCity);
  /// Teks "Other" untuk lokasi yang tidak ada di daftar; kosong bila tidak dipakai.
  String get fromOtherText => fromOther ? fromPlace.text.trim() : '';
  String get toOtherText => toOther ? toPlace.text.trim() : '';
  String get fromText => usesLocations ? (fromLocation?.label ?? fromOtherText) : fromPlace.text.trim();
  String get toText => usesLocations ? (toLocation?.label ?? toOtherText) : (isRental && returnAtPickup ? fromPlace.text.trim() : toPlace.text.trim());

  /// Jenis dengan daftar lokasi: lokasi tidak wajib. Jenis lain: teks asal dan tujuan wajib.
  bool get hasPlaces => usesLocations || (fromText.isNotEmpty && toText.isNotEmpty);

  void clearLocation({required bool from}) {
    if (from) {
      fromLocation = null;
      fromCity = null;
      fromOther = false;
    } else {
      toLocation = null;
      toCity = null;
      toOther = false;
    }
  }

  String get otherOperatorText => isOtherOperator ? otherOperator.text.trim() : '';

  /// Untuk Summary: nama pilihan, teks Other, atau kosong.
  String get operatorText => operator?.nama ?? (isOtherOperator ? (otherOperatorText.isEmpty ? 'Other' : otherOperatorText) : '');
}

/// Satu hotel. Bisa lebih dari satu per trip (pindah hotel di tengah jalan).
class TripStay {
  TripStay();

  /// Multi trip: tujuan yang dipilih untuk hotel ini; hotel ada di kota tujuannya.
  TripDestination? leg;

  /// Tanggal mengikuti rute sampai pemohon mengubahnya sendiri.
  bool autoDates = true;

  bool partner = true;
  DinasOption? hotel;

  /// Kota yang dipakai saat hotel dipilih.
  String? hotelCity;
  final otherName = TextEditingController();
  DateTime? checkIn;
  DateTime? checkOut;

  /// Jumlah kamar, dikirim sebagai `jumlah_kamar`. Tipe kamar ditentukan OM per kamar setelah disetujui.
  static const minRooms = 1;
  static const maxRooms = 50;
  int rooms = minRooms;

  /// Keinginan pemohon, boleh kosong. OM mengonfirmasi sarapan per kamar.
  bool? breakfast;

  /// Kamar merokok (`smoking_requested`); default bebas rokok.
  bool smoking = false;
  final guests = <String>{};
  final note = TextEditingController();
  String? error;

  String get hotelName => partner ? (hotel?.nama ?? '-') : otherName.text.trim();
  int? get nights => checkIn == null || checkOut == null ? null : checkOut!.difference(checkIn!).inDays;
}
