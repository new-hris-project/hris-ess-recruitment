import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

/// Business trip baru (api-employee-self-service `dinas_request/*`, docs/api/dinas.md).

bool _flag(dynamic v) => v == true || v == 1 || v == '1';
List<Map<String, dynamic>> _maps(dynamic v) => [for (final x in (v as List? ?? const [])) if (x is Map<String, dynamic>) x];

/// Satu pilihan master (kode + nama).
class DinasOption {
  const DinasOption({required this.kode, required this.nama, this.provinceCode, this.provinceName, this.includes});

  final String kode;
  final String nama;

  /// Kota dari GET /get_city: provinsinya (kode_provinsi / nama_provinsi).
  final String? provinceCode;
  final String? provinceName;

  /// Pencarian National dengan nama kabupaten ("ketapang"): kabupaten yang cocok di provinsi kota ini.
  final String? includes;

  factory DinasOption.fromJson(Map<String, dynamic> j) => DinasOption(kode: asString(j['kode']) ?? '', nama: asString(j['nama']) ?? '');
}

/// Provinsi untuk trip Regional, dari GET /get_province.
class DinasProvince {
  const DinasProvince({required this.kode, required this.nama, this.cityCount = 0});

  final String kode;
  final String nama;

  /// Kota dan kabupaten yang bisa dipilih di trip Regional provinsi ini.
  final int cityCount;

  factory DinasProvince.fromJson(Map<String, dynamic> j) =>
      DinasProvince(kode: asString(j['kode']) ?? '', nama: asString(j['nama']) ?? '', cityCount: asInt(j['jumlah_kota']) ?? 0);
}

class DinasRouteType {
  const DinasRouteType({required this.kode, required this.nama, required this.isRoundTrip, required this.endDateEstimable, required this.minLegs, required this.mustReturnToOrigin});

  final String kode;
  final String nama;
  final bool isRoundTrip;
  final bool endDateEstimable;
  final int minLegs;
  final bool mustReturnToOrigin;

  factory DinasRouteType.fromJson(Map<String, dynamic> j) => DinasRouteType(
        kode: asString(j['kode']) ?? '',
        nama: asString(j['nama']) ?? '',
        isRoundTrip: _flag(j['is_round_trip']),
        endDateEstimable: _flag(j['end_date_estimable']),
        minLegs: asInt(j['min_legs']) ?? 1,
        mustReturnToOrigin: _flag(j['must_return_to_origin']),
      );
}

class DinasTripType {
  const DinasTripType({required this.kode, required this.nama, required this.isInternational});

  final String kode;
  final String nama;
  final bool isInternational;

  factory DinasTripType.fromJson(Map<String, dynamic> j) => DinasTripType(kode: asString(j['kode']) ?? '', nama: asString(j['nama']) ?? '', isInternational: _flag(j['is_international']));
}

class DinasRequestType {
  const DinasRequestType({required this.kode, required this.nama, required this.allowHotel, required this.allowTicket});

  final String kode;
  final String nama;
  final bool allowHotel;
  final bool allowTicket;

  factory DinasRequestType.fromJson(Map<String, dynamic> j) =>
      DinasRequestType(kode: asString(j['kode']) ?? '', nama: asString(j['nama']) ?? '', allowHotel: _flag(j['allow_hotel']), allowTicket: _flag(j['allow_ticket']));
}

/// Jenis transport. [locationType] terisi = asal / tujuan dipilih dari daftar lokasi (bandara, stasiun, ...); kosong = teks bebas.
class DinasTransportType {
  const DinasTransportType({required this.kode, required this.nama, required this.isIntercity, this.locationType});

  final String kode;
  final String nama;
  final bool isIntercity;

  /// Judul kartu di form: taksi dan sewa mobil tidak punya tiket.
  String get ticketWord => isIntercity ? 'Ticket'.tr : nama;
  final String? locationType;

  bool get hasLocations => locationType != null && locationType!.isNotEmpty;

  /// Stasiun dan pelabuhan dipilih dari daftar per kota (TripLocationSheet); bandara dari daftar kota tujuan.
  bool get pickByCity => locationType == 'STATION' || locationType == 'PORT';

  /// Kata untuk label "From airport" dst.
  String get placeWord => switch (locationType) {
        'AIRPORT' => 'airport',
        'STATION' => 'station',
        'PORT' => 'port',
        'BUS_TERM' => 'bus terminal'.tr,
        _ => 'place',
      };

  factory DinasTransportType.fromJson(Map<String, dynamic> j) =>
      DinasTransportType(kode: asString(j['kode']) ?? '', nama: asString(j['nama']) ?? '', isIntercity: _flag(j['is_intercity']), locationType: asString(j['kode_location_type']));
}

/// Orang yang boleh dipilih pengguna ini (GET /employee_option). Admin yang menentukan pasangannya.
class DinasEmployee {
  const DinasEmployee({required this.nik, required this.nama, this.goldenTicket = false});

  final String nik;
  final String nama;

  /// Hanya pratinjau di form. Status sebenarnya datang dari server sesudah submit.
  final bool goldenTicket;

  factory DinasEmployee.fromJson(Map<String, dynamic> j) => DinasEmployee(nik: asString(j['nik']) ?? '', nama: asString(j['nama']) ?? '', goldenTicket: _flag(j['is_golden_ticket']));

  /// Daftar server ikut memuat pengguna itu sendiri; Employee hanya untuk orang lain.
  static List<DinasEmployee> others(Iterable<DinasEmployee> list, String? selfNik) => [
        for (final x in list)
          if (x.nik != selfNik) x,
      ];
}

/// GET /dinas_request/types
class DinasTypes {
  const DinasTypes({this.tripTypes = const [], this.routeTypes = const [], this.requestTypes = const [], this.transportTypes = const [], this.roomTypes = const []});

  final List<DinasTripType> tripTypes;
  final List<DinasRouteType> routeTypes;
  final List<DinasRequestType> requestTypes;
  final List<DinasTransportType> transportTypes;
  final List<DinasOption> roomTypes;

  factory DinasTypes.fromJson(Map<String, dynamic> j) => DinasTypes(
        tripTypes: _maps(j['trip_types']).map(DinasTripType.fromJson).toList(),
        routeTypes: _maps(j['route_types']).map(DinasRouteType.fromJson).toList(),
        requestTypes: _maps(j['request_types']).map(DinasRequestType.fromJson).toList(),
        transportTypes: _maps(j['transport_types']).map(DinasTransportType.fromJson).toList(),
        roomTypes: _maps(j['room_types']).map(DinasOption.fromJson).toList(),
      );

  DinasTripType? trip({required bool international}) {
    for (final t in tripTypes) {
      if (t.isInternational == international) return t;
    }
    return null;
  }

  DinasRouteType? route({bool round = false, bool single = false}) {
    for (final r in routeTypes) {
      if (round && r.isRoundTrip) return r;
      if (single && !r.isRoundTrip && r.endDateEstimable) return r;
      if (!round && !single && !r.isRoundTrip && !r.endDateEstimable) return r;
    }
    return null;
  }

  DinasRequestType? request({required bool ticket, required bool hotel}) {
    for (final r in requestTypes) {
      if (r.allowTicket == ticket && r.allowHotel == hotel) return r;
    }
    return null;
  }

  DinasTransportType? transport(String? kode) {
    for (final t in transportTypes) {
      if (t.kode == kode) return t;
    }
    return null;
  }
}

