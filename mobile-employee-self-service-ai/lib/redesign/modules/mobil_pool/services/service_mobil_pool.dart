import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/modules/mobil_pool/model/model_mobil_pool.dart';

/// Endpoint Mobil Pool api-ess (18-12-2026). Tanpa trip = dari menu Mobil Pool, tanpa approval; diproses OM di HRIS.
class ServiceMobilPool {
  static final _json = Options(contentType: 'application/json');

  Map<String, dynamic> _body(Response r) => Map<String, dynamic>.from(json.decode(r.data) as Map);

  Future<(MobilPoolForm?, String)> form({String? tripId}) async {
    try {
      final b = _body(await ClientApi().dio.get('/mobil_pool/form', queryParameters: {if (tripId != null) 'id_dinas': tripId}, options: _json));
      if (b['success'] != true) return (null, b['message']?.toString() ?? '');
      return (MobilPoolForm(Map<String, dynamic>.from(b['data'] as Map)), '');
    } on DioException catch (e) {
      return (null, ClientApi.errorMessage(e));
    }
  }

  Future<(List<MobilPoolRequest>?, String)> list({String? tripId}) async {
    try {
      final b = _body(await ClientApi().dio.get('/mobil_pool', queryParameters: {if (tripId != null) 'id_dinas': tripId}, options: _json));
      if (b['success'] != true) return (null, b['message']?.toString() ?? '');
      return ([for (final r in (b['data'] as List? ?? [])) MobilPoolRequest(Map<String, dynamic>.from(r as Map))], '');
    } on DioException catch (e) {
      return (null, ClientApi.errorMessage(e));
    }
  }

  Future<(bool, String)> send(Map<String, dynamic> data) async {
    try {
      final b = _body(await ClientApi().dio.post('/mobil_pool', data: jsonEncode(data), options: _json));
      return (b['success'] == true, b['message']?.toString() ?? '');
    } on DioException catch (e) {
      return (false, ClientApi.errorMessage(e));
    }
  }

  Future<(bool, String)> cancel(int id) async {
    try {
      final b = _body(await ClientApi().dio.patch('/mobil_pool/cancel', data: jsonEncode({'id': id}), options: _json));
      return (b['success'] == true, b['message']?.toString() ?? '');
    } on DioException catch (e) {
      return (false, ClientApi.errorMessage(e));
    }
  }
}
