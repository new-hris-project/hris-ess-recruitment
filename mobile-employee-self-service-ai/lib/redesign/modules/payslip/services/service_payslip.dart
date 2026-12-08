import 'package:get/get.dart' show Trans;
import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/format.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';

/// Satu baris komponen gaji (`{kode, nama, upah}`).
class ModelPayslipLine {
  const ModelPayslipLine({required this.code, required this.name, required this.amount});

  final String code;
  final String name;
  final num amount;

  factory ModelPayslipLine.fromJson(Map<String, dynamic> json) => ModelPayslipLine(
        code: asString(json['kode']) ?? '',
        name: asString(json['nama']) ?? '-',
        amount: asNum(json['upah']) ?? 0,
      );
}

/// Slip gaji satu bulan dari GET /payslip_gaji (api-ess, docs/api/payslip.md).
class ModelPayslip {
  const ModelPayslip({
    required this.period,
    this.postedAt,
    this.rapel = 0,
    required this.totalIncome,
    required this.totalDeduction,
    required this.takeHomePay,
    this.income = const [],
    this.deduction = const [],
  });

  /// Periode slip yang sebenarnya tampil. Bisa bulan sebelum yang diminta kalau bulan itu belum diposting.
  final DateTime period;
  final DateTime? postedAt;

  /// Jumlah bulan rapel (0 = tidak ada).
  final int rapel;

  /// Total tersimpan di slip. Jangan dihitung ulang dari rincian: saat rapel jumlah rincian bisa lebih besar.
  final num totalIncome;
  final num totalDeduction;
  final num takeHomePay;
  final List<ModelPayslipLine> income;
  final List<ModelPayslipLine> deduction;

  int get year => period.year;
  int get month => period.month;

  static List<ModelPayslipLine> _lines(dynamic value) =>
      [for (final row in (value as List? ?? const [])) ModelPayslipLine.fromJson(Map<String, dynamic>.from(row))];

  factory ModelPayslip.fromJson(Map<String, dynamic> json) => ModelPayslip(
        period: Format.parse(asString(json['periode'])) ?? DateTime.now(),
        postedAt: Format.parse(asString(json['tanggal_posting'])),
        rapel: asInt(json['rapel']) ?? 0,
        totalIncome: asNum(json['total_income']) ?? 0,
        totalDeduction: asNum(json['total_deduction']) ?? 0,
        takeHomePay: asNum(json['total_thp']) ?? 0,
        income: _lines(json['income']),
        deduction: _lines(json['deduction']),
      );
}

/// Hasil GET /payslip_gaji: [payslip] terisi, atau [notFound] (404, belum ada slip terposting), atau [message] error lain.
class PayslipResult {
  const PayslipResult({this.payslip, this.notFound = false, this.message = ''});

  final ModelPayslip? payslip;
  final bool notFound;
  final String message;
}

/// PDF gagal diambil; [message] dari server (404 / 422) atau pesan koneksi.
class PayslipException implements Exception {
  const PayslipException(this.message);

  final String message;
}

class ServicePayslip {
  static final _json = Options(contentType: 'application/json');

  static Map<String, int> _query(int year, int month) => {'month': month, 'year': year};

  /// GET /payslip_gaji?month=&year=: slip gaji satu bulan (respons terenkripsi, sudah didekripsi ClientApi).
  Future<PayslipResult> get(int year, int month) async {
    try {
      final responseApi = await ClientApi().dio.get('/payslip_gaji', queryParameters: _query(year, month), options: _json);
      final result = json.decode(responseApi.data);
      if (result['success'] == true) return PayslipResult(payslip: ModelPayslip.fromJson(Map<String, dynamic>.from(result['data'])));
      return PayslipResult(message: result['message']?.toString() ?? "Couldn't load the payslip".tr);
    } on DioException catch (e) {
      return PayslipResult(notFound: e.response?.statusCode == 404, message: ClientApi.errorMessage(e));
    }
  }

  /// GET /payslip_gaji_pdf?month=&year=: file PDF mentah, tidak terenkripsi. Gagal (404 / 422) dikirim sebagai JSON biasa,
  /// jadi dengan `ResponseType.bytes` isi error dibaca sebagai teks dulu → [PayslipException] dengan pesan server.
  Future<Uint8List> pdf(int year, int month) async {
    try {
      final responseApi = await ClientApi().dio.get<List<int>>(
            '/payslip_gaji_pdf',
            queryParameters: _query(year, month),
            options: Options(responseType: ResponseType.bytes),
          );
      final type = responseApi.headers.value(Headers.contentTypeHeader) ?? '';
      final bytes = Uint8List.fromList(responseApi.data ?? const []);
      if (type.contains('application/pdf')) return bytes;
      throw PayslipException(_message(bytes) ?? "Couldn't get the payslip. Check your signal and try again.".tr);
    } on DioException catch (e) {
      final data = e.response?.data;
      if (data is List<int>) {
        final message = _message(data);
        if (message != null) throw PayslipException(message);
      }
      throw PayslipException(ClientApi.errorMessage(e));
    }
  }

  /// `message` dari badan JSON yang datang sebagai bytes, atau null kalau bukan JSON.
  static String? _message(List<int> bytes) {
    try {
      final decoded = json.decode(utf8.decode(bytes));
      final message = decoded is Map ? decoded['message']?.toString() : null;
      return message == null || message.isEmpty ? null : message;
    } catch (_) {
      return null;
    }
  }
}