/// Bandara / stasiun / terminal / pelabuhan.
class DinasLocation {
  const DinasLocation({required this.kode, required this.nama, this.shortCode});

  final String kode;
  final String nama;
  final String? shortCode;

  String get label => (shortCode ?? '').isEmpty ? nama : '$nama ($shortCode)';

  factory DinasLocation.fromJson(Map<String, dynamic> j) => DinasLocation(kode: asString(j['kode']) ?? '', nama: asString(j['nama']) ?? '', shortCode: asString(j['short_code']));
}

/// Baris GET /dinas_request.
class DinasTripItem {
  const DinasTripItem({
    required this.id,
    required this.status,
    required this.startDate,
    required this.endDate,
    required this.purpose,
    required this.route,
    required this.requestType,
    required this.hasTransport,
    required this.hasHotel,
    required this.employeeTravels,
    required this.guestCount,
    required this.nik,
    this.employeeName,
    this.isRequester = false,
    this.ongoing = false,
    this.approvedAt,
    this.badges = const [],
    this.routeType = '',
    this.endEstimated = false,
  });

  /// "Round trip" / "Single trip" / "Multi trip" (`nama_route_type`) dan tanggal selesai masih perkiraan.
  final String routeType;
  final bool endEstimated;

  final String id;
  final String status;

  /// Teks badge dari server (`badges`), di samping [status].
  final List<String> badges;
  final String startDate;
  final String endDate;
  final String purpose;
  final String route;
  final String requestType;

  /// Trip ini punya transport / hotel aktif. Nama [requestType] tidak bisa dipakai: tipe tanpa booking juga menyebut keduanya.
  final bool hasTransport;
  final bool hasHotel;
  final bool employeeTravels;
  final int guestCount;
  final String nik;
  final String? employeeName;
  final bool isRequester;
  final bool ongoing;
  final String? approvedAt;

  factory DinasTripItem.fromJson(Map<String, dynamic> j) => DinasTripItem(
        id: asString(j['id']) ?? '',
        status: asString(j['status']) ?? '',
        badges: [..._badges(j['badges'], j['reschedule_rejected_sides']), ..._bookingBadges(j)],
        startDate: asString(j['start_date']) ?? '',
        endDate: asString(j['end_date']) ?? '',
        purpose: asString(j['purpose']) ?? '',
        route: asString(j['route']) ?? '',
        requestType: asString(j['nama_request_type']) ?? '',
        hasTransport: _flag(j['is_transport']),
        hasHotel: _flag(j['is_hotel']),
        employeeTravels: j['employee_travels'] == null ? true : _flag(j['employee_travels']),
        guestCount: asInt(j['guest_count']) ?? 0,
        nik: asString(j['nik']) ?? '',
        employeeName: asString(j['nama_employee']),
        isRequester: _flag(j['is_requester']),
        ongoing: _flag(j['is_ongoing']),
        approvedAt: asString(j['approved_at']),
        routeType: asString(j['nama_route_type']) ?? '',
        endEstimated: _flag(j['end_date_estimated']),
      );

  /// Bentuk lama supaya riwayat dan Requests memakai kartu yang sama. Awalan id "DNS/" menandai trip baru.
  ModelTrip toModelTrip() => ModelTrip(
        id: id,
        purpose: purpose,
        startDate: startDate,
        endDate: endDate,
        status: status,
        isTransport: hasTransport,
        isHotel: hasHotel,
        destination: route,
        isNewFlow: true,
        badges: badges,
        routeType: routeType,
        endEstimated: endEstimated,
        ongoing: ongoing,
      );
}

/// `reschedule_rejected_sides` (transport / hotel) menyebut item yang ditolak di badge "Reschedule Rejected", supaya badge tidak
/// terbaca seolah reschedule item lain ikut ditolak. Server lama (tanpa field ini) atau dua sisi: teks badge tetap.
List<String> _badges(dynamic j, [dynamic sides]) {
  if (j is! List) return const [];
  final side = sides is List && sides.length == 1 ? '${sides.first}' : null;
  final label = switch (side) { 'transport' => tripBadgeRescheduleRejectedTransport, 'hotel' => tripBadgeRescheduleRejectedHotel, _ => null };
  return [for (final x in j) '$x' == tripBadgeRescheduleRejected && label != null ? label : '$x'];
}

const tripBadgeRescheduleRejected = 'Reschedule Rejected';
const tripBadgeRescheduleRejectedTransport = 'Transport Reschedule Rejected';
const tripBadgeRescheduleRejectedHotel = 'Hotel Reschedule Rejected';

/// Badge yang menunggu tindakan, dari `transport_summary` / `hotel_summary` di daftar:
/// booking OM menunggu diterima, dan refund (pembatalan ke supplier) yang masih diurus OM.
const tripBadgeCheckBooking = 'Check your booking';
const tripBadgeRefund = 'Refund in progress';

/// Pembatalan trip menunggu atasan atau OM (`cancellation_pending` di baris daftar).
const tripBadgeCancelPending = 'Cancellation pending';

/// Reschedule terbuka (`reschedule_open` di ringkasan): menunggu atasan, atau OM yang mengurus.
const tripBadgeRescheduleLeader = 'Reschedule with your leader';
const tripBadgeRescheduleOm = 'Reschedule with Office Management';

List<String> _bookingBadges(Map<String, dynamic> j) {
  final sides = [j['transport_summary'], j['hotel_summary']].whereType<Map>();
  int open(String key) => sides.fold(0, (n, s) => n + (asInt((s['reschedule_open'] as Map?)?[key]) ?? 0));
  // Booking baru dari reschedule yang menunggu jawaban juga "Check your booking".
  final waiting = sides.any((s) => (asInt((s['counts'] as Map?)?['waiting_acceptance']) ?? 0) > 0) || open('waiting_acceptance') > 0;
  final refund = sides.any((s) => _flag(s['supplier_follow_up']));
  return [
    if (_flag(j['cancellation_pending'])) tripBadgeCancelPending,
    if (waiting) tripBadgeCheckBooking,
    if (open('waiting_superior') > 0) tripBadgeRescheduleLeader,
    if (open('waiting_om') > 0) tripBadgeRescheduleOm,
    if (refund) tripBadgeRefund,
  ];
}

/// Status trip baru ke AppStatus: Pending Superior / Pending OM → Pending; "Finished" (trip ditutup) → Closed.
AppStatus dinasStatus(String? status) {
  final s = (status ?? '').toLowerCase();
  if (s.startsWith('pending')) return AppStatus.pending;
  return AppStatus.fromApi(status);
}

class DinasPassenger {
  const DinasPassenger({required this.id, required this.isEmployee, required this.name, this.nik, this.ktp, this.phone, this.passport, this.passportExpiry, this.removed = false});

  final int id;
  final bool isEmployee;
  final String name;
  final String? nik;
  final String? ktp;
  final String? phone;
  final String? passport;
  final String? passportExpiry;
  final bool removed;

  factory DinasPassenger.fromJson(Map<String, dynamic> j) => DinasPassenger(
        id: asInt(j['id']) ?? 0,
        isEmployee: j['passenger_type'] == 'employee',
        name: asString(j['nama']) ?? '-',
        nik: asString(j['nik']),
        ktp: asString(j['guest_ktp']),
        phone: asString(j['guest_phone']),
        passport: asString(j['passport_number']),
        passportExpiry: asString(j['passport_expiry']),
        removed: j['canceled_at'] != null,
      );
}

