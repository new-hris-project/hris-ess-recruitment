import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/model/model_approver.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

/// Kota dari GET /get_city.
class ModelCity {
  ModelCity({this.code, this.name, this.provinceCode, this.provinceName, this.includes});

  final String? code;
  final String? name;

  /// GET /get_city: provinsi kota dan, pada pencarian National dengan nama kabupaten, kabupaten yang cocok di provinsinya.
  final String? provinceCode;
  final String? provinceName;
  final String? includes;

  factory ModelCity.fromJson(Map<String, dynamic> json) => ModelCity(
        code: asString(json['kode']),
        name: json['nama'],
        provinceCode: asString(json['kode_provinsi']),
        provinceName: asString(json['nama_provinsi']),
        includes: asString(json['includes']),
      );

  Map<String, dynamic> toJson() => {'kode': code, 'nama': name};
}

/// Jenis transport yang dikirim ke API (nilai sama dengan aplikasi lama).
const transportTypes = ['Airplane', 'Train', 'Other'];

IconData transportIcon(String? type) => switch ((type ?? '').toLowerCase()) {
      'airplane' => Icons.flight_takeoff_rounded,
      'train' => Icons.train_outlined,
      _ => Icons.directions_bus_outlined,
    };

/// Permintaan transport. Disalin dari lib/ess_new/transport/model/model_transport.dart.
class ModelTransport {
  ModelTransport({
    this.id,
    this.idDinas,
    this.deskripsi,
    this.departureDate,
    this.departureCity,
    this.departureCityName,
    this.arrivalCity,
    this.arrivalCityName,
    this.status,
    this.bookingFilePath,
    this.tiketFilePath,
    this.jenisTransport,
    this.rejectedReason,
    this.canceledReason,
    this.bookingAt,
    this.bookingBy,
    ModelDecidedBy? decidedBy,
  }) : decidedBy = decidedBy ?? ModelDecidedBy();

  /// Nama HR yang memesan dan menerbitkan tiket.
  final ModelDecidedBy decidedBy;

  final String? id;
  final String? idDinas;
  final String? deskripsi;

  /// "yyyy-MM-dd HH:mm:ss"
  final String? departureDate;
  final String? departureCity;
  final String? departureCityName;
  final String? arrivalCity;
  final String? arrivalCityName;
  final String? status;
  final String? bookingFilePath;
  final String? tiketFilePath;
  final String? jenisTransport;
  final String? rejectedReason;
  final String? canceledReason;

  /// Kapan dan oleh siapa HR memesan ("yyyy-MM-dd HH:mm:ss"); dipakai langkah "booked" di detail trip.
  final String? bookingAt;
  final String? bookingBy;

  factory ModelTransport.fromJson(Map<String, dynamic> json) => ModelTransport(
        id: asString(json['id']),
        idDinas: asString(json['id_dinas']),
        deskripsi: json['deskripsi'],
        departureDate: json['departure_date'],
        departureCity: asString(json['departure_city']),
        arrivalCity: asString(json['arrival_city']),
        status: json['status'],
        bookingFilePath: json['booking_file_path'],
        tiketFilePath: json['tiket_file_path'],
        jenisTransport: json['jenis_transport'],
        rejectedReason: json['rejected_reason'],
        canceledReason: json['canceled_reason'],
        bookingAt: asString(json['booking_at']),
        bookingBy: asString(json['booking_by']),
        decidedBy: ModelDecidedBy.fromJson(json),
      );

  /// Body POST /create_transport dan item "transport" di /create_dinas (kunci sama dengan aplikasi lama).
  Map<String, dynamic> toJson() => {
        'id_dinas': idDinas,
        'jenis_transport': jenisTransport,
        'departure_date': departureDate,
        'departure_city': departureCity,
        'arrival_city': arrivalCity,
        'deskripsi': deskripsi,
      };

  AppStatus get appStatus => AppStatus.fromApi(status);

  /// Di riwayat, API mengirim nama kota di departure_city/arrival_city (kartu lama menampilkannya langsung).
  /// Nama terpisah hanya diisi di form.
  String get route => '${departureCityName ?? departureCity ?? '-'} → ${arrivalCityName ?? arrivalCity ?? '-'}';
}
