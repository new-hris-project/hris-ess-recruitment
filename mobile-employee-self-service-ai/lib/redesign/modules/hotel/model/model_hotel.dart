import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/model/model_approver.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

/// Hotel partner dari GET /get_hotel.
class ModelHotel {
  ModelHotel({this.code, this.name, this.cityCode});

  final String? code;
  final String? name;
  final String? cityCode;

  factory ModelHotel.fromJson(Map<String, dynamic> json) =>
      ModelHotel(code: asString(json['hotel_code']), name: json['hotel_name'], cityCode: asString(json['city_code']));
}

/// Permintaan hotel (akomodasi). Disalin dari lib/ess_new/accomodation/model/model_accomodation.dart.
class ModelAccommodation {
  ModelAccommodation({
    this.id,
    this.idDinas,
    this.kodeHotel,
    this.namaHotel,
    this.hotelLainnya,
    this.deskripsi,
    this.status,
    this.startDate,
    this.endDate,
    this.bookingFilePath,
    this.tiketFilePath,
    this.rejectedReason,
    this.canceledReason,
    this.bookingAt,
    this.bookingBy,
    ModelDecidedBy? decidedBy,
  }) : decidedBy = decidedBy ?? ModelDecidedBy();

  /// Nama HR yang memesan dan menerbitkan voucher.
  final ModelDecidedBy decidedBy;

  final String? id;
  final String? idDinas;
  final String? kodeHotel;
  final String? namaHotel;

  /// Hotel di luar daftar partner (diisi kalau kodeHotel kosong).
  final String? hotelLainnya;
  final String? deskripsi;
  final String? status;
  final String? startDate;
  final String? endDate;
  final String? bookingFilePath;
  final String? tiketFilePath;
  final String? rejectedReason;
  final String? canceledReason;

  /// Kapan dan oleh siapa HR memesan ("yyyy-MM-dd HH:mm:ss"); dipakai langkah "booked" di detail trip.
  final String? bookingAt;
  final String? bookingBy;

  factory ModelAccommodation.fromJson(Map<String, dynamic> json) => ModelAccommodation(
        id: asString(json['id']),
        idDinas: asString(json['id_dinas']),
        kodeHotel: asString(json['kode_hotel']),
        namaHotel: json['nama_hotel'],
        hotelLainnya: json['hotel_lainnya'],
        deskripsi: json['deskripsi'],
        status: json['status'],
        startDate: json['start_date'],
        endDate: json['end_date'],
        bookingFilePath: json['booking_file_path'],
        tiketFilePath: json['tiket_file_path'],
        rejectedReason: json['rejected_reason'],
        canceledReason: json['canceled_reason'],
        bookingAt: asString(json['booking_at']),
        bookingBy: asString(json['booking_by']),
        decidedBy: ModelDecidedBy.fromJson(json),
      );

  /// Body POST /create_akomodasi dan item "akomodasi" di /create_dinas (kunci sama dengan aplikasi lama).
  Map<String, dynamic> toJson() => {
        'id_dinas': idDinas,
        'kode_hotel': kodeHotel,
        'start_date': startDate,
        'end_date': endDate,
        'deskripsi': deskripsi,
        'hotel_lainnya': hotelLainnya,
      };

  AppStatus get appStatus => AppStatus.fromApi(status);

  bool get isPartner => (kodeHotel ?? '').isNotEmpty;

  String get hotelName => (namaHotel ?? '').isNotEmpty ? namaHotel! : (hotelLainnya ?? '-');

  int get nights {
    final s = DateTime.tryParse(startDate ?? ''), e = DateTime.tryParse(endDate ?? '');
    return s == null || e == null ? 0 : e.difference(s).inDays;
  }
}