/// Satu file booking / tiket (`booking_files[]`, `ticket_files[]`). [name] = nama asli file.
class DinasFile {
  const DinasFile(this.path, this.name, {this.group, this.upload});

  final String path;
  final String name;

  /// Upload asal file booking (`group` dari API): booking, reschedule, updated_offer. Null = server lama / file tiket.
  final String? group;

  /// Nomor upload file booking (1, 2, ...); yang terbesar = penawaran yang sedang berlaku. Null = server lama.
  final int? upload;

  /// File booking penawaran terakhir: OM menambah file ke round yang sama saat rebook / reschedule, file lama tetap tercatat.
  /// Server lama tanpa nomor upload: semua file.
  static List<DinasFile> latest(List<DinasFile> files) {
    final uploads = files.map((f) => f.upload).whereType<int>();
    if (uploads.isEmpty) return files;
    final last = uploads.reduce((a, b) => a > b ? a : b);
    return [for (final f in files) if (f.upload == last) f];
  }

  /// Daftar dari API; trip lama tanpa daftar memakai kolom lama [fallback].
  static List<DinasFile> listOf(dynamic json, String? fallback) {
    final list = [
      if (json is List)
        for (final f in json.whereType<Map>())
          if ((asString(f['file_path']) ?? '').isNotEmpty)
            DinasFile(asString(f['file_path'])!, asString(f['file_name']) ?? asString(f['file_path'])!.split('/').last,
                group: asString(f['group']), upload: asInt(f['upload'])),
    ];
    if (list.isEmpty && (fallback ?? '').isNotEmpty) list.add(DinasFile(fallback!, fallback.split('/').last));
    return list;
  }
}

/// Satu penumpang pada satu baris transport / hotel: nomor tiket / booking, harga, file.
class DinasRowPassenger {
  const DinasRowPassenger({required this.name, this.passengerId, this.number, this.price, this.filePath, this.ticketFiles = const [], this.issued = false, this.removed = false, this.refundFee, this.refundAmount, this.rescheduleFee, this.rental});

  /// Mobil dan driver dari OM saat Issue; null untuk transport lain dan sewa mobil yang belum terbit.
  final DinasRentalInfo? rental;

  /// Biaya refund dari supplier dan uang yang kembali ke perusahaan (harga - biaya), diisi OM saat refund selesai.
  final num? refundFee;
  final num? refundAmount;

  /// Biaya reschedule dari agen (`biaya_reschedule`), diisi OM saat memproses reschedule; berlaku untuk tiap penumpang tiket ini.
  final num? rescheduleFee;

  /// Id penumpang trip (`id_passenger`), bukan id baris penghubung.
  final int? passengerId;
  final String name;
  final String? number;
  final num? price;
  final String? filePath;

  /// Semua file tiket / voucher penumpang ini.
  final List<DinasFile> ticketFiles;
  final bool issued;
  final bool removed;

  factory DinasRowPassenger.fromJson(Map<String, dynamic> j, String numberKey) => DinasRowPassenger(
        name: asString(j['nama']) ?? '-',
        passengerId: asInt(j['id_passenger']),
        number: asString(j[numberKey]),
        price: asNum(j['harga']),
        filePath: asString(j['file_path']),
        ticketFiles: DinasFile.listOf(j['ticket_files'], asString(j['file_path'])),
        issued: j['issued_at'] != null,
        removed: _flag(j['passenger_removed']),
        refundFee: asNum(j['biaya_refund']),
        refundAmount: asNum(j['harga_refund']),
        rescheduleFee: asNum(j['biaya_reschedule']),
        rental: DinasRentalInfo.fromJson(j),
      );
}

/// Data sewa mobil yang diisi OM di form Issue Rental Car (`rental_*`, `harga_tambahan`; 2026-12-16).
class DinasRentalInfo {
  const DinasRentalInfo({this.carType, this.plate, this.driver, this.driverPhone, this.email, this.note, this.additionalPrice});

  final String? carType;
  final String? plate;
  final String? driver;
  final String? driverPhone;
  final String? email;
  final String? note;
  final num? additionalPrice;

  /// Null kalau server tidak mengirim atau OM belum mengisi apa pun.
  static DinasRentalInfo? fromJson(Map<String, dynamic> j) {
    String? text(String key) {
      final value = (asString(j[key]) ?? '').trim();
      return value.isEmpty ? null : value;
    }

    final info = DinasRentalInfo(
      carType: text('rental_tipe_mobil'),
      plate: text('rental_plat_nomor'),
      driver: text('rental_nama_driver'),
      driverPhone: text('rental_hp_driver'),
      email: text('rental_email'),
      note: text('rental_catatan'),
      additionalPrice: asNum(j['harga_tambahan']),
    );
    return info.rows.isEmpty && info.additionalPrice == null ? null : info;
  }

  /// Semua penumpang sudah punya data mobil yang sama persis.
  static bool sameFor(List<DinasRowPassenger> people) {
    final cars = {for (final p in people) p.rental?.rows.join('|') ?? ''};
    return cars.length == 1 && cars.single.isNotEmpty;
  }

  /// Label (kunci terjemahan) dan nilai yang terisi, urut seperti di form OM.
  List<(String, String)> get rows => [
        for (final (label, value) in [('Car type', carType), ('Car plate no.', plate), ('Driver', driver), ('Driver phone', driverPhone), ('Rental email', email), ('Rental notes', note)])
          if (value != null) (label, value),
      ];
}

/// `completed_booking_cancellation`: refund / pembatalan ke supplier yang sudah diselesaikan OM.
class DinasRefund {
  const DinasRefund({this.option, this.note, this.filePath, this.decidedAt});

  /// "money" atau "voucher"; null kalau belum ada tiket (booking saja dibatalkan).
  final String? option;
  final String? note;
  final String? filePath;
  final String? decidedAt;

  static DinasRefund? fromJson(dynamic j) => j is Map
      ? DinasRefund(option: asString(j['refund_option']), note: asString(j['decided_reason']), filePath: asString(j['cancellation_file_path']), decidedAt: asString(j['decided_at']))
      : null;
}

/// `after_issue_request`: reschedule yang masih berjalan pada baris Issued. Baris tetap memegang tanggal lama sampai tiket baru terbit,
/// jadi tanggal dan file baru hanya ada di sini.
class DinasReschedule {
  const DinasReschedule({required this.status, this.departureAt, this.returnAt, this.checkIn, this.checkOut, this.bookingFile, this.fee});

  final String status;
  final String? departureAt;
  final String? returnAt;
  final String? checkIn;
  final String? checkOut;

  /// File booking baru dari OM. Null sampai OM memesan.
  final String? bookingFile;

  /// Biaya reschedule per penumpang dari OM (`biaya_reschedule`). Null sampai OM memprosesnya.
  final num? fee;

  static DinasReschedule? fromJson(dynamic j) {
    if (j is! Map) return null;
    final dates = j['new_dates'] is Map ? j['new_dates'] as Map : const {};
    final offer = j['offer'] is Map ? j['offer'] as Map : const {};
    return DinasReschedule(
      status: asString(j['status']) ?? '',
      departureAt: asString(dates['departure_at']),
      returnAt: asString(dates['return_at']),
      checkIn: asString(dates['check_in']),
      checkOut: asString(dates['check_out']),
      bookingFile: asString(offer['booking_file_path']),
      fee: asNum(j['biaya_reschedule']),
    );
  }

