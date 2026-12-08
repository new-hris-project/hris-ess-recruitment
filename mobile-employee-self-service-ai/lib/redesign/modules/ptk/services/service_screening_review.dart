import 'package:get/get.dart' show Trans;
import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/config/environment.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/services/service_ptk.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';

/// Server menolak keputusan: [reason] dari `data.reason` (already_decided, cancelled, not_in_process, ...).
class ScreeningReviewException extends PtkException {
  const ScreeningReviewException(super.message, {super.statusCode, this.reason});

  final String? reason;

  /// Sudah tidak bisa diputuskan lagi (orang lain lebih dulu, dibatalkan, kandidat keluar proses): muat ulang detailnya.
  bool get noLongerOpen => const {'already_decided', 'already_decided_by_you', 'cancelled', 'not_in_process', 'not_open'}.contains(reason);
}

/// Persetujuan kandidat oleh user PTK, langsung ke api-portal-recruitment (`/mss/screening-reviews`) dengan token ESS.
/// Portal mengambil karyawan dari token (nik tidak dikirim), menjawab JSON biasa (tidak dienkripsi) dan pesannya
/// hanya bahasa Inggris, jadi teks error dibuat di app dari `data.reason`.
class ServiceScreeningReview {
  static final _json = Options(contentType: 'application/json');
  static const _path = '/mss/screening-reviews';

  static Dio get _dio => ClientApi().dio..options.baseUrl = Environment.baseUrlPortalRecruitment;

  /// GET /mss/screening-reviews?status=pending|decided. Mengembalikan baris dan jumlah per status.
  Future<({List<ModelScreeningReview> rows, int pending, int decided})> list({bool decided = false, int limit = 50}) async {
    try {
      final body = ServicePtk.envelope(
          (await _dio.get(_path, queryParameters: {'status': decided ? 'decided' : 'pending', 'page': 1, 'limit': limit}, options: _json)).data);
      final counts = body['counts'] is Map ? body['counts'] as Map : const {};
      return (
        rows: [
          for (final x in body['data'] is List ? body['data'] as List : const [])
            if (x is Map) ModelScreeningReview.fromJson(x)
        ],
        pending: asInt(counts['pending']) ?? 0,
        decided: asInt(counts['decided']) ?? 0,
      );
    } on DioException catch (e) {
      throw _error(e);
    }
  }

  /// GET /mss/screening-reviews/{id}.
  Future<ModelScreeningReviewDetail> show(int id) async {
    try {
      final data = ServicePtk.envelope((await _dio.get('$_path/$id', options: _json)).data)['data'];
      if (data is! Map) throw PtkException('The server sent something the app cannot read'.tr);
      return ModelScreeningReviewDetail.fromJson(data);
    } on DioException catch (e) {
      throw _error(e);
    }
  }

  /// GET /mss/screening-reviews/{id}/cv: PDF.
  Future<Uint8List> cv(int id) async {
    try {
      final r = await _dio.get<List<int>>('$_path/$id/cv', options: Options(responseType: ResponseType.bytes));
      return Uint8List.fromList(r.data ?? const []);
    } on DioException catch (e) {
      throw _error(e, cv: true);
    }
  }

  /// POST /mss/screening-reviews/{id}/approve. True = final (kandidat lolos); false = `data.status` masih pending,
  /// hanya approve approval 1 yang tercatat dan approval 2 masih perlu memutuskan.
  Future<bool> approve(int id) async {
    final body = await _decide(() => _dio.post('$_path/$id/approve', options: _json));
    final data = body['data'] is Map ? body['data'] as Map : const {};
    return ScreeningReviewStatus.of(data['status']) != ScreeningReviewStatus.pending;
  }

  /// POST /mss/screening-reviews/{id}/reject {alasan}.
  Future<void> reject(int id, String reason) => _decide(() => _dio.post('$_path/$id/reject', data: jsonEncode({'alasan': reason}), options: _json));

  Future<Map> _decide(Future<Response> Function() call) async {
    try {
      return ServicePtk.envelope((await call()).data);
    } on DioException catch (e) {
      throw _error(e);
    }
  }

  static ScreeningReviewException _error(DioException e, {bool cv = false}) {
    final status = e.response?.statusCode;
    Map data = const {};
    // CV: body error datang sebagai bytes
    if (e.response?.data is List<int>) e.response!.data = utf8.decode(e.response!.data as List<int>, allowMalformed: true);
    try {
      final raw = e.response?.data;
      final body = raw is String ? json.decode(raw) : raw;
      if (body is Map && body['data'] is Map) data = body['data'] as Map;
    } catch (_) {}
    final reason = asString(data['reason']);
    return ScreeningReviewException(_message(e, reason, data, cv: cv), statusCode: status, reason: reason);
  }

  /// Teks untuk user dari `data.reason` (pesan portal hanya bahasa Inggris).
  static String _message(DioException e, String? reason, Map data, {required bool cv}) {
    switch (reason) {
      case 'not_reviewer':
        return "This candidate wasn't sent to you for approval.".tr;
      case 'not_found':
        return 'This candidate approval no longer exists.'.tr;
      case 'alasan_invalid':
        return 'Write a reason of 5 to 1000 characters'.tr;
      case 'already_decided':
        final by = asString(data['diputuskan_by_nama'])?.trim() ?? '';
        return by.isEmpty
            ? 'Someone already decided on this candidate.'.tr
            : '@name already decided on this candidate.'.trWith({'name': by});
      case 'already_decided_by_you':
        return 'You already decided on this candidate.'.tr;
      case 'cancelled':
        return 'HR cancelled this approval. No decision is needed.'.tr;
      case 'not_in_process':
      case 'not_open':
        return 'This candidate is no longer waiting at screening.'.tr;
      case 'forms_open':
        return 'HR has to confirm the screening forms again first. Try again later.'.tr;
    }
    if (e.response == null) return ClientApi.errorMessage(e);
    if (cv && e.response?.statusCode == 404) return 'This candidate has no CV file.'.tr;
    return 'Something went wrong. Try again.'.tr;
  }
}
