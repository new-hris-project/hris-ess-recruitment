import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptkp/model/model_ptkp.dart';

/// Endpoint menu PTKP change. Pengajuan langsung ke HR (HRIS > Personal Data Change), tanpa approval atasan.
class ServicePtkp {
  static final _json = Options(contentType: 'application/json');

  /// Data, atau pesan error dari server.
  Future<(PtkpOverview?, String)> overview() async {
    try {
      final body = json.decode((await ClientApi().dio.get('/ptkp_change', options: _json)).data);
      if (body['success'] != true) return (null, body['message']?.toString() ?? '');
      return (PtkpOverview(Map<String, dynamic>.from(body['data'] as Map)), '');
    } on DioException catch (e) {
      return (null, ClientApi.errorMessage(e));
    }
  }

  Future<(bool, String)> send(Map<String, dynamic> data) async {
    try {
      final body = json.decode((await ClientApi().dio.post('/ptkp_change', data: jsonEncode(data), options: _json)).data);
      return (body['success'] == true, body['message']?.toString() ?? '');
    } on DioException catch (e) {
      return (false, ClientApi.errorMessage(e));
    }
  }
}