  String get label => switch (status) {
        'waiting_superior' => 'Reschedule is waiting for your leader.'.tr,
        'waiting_om' => 'Reschedule is waiting for Office Management.'.tr,
        'booking' => 'Office Management is booking the new ticket.'.tr,
        'waiting_confirmation' => 'The new booking is waiting for your answer.'.tr,
        'issuing' => 'Accepted. Office Management is issuing the new ticket.'.tr,
        _ => 'Reschedule is in progress.'.tr,
      };
}

/// `capabilities` per baris transport / hotel. Tombol di app mengikuti ini; server tetap memeriksa ulang.
class DinasRowCapabilities {
  const DinasRowCapabilities({this.canEditBooked = false, this.canRequestCancellation = false, this.canRequestReschedule = false, this.canConfirm = false});

  /// Baris Booked boleh diubah. Tidak dikirim = tidak boleh.
  final bool canEditBooked;
  final bool canRequestCancellation;
  final bool canRequestReschedule;

  /// Pengguna ini boleh menerima atau menolak booking dari OM.
  final bool canConfirm;

  factory DinasRowCapabilities.fromJson(dynamic j) {
    if (j is! Map) return const DinasRowCapabilities();
    return DinasRowCapabilities(canEditBooked: _flag(j['can_edit']), canRequestCancellation: _flag(j['can_request_booking_cancellation']), canRequestReschedule: _flag(j['can_request_reschedule']), canConfirm: _flag(j['can_confirm']));
  }
}

class DinasTransportRow {
  const DinasTransportRow({
    required this.id,
    required this.type,
    required this.from,
    required this.to,
    required this.departureAt,
    required this.status,
    required this.passengers,
    this.returnAt,
    this.typeCode,
    this.operatorRequestedCode,
    this.operatorRequestedText,
    this.originLocationCode,
    this.destinationLocationCode,
    this.originText,
    this.destinationText,
    this.isExtra = false,
    this.idRound,
    this.offerVersion,
    this.confirmationStatus,
    this.cancellationPending = false,
    this.refund,
    this.changePending = false,
    this.reschedule,
    this.rescheduleRejected = false,
    this.rescheduleRejectedReason,
    this.rescheduleUnavailableReason,
    this.refundRejectedReason,
    this.capabilities = const DinasRowCapabilities(),
    this.operatorRequested,
    this.operator,
    this.travelAgent,
    this.flightNumber,
    this.orderDate,
    this.note,
    this.bookingFile,
    this.bookingFiles = const [],
    this.outOfRange = false,
    this.canceled = false,
  });

  final int id;
  final String? typeCode;
  final String? operatorRequestedCode;
  final String? operatorRequestedText;
  final String? originLocationCode;
  final String? destinationLocationCode;
  final String? originText;
  final String? destinationText;

  /// Transport tambahan di tujuan ini, bukan tiket utama.
  final bool isExtra;
  final int? idRound;
  final int? offerVersion;
  final String? confirmationStatus;
  final bool cancellationPending;

  /// Refund yang sudah selesai (OM), atau null.
  final DinasRefund? refund;

  /// Perubahan requester pada baris Booked, menunggu penawaran baru dari OM. Booking lama tetap aktif.
  final bool changePending;
  final DinasReschedule? reschedule;

  /// `reschedule_rejected`: atasan menolak reschedule baris ini; booking tetap, baris ini tidak bisa di-reschedule lagi.
  final bool rescheduleRejected;
  final String? rescheduleRejectedReason;

  /// `reschedule_unavailable`: OM menjawab request reschedule terakhir baris ini "not available" (null = tidak ada). Isinya alasan OM ('' bila kosong).
  final String? rescheduleUnavailableReason;

  /// `refund_rejected`: OM menolak refund terakhir baris ini; booking tetap berlaku, boleh mengajukan lagi.
  final String? refundRejectedReason;
  final DinasRowCapabilities capabilities;
  final String type;
  final String from;
  final String to;
  final String departureAt;
  final String? returnAt;
  final String status;
  final String? operatorRequested;
  final String? operator;
  final String? travelAgent;

  /// Nomor penerbangan dari OM saat Book (`flight_number`), hanya pesawat; null sampai diisi.
  final String? flightNumber;

  /// Tanggal OM memesan tiket (`tanggal_pesan`).
  final String? orderDate;
  final String? note;
  final String? bookingFile;

  /// Semua file booking ronde ini, dengan nama aslinya.
  final List<DinasFile> bookingFiles;
  final bool outOfRange;
  final bool canceled;
  final List<DinasRowPassenger> passengers;

  Iterable<int> get passengerIds => passengers.where((p) => !p.removed).map((p) => p.passengerId).whereType<int>();

  factory DinasTransportRow.fromJson(Map<String, dynamic> j) {
    String place(String loc, String text) {
      final name = asString(j['short_code_$loc']) ?? asString(j['nama_$loc']);
      return (name ?? '').isNotEmpty ? name! : (asString(j[text]) ?? '-');
    }

    return DinasTransportRow(
      id: asInt(j['id']) ?? 0,
      typeCode: asString(j['kode_transport_type']),
      operatorRequestedCode: asString(j['kode_operator_requested']),
      operatorRequestedText: asString(j['operator_requested_text']),
      originLocationCode: asString(j['origin_location']),
      destinationLocationCode: asString(j['destination_location']),
      originText: asString(j['origin_text']),
      destinationText: asString(j['destination_text']),
      isExtra: _flag(j['is_extra']),
      idRound: asInt(j['id_current_booking_round']),
      offerVersion: asInt(j['offer_version']),
      confirmationStatus: asString(j['confirmation_status']),
      cancellationPending: j['booking_cancellation'] != null,
      refund: DinasRefund.fromJson(j['completed_booking_cancellation']),
      changePending: j['pending_change'] != null,
      reschedule: DinasReschedule.fromJson(j['after_issue_request']),
      rescheduleRejected: j['reschedule_rejected'] is Map,
      rescheduleRejectedReason: j['reschedule_rejected'] is Map ? asString(j['reschedule_rejected']['reason']) : null,
      rescheduleUnavailableReason: j['reschedule_unavailable'] is Map ? (asString(j['reschedule_unavailable']['reason']) ?? '') : null,
      refundRejectedReason: j['refund_rejected'] is Map ? (asString(j['refund_rejected']['reason']) ?? '') : null,
      capabilities: DinasRowCapabilities.fromJson(j['capabilities']),
      type: asString(j['nama_transport_type']) ?? '-',
      from: place('origin_location', 'origin_text'),
      to: place('destination_location', 'destination_text'),
      departureAt: asString(j['departure_at']) ?? '',
      returnAt: asString(j['return_at']),
      status: asString(j['status']) ?? 'Pending',
      operatorRequested: asString(j['nama_operator_requested']) ?? asString(j['operator_requested_text']),
      operator: asString(j['nama_operator']),
      travelAgent: asString(j['nama_travel_agent']),
      flightNumber: asString(j['flight_number']),
      orderDate: asString(j['tanggal_pesan']),
      note: asString(j['deskripsi']),
      bookingFile: asString(j['booking_file_path']),
      bookingFiles: DinasFile.listOf(j['booking_files'], asString(j['booking_file_path'])),
      outOfRange: _flag(j['out_of_range']),
      canceled: j['canceled_at'] != null,
      passengers: _maps(j['passengers']).map((p) => DinasRowPassenger.fromJson(p, 'nomor_tiket')).toList(),
    );
  }
}

