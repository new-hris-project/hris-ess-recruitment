import 'package:get/get.dart' show Trans;
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/toast.dart';
import 'package:mobile_employee_self_service/redesign/modules/attendance/model/model_attendance.dart';

/// Endpoint koreksi absen dan aktivitas harian. Disalin dari
/// lib/ess_new/apply_attendance/service/service_apply_attendance.dart dan activity/service/service_activity.dart.
class ServiceAttendance {
  static final _json = Options(contentType: 'application/json');

  /// null = gagal (toast sudah tampil).
  Future<List<ModelAttendance>?> getTrnAttendance() async {
    try {
      final responseApi = await ClientApi().dio.get('/get_trn_attendance', options: _json);
      final result = json.decode(responseApi.data);
      if (result['success'] == true) return (result['data'] as List? ?? []).map((x) => ModelAttendance.fromJson(x)).toList();
      CustomToast.error(result['message']?.toString() ?? 'Failed to load attendance requests'.tr);
      return null;
    } on DioException catch (e) {
      ClientApi.handleException(e);
      return null;
    }
  }

  /// null = gagal; form tetap jalan dengan batas bawaan dan API tetap jadi penentu.
  Future<ModelAttendanceCorrectionSetting?> getCorrectionSetting() async {
    try {
      final responseApi = await ClientApi().dio.get('/attendance_correction_setting', options: _json);
      final result = json.decode(responseApi.data);
      if (result['success'] == true && result['data'] is Map) {
        return ModelAttendanceCorrectionSetting.fromJson(Map<String, dynamic>.from(result['data']));
      }
      return null;
    } on DioException {
      return null;
    }
  }

  Future<(bool, String)> saveAttendance(ModelAttendance data) =>
      _send(() => ClientApi().dio.post('/create_attendance', data: jsonEncode(data.toJson()), options: _json));

  Future<(bool, String)> cancelAttendance(String id, String reason) =>
      _send(() => ClientApi().dio.post('/cancel_attendance', data: jsonEncode({'id': id, 'reason': reason}), options: _json));

  Future<(bool, String)> _send(Future<Response> Function() call) async {
    try {
      final responseApi = await call();
      final result = jsonDecode(responseApi.data);
      return (result['success'] == true, result['message']?.toString() ?? '');
    } on DioException catch (e) {
      return (false, ClientApi.errorMessage(e));
    }
  }
}
