import 'package:get/get.dart' show Trans;
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/toast.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/model/model_leave.dart';

/// Endpoint cuti. Disalin dari lib/ess_new/leave/services/service_leave.dart (perilaku sama).
class ServiceLeave {
  Future<List<ModelLeave>?> getTrnLeave() => _getList('/get_trn_leave', ModelLeave.fromJson);

  Future<List<ModelLeaveType>?> getLeaveType() => _getList('/leave_type', ModelLeaveType.fromJson);

  Future<List<ModelHoliday>?> getHoliday() => _getList('/get_holiday', ModelHoliday.fromJson);

  Future<(bool, String)> saveLeave(ModelLeave data) => _send(() => ClientApi().dio.post('/create_leave', data: jsonEncode(data.toJson()), options: _json));

  Future<(bool, String)> cancelLeave(String leaveId, String activityId, String? type, String reason) => _send(() => ClientApi().dio.patch('/cancel_leave',
      data: jsonEncode({'id': leaveId, 'kode_activity': activityId, if (type != null) 'type': type, 'reason': reason}), options: _json));

  static final _json = Options(contentType: 'application/json');

  /// null = gagal (toast sudah tampil); list kosong = memang tidak ada data.
  Future<List<T>?> _getList<T>(String path, T Function(Map<String, dynamic>) parse) async {
    try {
      final responseApi = await ClientApi().dio.get(path, options: _json);
      final result = json.decode(responseApi.data);
      if (result['success'] == true) return (result['data'] as List? ?? []).map((x) => parse(x)).toList();
      CustomToast.error(result['message']?.toString() ?? 'Failed to load data'.tr);
      return null;
    } on DioException catch (e) {
      ClientApi.handleException(e);
      return null;
    }
  }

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