class DinasHotelRow {
  const DinasHotelRow({
    required this.id,
    required this.name,
    required this.checkIn,
    required this.checkOut,
    required this.status,
    required this.passengers,
    this.hotelCode,
    this.partner = false,
    this.otherHotel,
    this.idRound,
    this.offerVersion,
    this.confirmationStatus,
    this.cancellationPending = false,
    this.refund,
    this.changePending = false,
    this.reschedule,
    this.rescheduleRejected = false,
    this.rescheduleRejectedReason,
    this.rescheduleUnavailableReason,
    this.refundRejectedReason,
    this.capabilities = const DinasRowCapabilities(),
    this.roomCount,
    this.rooms = const [],
    this.orderDate,
    this.glNumber,
    this.travelAgent,
    this.roomRequested,
    this.breakfastRequested,
    this.smokingRequested,
    this.room,
    this.breakfastIncluded,
    this.note,
    this.bookingFile,
    this.bookingFiles = const [],
    this.outOfRange = false,
    this.canceled = false,
  });

  final int id;
  final String name;
  final String? hotelCode;

  /// `hotel_kerja_sama`: hotel dari master. OM mengirim Guarantee Letter, tanpa konfirmasi pemohon; harga menyusul dari invoice.
  final bool partner;
  final String? otherHotel;
  final int? idRound;
  final int? offerVersion;
  final String? confirmationStatus;
  final bool cancellationPending;

  /// Refund yang sudah selesai (OM), atau null.
  final DinasRefund? refund;

  /// Perubahan requester pada baris Booked, menunggu penawaran baru dari OM. Booking lama tetap aktif.
  final bool changePending;
  final DinasReschedule? reschedule;

  /// `reschedule_rejected`: atasan menolak reschedule baris ini; booking tetap, baris ini tidak bisa di-reschedule lagi.
  final bool rescheduleRejected;
  final String? rescheduleRejectedReason;

  /// `reschedule_unavailable`: OM menjawab request reschedule terakhir baris ini "not available" (null = tidak ada). Isinya alasan OM ('' bila kosong).
  final String? rescheduleUnavailableReason;

  /// `refund_rejected`: OM menolak refund terakhir baris ini; booking tetap berlaku, boleh mengajukan lagi.
  final String? refundRejectedReason;
  final DinasRowCapabilities capabilities;

  /// `jumlah_kamar`. Null bila server belum mengirimnya.
  final int? roomCount;

  /// Kosong sampai trip disetujui final. Trip lama tetap memakai [room] dan [breakfastIncluded].
  final List<DinasHotelRoom> rooms;

  /// Tanggal OM memesan hotel (`tanggal_pesan`).
  final String? orderDate;
  final String? glNumber;

  /// Agen yang dipakai OM (`nama_travel_agent`), bisa null.
  final String? travelAgent;
  final String checkIn;
  final String checkOut;
  final String status;
  final String? roomRequested;
  final bool? breakfastRequested;

  /// Keinginan pemohon: kamar merokok atau bebas rokok.
  final bool? smokingRequested;
  final String? room;

  /// null = OM belum mengonfirmasi (bukan "tanpa sarapan").
  final bool? breakfastIncluded;
  final String? note;
  final String? bookingFile;

  /// Semua file booking ronde ini, dengan nama aslinya.
  final List<DinasFile> bookingFiles;
  final bool outOfRange;
  final bool canceled;
  final List<DinasRowPassenger> passengers;

  Iterable<int> get passengerIds => passengers.where((p) => !p.removed).map((p) => p.passengerId).whereType<int>();

  factory DinasHotelRow.fromJson(Map<String, dynamic> j) => DinasHotelRow(
        id: asInt(j['id']) ?? 0,
        hotelCode: asString(j['kode_hotel']),
        partner: _flag(j['hotel_kerja_sama']),
        otherHotel: asString(j['hotel_lainnya']),
        idRound: asInt(j['id_current_booking_round']),
        offerVersion: asInt(j['offer_version']),
        confirmationStatus: asString(j['confirmation_status']),
        cancellationPending: j['booking_cancellation'] != null,
        refund: DinasRefund.fromJson(j['completed_booking_cancellation']),
        changePending: j['pending_change'] != null,
        reschedule: DinasReschedule.fromJson(j['after_issue_request']),
        rescheduleRejected: j['reschedule_rejected'] is Map,
        rescheduleRejectedReason: j['reschedule_rejected'] is Map ? asString(j['reschedule_rejected']['reason']) : null,
        rescheduleUnavailableReason: j['reschedule_unavailable'] is Map ? (asString(j['reschedule_unavailable']['reason']) ?? '') : null,
        refundRejectedReason: j['refund_rejected'] is Map ? (asString(j['refund_rejected']['reason']) ?? '') : null,
        capabilities: DinasRowCapabilities.fromJson(j['capabilities']),
        name: asString(j['nama_hotel']) ?? '-',
        checkIn: asString(j['check_in']) ?? '',
        checkOut: asString(j['check_out']) ?? '',
        status: asString(j['status']) ?? 'Pending',
        roomCount: asInt(j['jumlah_kamar']),
        rooms: _maps(j['rooms']).map(DinasHotelRoom.fromJson).toList(),
        orderDate: asString(j['tanggal_pesan']),
        glNumber: asString(j['no_gl']),
        travelAgent: asString(j['nama_travel_agent']),
        roomRequested: asString(j['nama_room_type_requested']),
        breakfastRequested: j['breakfast_requested'] == null ? null : _flag(j['breakfast_requested']),
        smokingRequested: j['smoking_requested'] == null ? null : _flag(j['smoking_requested']),
        room: asString(j['nama_room_type']),
        breakfastIncluded: j['breakfast_included'] == null ? null : _flag(j['breakfast_included']),
        note: asString(j['deskripsi']),
        bookingFile: asString(j['booking_file_path']),
        bookingFiles: DinasFile.listOf(j['booking_files'], asString(j['booking_file_path'])),
        outOfRange: _flag(j['out_of_range']),
        canceled: j['canceled_at'] != null,
        passengers: _maps(j['passengers']).map((p) => DinasRowPassenger.fromJson(p, 'nomor_booking')).toList(),
      );
}

/// Satu kamar pada baris hotel. Tipe, smoking, dan sarapan diisi OM, hanya tampil di app.
class DinasHotelRoom {
  const DinasHotelRoom({required this.id, this.type, this.smoking = false, this.breakfastIncluded});

  final int id;

  /// Null = OM belum menentukan.
  final String? type;
  final bool smoking;

  /// Null = belum dikonfirmasi (bukan "tanpa sarapan").
  final bool? breakfastIncluded;

  factory DinasHotelRoom.fromJson(Map<String, dynamic> j) => DinasHotelRoom(
        id: asInt(j['id']) ?? 0,
        type: asString(j['nama_room_type']),
        smoking: _flag(j['smoking_room']),
        breakfastIncluded: j['breakfast_included'] == null ? null : _flag(j['breakfast_included']),
      );
}

/// Satu booking yang menunggu diterima atau ditolak: transport atau hotel.
class DinasBookingCheck {
  const DinasBookingCheck.transport(DinasTransportRow this.transportRow, {this.fromCity, this.toCity}) : hotelRow = null;
  const DinasBookingCheck.hotel(DinasHotelRow this.hotelRow)
      : transportRow = null,
        fromCity = null,
        toCity = null;

  final DinasTransportRow? transportRow;
  final DinasHotelRow? hotelRow;

  /// Kota leg: nama sheet memakainya, sama dengan kartu "Booking awaiting your approval" (bandara "Any" = '-').
  final String? fromCity;
  final String? toCity;

  bool get isHotel => hotelRow != null;
  int get id => hotelRow?.id ?? transportRow!.id;
  int? get idRound => hotelRow?.idRound ?? transportRow?.idRound;
  int? get offerVersion => hotelRow?.offerVersion ?? transportRow?.offerVersion;
  DinasReschedule? get reschedule => hotelRow?.reschedule ?? transportRow?.reschedule;

  /// Saat reschedule, yang diperiksa adalah file baru, bukan booking lama.
  String? get bookingFile => reschedule?.bookingFile ?? hotelRow?.bookingFile ?? transportRow?.bookingFile;

  /// Semua file booking yang diperiksa: file baru saat reschedule, selain itu seluruh file booking baris ini.
  List<String> get bookingFilePaths {
    final r = reschedule?.bookingFile;
    final files = hotelRow?.bookingFiles ?? transportRow?.bookingFiles ?? const <DinasFile>[];
    // Server baru memberi nomor upload: yang diperiksa hanya file penawaran terakhir (booking, rebook atau reschedule).
    if (files.any((f) => f.upload != null)) return [for (final f in DinasFile.latest(files)) f.path];
    if ((r ?? '').isNotEmpty) {
      // Server lama: penawaran reschedule menyimpan path file pertamanya; file lain dari upload itu menyusul di booking_files.
      final start = files.indexWhere((f) => f.path == r);
      return start < 0 ? [r!] : [for (final f in files.skip(start)) f.path];
    }
    if (files.isNotEmpty) return [for (final f in files) f.path];
    final one = bookingFile;
    return (one ?? '').isEmpty ? const [] : [one!];
  }

  /// Nama singkat untuk judul sheet.
  String get name {
    final x = transportRow;
    return x == null ? hotelRow!.name : '${x.operator ?? x.type} · ${fromCity ?? x.from} → ${toCity ?? x.to}';
  }
}

/// Status baris yang sudah di-booking. Server baru mengirim `Book`; `Booked` tetap diterima selama server lama masih jalan.
bool isBookedRow(String status) => status == 'Book' || status == 'Booked';

/// Booking ditolak (atau kota berubah): booking lama tidak berlaku lagi, OM membuat penawaran baru.
/// Bukan "Booked" lagi, dan tidak bisa di-reschedule atau di-refund sampai penawaran baru datang.
bool needsNewOffer(String status, String? confirmation) => isBookedRow(status) && (confirmation == 'rejected' || confirmation == 'needs_offer');

/// Keterangan booking di baris transport / hotel (sub-badge Release B). Null bila tidak perlu.
String? bookingConfirmationLabel(String status, String? confirmation) {
  if (!isBookedRow(status)) return null;
  return switch (confirmation) {
    'pending' => 'Waiting acceptance'.tr,
    'confirmed' => 'Accepted'.tr,
    'rejected' => 'Rejected, Office Management books it again'.tr,
    'needs_offer' => 'City changed, Office Management makes a new offer'.tr,
    _ => null,
  };
}

class DinasLeg {
  const DinasLeg({this.id = 0, required this.seq, required this.from, required this.to, this.fromCode, this.toCode, required this.departureDate, this.returnDate, this.canceled = false, this.transports = const [], this.hotels = const []});

  final int id;
  final int seq;
  final String from;
  final String to;
  final String? fromCode;
  final String? toCode;
  final String departureDate;
  final String? returnDate;
  final bool canceled;
  final List<DinasTransportRow> transports;
  final List<DinasHotelRow> hotels;

  factory DinasLeg.fromJson(Map<String, dynamic> j) => DinasLeg(
        id: asInt(j['id']) ?? 0,
        seq: asInt(j['seq']) ?? 0,
        from: asString(j['nama_origin_city']) ?? asString(j['origin_city']) ?? '-',
        to: asString(j['nama_destination_city']) ?? asString(j['destination_city']) ?? '-',
        fromCode: asString(j['origin_city']),
        toCode: asString(j['destination_city']),
        departureDate: asString(j['departure_date']) ?? '',
        returnDate: asString(j['return_date']),
        canceled: j['canceled_at'] != null,
        transports: _maps(j['transports']).map(DinasTransportRow.fromJson).toList(),
        hotels: _maps(j['hotels']).map(DinasHotelRow.fromJson).toList(),
      );
}

class DinasApproval {
  const DinasApproval({required this.step, required this.action, required this.by, required this.at, this.reason, this.auto = false, this.revision = 1});

  final String step;
  final String action;
  final String by;
  final String at;
  final String? reason;
  final bool auto;
  final int revision;

  factory DinasApproval.fromJson(Map<String, dynamic> j) => DinasApproval(
        step: asString(j['step']) ?? '',
        action: asString(j['action']) ?? '',
        by: asString(j['nama_created_by']) ?? asString(j['created_by']) ?? '-',
        at: asString(j['created_at']) ?? '',
        reason: asString(j['reason']),
        auto: _flag(j['is_auto']),
        revision: asInt(j['revision']) ?? 1,
      );
}

/// Satu baris change log (handover 2026-11-10 #5): apa yang diubah requester sesudah approval terakhir.
class DinasChange {
  const DinasChange({required this.itemType, required this.action, this.fields = const [], this.reason, this.by, this.at});

  /// transport / hotel / destination / passenger / trip
  final String itemType;

  /// add / edit / remove
  final String action;

  /// (kolom, lama, baru), nama master sudah dari server.
  final List<(String, String, String)> fields;
  final String? reason;
  final String? by;
  final String? at;

  static String _text(dynamic v) {
    if (v == null || (v is String && v.trim().isEmpty)) return '-';
    if (v is List) {
      final names = v.map((e) => e is Map ? (asString(e['nama']) ?? asString(e['id']) ?? '') : '$e').where((e) => e.isNotEmpty);
      return names.isEmpty ? '-' : names.join(', ');
    }
    if (v is bool) return v ? 'Yes' : 'No';
    return '$v';
  }

  factory DinasChange.fromJson(Map<String, dynamic> j) {
    final raw = j['changes'];
    return DinasChange(
      itemType: asString(j['item_type']) ?? 'trip',
      action: asString(j['action']) ?? 'edit',
      fields: raw is Map
          ? [
              for (final e in raw.entries)
                if (e.value is Map) (e.key.toString(), _text((e.value as Map)['old']), _text((e.value as Map)['new'])),
            ]
          : const [],
      reason: asString(j['reason']),
      by: asString(j['nama_created_by']),
      at: asString(j['created_at']),
    );
  }
}

/// Tiket / hotel sudah terbit. `Rescheduled` = terbit lagi setelah reschedule selesai, sama dengan Issued.
bool isIssuedStatus(String? status) => status == 'Issued' || status == 'Rescheduled';

String? _cancellationStatus(dynamic j) => j is Map ? asString(j['status']) : null;

String? _rejectedCancellation(dynamic j) => j is Map && j['status'] == 'rejected' ? (asString(j['decided_reason']) ?? '') : null;

String? _omDeniedReason(dynamic j) => j is Map ? asString(j['om_denied_reason'])?.trim() : null;

/// GET /dinas_request/detail (dan respons buat / ubah).
class DinasDetail {
  const DinasDetail({
    required this.id,
    required this.status,
    required this.employeeTravels,
    required this.purpose,
    required this.startDate,
    required this.endDate,
    required this.endDateEstimated,
    required this.tripType,
    required this.routeType,
    required this.requestType,
    required this.legs,
    required this.passengers,
    required this.approvals,
    this.nik = '',
    this.employeeName,
    this.employeeEmail,
    this.requesterName,
    this.requesterEmail,
    this.approverName,
    this.approverEmail,
    this.company,
    this.description,
    this.rejectedReason,
    this.canceledReason,
    this.actualReturnDate,
    this.lateReturnDays,
    this.finishedAt,
    this.finishedByName,
    this.approvedAt,
    this.revision = 1,
    this.originCity,
    this.originCityName,
    this.isRoundTrip = false,
    this.endDateEstimable = false,
    this.allowTicket = false,
    this.allowHotel = false,
    this.isInternational = false,
    this.domesticArea,
    this.originProvince,
    this.isRequester = false,
    this.canEdit = false,
    this.canCancel = false,
    this.cancelDenialReason,
    this.canApprove = false,
    this.cancellationPending = false,
    this.cancellationRejectedReason,
    this.cancellationApproverName,
    this.changes = const [],
    this.cancellationWithOm = false,
    this.cancellationNotAvailable = false,
    this.cancellationNotAvailableReason,
    this.badges = const [],
  });

  final String id;
  final String status;

  /// Teks badge dari server (`badges`), di samping [status].
  final List<String> badges;

  /// Ada item yang reschedule-nya ditolak atasan (badge umum atau per sisi). Item mana: `rescheduleRejected` di baris.
  bool get rescheduleRejected => badges.any((b) => b.endsWith(tripBadgeRescheduleRejected));
  final bool employeeTravels;
  final String nik;
  final String? employeeName;
  final String? employeeEmail;
  final String? requesterName;
  final String? requesterEmail;
  final String? approverName;
  final String? approverEmail;
  final String? company;
  final String purpose;
  final String? description;
  final String startDate;
  final String endDate;
  final bool endDateEstimated;
  final String tripType;
  final String routeType;
  final String requestType;
  final String? rejectedReason;
  final String? canceledReason;
  final String? actualReturnDate;
  final int? lateReturnDays;

  /// Trip ditutup (Finish trip): kapan dan oleh siapa. Kosong selama trip masih berjalan.
  final String? finishedAt;
  final String? finishedByName;
  bool get isFinished => (finishedAt ?? '').isNotEmpty || status.toLowerCase() == 'finished';

  /// Atasan sudah menyetujui revisi ini: edit berikutnya mengirim trip kembali untuk approval.
  final String? approvedAt;
  final int revision;
  final String? originCity;
  final String? originCityName;
  final bool isRoundTrip;
  final bool endDateEstimable;
  final bool allowTicket;
  final bool allowHotel;
  final bool isInternational;

  /// NATIONAL / REGIONAL (domestic_area); null untuk International dan trip lama.
  final String? domesticArea;

  /// Provinsi kota asal (kode_provinsi_origin_city): trip Regional tetap di provinsi ini.
  final String? originProvince;
  final bool isRequester;
  final bool canEdit;
  final bool canCancel;

  /// Alasan server saat Cancel trip belum bisa, misalnya masih ada booking aktif.
  final String? cancelDenialReason;
  final bool canApprove;

  /// Permintaan pembatalan trip sedang menunggu keputusan.
  final bool cancellationPending;

  /// Alasan bila permintaan pembatalan terakhir ditolak.
  final String? cancellationRejectedReason;

  /// Yang menyetujui pembatalan (`cancellation.nama_approver`): atasan pemohon, bisa beda dari approver trip.
  final String? cancellationApproverName;

  /// Perubahan yang mengirim trip kembali ke atasan (`changes`), terisi hanya saat menunggu re-approval.
  final List<DinasChange> changes;

  /// Atasan sudah setuju, OM sedang mengecek ke agen tiap booking.
  final bool cancellationWithOm;

  /// OM menjawab tidak bisa dibatalkan: trip tetap berjalan, tiket tetap berlaku.
  final bool cancellationNotAvailable;

  /// Alasan OM. decided_reason tetap catatan atasan.
  final String? cancellationNotAvailableReason;
  final List<DinasLeg> legs;
  final List<DinasPassenger> passengers;
  final List<DinasApproval> approvals;

  AppStatus get appStatus => dinasStatus(status);

  /// Revisi ini disetujui otomatis (golden ticket), bukan oleh atasan. Approver boleh kosong.
  bool get autoApproved => approvals.any((a) => a.auto && a.action == 'approved' && a.revision == revision);

  List<DinasLeg> get activeLegs => legs.where((l) => !l.canceled).toList();

  /// Ada transport / hotel yang sudah dibooking atau terbit (belum dibatalkan).
  bool get hasBooking => [
        for (final l in activeLegs) ...[
          for (final x in l.transports)
            if (!x.canceled) x.status,
          for (final h in l.hotels)
            if (!h.canceled) h.status,
        ],
      ].any((s) => isBookedRow(s) || isIssuedStatus(s) || s == 'Reschedule' || s == 'Refund');

  /// Booking yang bisa diterima atau ditolak pengguna ini. Tanpa round atau versi, server pasti menolak.
  List<DinasBookingCheck> get bookingsToCheck => [
        for (final leg in activeLegs) ...[
          for (final x in leg.transports)
            if (!x.canceled && x.capabilities.canConfirm && x.idRound != null && x.offerVersion != null) DinasBookingCheck.transport(x, fromCity: leg.from, toCity: leg.to),
          for (final h in leg.hotels)
            if (!h.canceled && h.capabilities.canConfirm && h.idRound != null && h.offerVersion != null) DinasBookingCheck.hotel(h),
        ],
      ];

  bool get isMultiTrip => !isRoundTrip && !endDateEstimable;

  /// Atasan sudah menyetujui, jadi perubahan non-transport/hotel kembali ke approval.
  bool get editNeedsApproval => (approvedAt ?? '').isNotEmpty && !autoApproved;

  DinasLeg? legAfter(DinasLeg leg) {
    final l = activeLegs, i = l.indexOf(leg);
    return i >= 0 && i + 1 < l.length ? l[i + 1] : null;
  }

  DinasLeg? legBefore(DinasLeg leg) {
    final l = activeLegs, i = l.indexOf(leg);
    return i > 0 ? l[i - 1] : null;
  }

  /// Mengikuti server: booking yang belum issued harus diterima lagi sesudah perubahan (reconcile_offers), yang sudah issued ditolak.
  /// Kota tujuan ini juga menjadi kota asal tujuan berikutnya, jadi keduanya diperiksa.
  /// Sekarang hanya selagi belum ada booking di tujuan ini dan berikutnya dan trip belum mulai; sesudah itu lewat Reschedule (Excel, 2026-11-11).
  bool canEditDestination(DinasLeg leg) {
    final next = legAfter(leg);
    return canEdit && !tripStarted && !_hasBooking(leg) && (next == null || !_hasBooking(next));
  }

  /// Tujuan baru mengganti kota asal [leg]. Tanggalnya di dalam tanggal trip, jadi hanya sebelum trip mulai dan selagi belum ada booking.
  bool canInsertBefore(DinasLeg leg) => canEdit && isMultiTrip && !tripStarted && !_hasBooking(leg);

  /// Trip sudah mulai (tanggal mulai hari ini atau lewat).
  bool get tripStarted {
    final start = DateTime.tryParse(startDate);
    if (start == null) return false;
    final now = DateTime.now();
    return !start.isAfter(DateTime(now.year, now.month, now.day));
  }

  /// Ada transport / hotel yang tidak lagi Pending (sudah dibooking, issued, atau reschedule).
  bool _hasBooking(DinasLeg l) => l.transports.any((x) => !x.canceled && x.status != 'Pending') || l.hotels.any((h) => !h.canceled && h.status != 'Pending');

  /// Multi trip: setiap tujuan punya End date (`return_date`, sejak 2026-11-23), kecuali yang kembali ke kota asal.
  bool hasEndDate(DinasLeg leg) => isMultiTrip && leg.toCode != originCity;

  /// Tanggal mulai paling awal tujuan ini: End date tujuan sebelumnya, atau tanggal berangkatnya, atau mulai trip.
  DateTime earliestStart(DinasLeg leg) {
    final before = legBefore(leg);
    return DateTime.parse(before?.returnDate ?? before?.departureDate ?? startDate);
  }

  /// Multi trip berakhir di kota asal; kota tujuan terakhir tidak bisa diganti.
  bool isReturnLeg(DinasLeg leg) => isMultiTrip && activeLegs.isNotEmpty && identical(activeLegs.last, leg) && leg.toCode == originCity;

  /// Revisi ini sudah disetujui (atasan atau otomatis; di flow baru, persetujuan atasan sudah final).
  bool get tripApproved => approvals.any((a) => a.action == 'approved' && a.revision == revision);

  /// Single trip: tiket pulang ditambah sesudah trip disetujui, selama belum kembali ke kota asal.
  bool get canAddReturn {
    final l = activeLegs;
    return canEdit && endDateEstimable && !isRoundTrip && allowTicket && tripApproved && l.isNotEmpty && originCity != null && l.last.toCode != null && l.last.toCode != originCity;
  }

  /// Satu orang tidak bisa berada di dua tiket sekaligus: tiket utama tujuan ke-[seq] berangkat sesudah tiket tujuan
  /// sebelumnya dan sebelum tiket tujuan berikutnya. Server hanya membandingkan tanggal, jamnya dicek di sini.
  /// Tiket tambahan (taksi lokal) dilewati. null = tidak bentrok.
  String? ticketClash(int seq, DateTime at, Iterable<int> passengers, {int? exceptRow}) {
    for (final leg in activeLegs) {
      if (leg.seq == seq) continue;
      for (final row in leg.transports) {
        if (row.canceled || row.isExtra || row.id == exceptRow || !row.passengerIds.any(passengers.contains)) continue;
        final other = DateTime.tryParse(row.departureAt);
        if (other == null) continue;
        final before = leg.seq < seq;
        if (before ? other.isBefore(at) : other.isAfter(at)) continue;
        final when = DateFormat("EEE d MMM 'at' HH:mm").format(other);
        return "This clashes with the @from → @to ticket on @when. Pick a time @value it.".trWith({'from': leg.from, 'to': leg.to, 'when': when, 'value': before ? 'after'.tr : 'before'.tr});
      }
    }
    return null;
  }

  /// Tanggal terakhir yang boleh dipakai baris di tujuan ini: keberangkatan tujuan berikutnya, atau akhir trip.
  DateTime? windowEnd(DinasLeg leg) {
    final l = activeLegs;
    final i = l.indexOf(leg);
    return DateTime.tryParse(i >= 0 && i + 1 < l.length ? l[i + 1].departureDate : endDate);
  }

  String get route {
    final l = activeLegs;
    if (l.isEmpty) return '';
    return [l.first.from, for (final x in l) x.to].join(' - ');
  }

  factory DinasDetail.fromJson(Map<String, dynamic> j) => DinasDetail(
        id: asString(j['id']) ?? '',
        status: asString(j['status']) ?? '',
        badges: _badges(j['badges'], j['reschedule_rejected_sides']),
        employeeTravels: j['employee_travels'] == null ? true : _flag(j['employee_travels']),
        nik: asString(j['nik']) ?? '',
        employeeName: asString(j['nama_employee']),
        employeeEmail: asString(j['email_employee']),
        requesterName: asString(j['nama_requester']),
        requesterEmail: asString(j['email_requester']),
        approverName: asString(j['nama_approver']),
        approverEmail: asString(j['email_approver']),
        company: asString(j['nama_perusahaan']),
        purpose: asString(j['purpose']) ?? '',
        description: asString(j['deskripsi']),
        startDate: asString(j['start_date']) ?? '',
        endDate: asString(j['end_date']) ?? '',
        endDateEstimated: _flag(j['end_date_estimated']),
        tripType: asString(j['nama_trip_type']) ?? '',
        routeType: asString(j['nama_route_type']) ?? '',
        requestType: asString(j['nama_request_type']) ?? '',
        rejectedReason: asString(j['rejected_reason']),
        canceledReason: asString(j['canceled_reason']),
        actualReturnDate: asString(j['actual_return_date']),
        lateReturnDays: asInt(j['late_return_days']),
        finishedAt: asString(j['finished_at']),
        finishedByName: asString(j['nama_finished_by']),
        approvedAt: asString(j['approved_at']),
        revision: asInt(j['revision']) ?? 1,
        originCity: asString(j['origin_city']),
        originCityName: asString(j['nama_origin_city']),
        isRoundTrip: _flag(j['is_round_trip']),
        endDateEstimable: _flag(j['end_date_estimable']),
        allowTicket: _flag(j['allow_ticket']),
        allowHotel: _flag(j['allow_hotel']),
        isInternational: _flag(j['is_international']),
        domesticArea: asString(j['domestic_area']),
        originProvince: asString(j['kode_provinsi_origin_city']),
        isRequester: _flag(j['is_requester']),
        canEdit: _flag(j['can_edit']),
        canCancel: _flag(j['can_cancel']),
        cancelDenialReason: asString(j['cancel_denial_reason']),
        canApprove: _flag(j['can_approve']),
        cancellationPending: _flag(j['cancellation_pending']),
        cancellationRejectedReason: _rejectedCancellation(j['cancellation']),
        cancellationApproverName: j['cancellation'] is Map ? asString(j['cancellation']['nama_approver']) : null,
        changes: _maps(j['changes']).map(DinasChange.fromJson).toList(),
        cancellationWithOm: _flag(j['cancellation_pending']) && _cancellationStatus(j['cancellation']) == 'approved',
        cancellationNotAvailable: _cancellationStatus(j['cancellation']) == 'om_denied',
        cancellationNotAvailableReason: _omDeniedReason(j['cancellation']),
        legs: _maps(j['destinations']).map(DinasLeg.fromJson).toList(),
        passengers: _maps(j['passengers']).map(DinasPassenger.fromJson).toList(),
        approvals: _maps(j['approvals']).map(DinasApproval.fromJson).toList(),
      );
}
