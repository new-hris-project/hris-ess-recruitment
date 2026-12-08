import 'package:get/get.dart' show Trans;
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/toast.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/model/model_dashboard.dart';

/// Disalin dari lib/ess_new/dashboard/service/service_dashboard.dart.
class ServiceHome {
  /// GET /dashboard: kehadiran bulan ini, saldo cuti, plafon medical, aktivitas terakhir.
  Future<ModelDashboard?> getDashboard() async {
    try {
      final responseApi = await ClientApi().dio.get('/dashboard', options: Options(contentType: 'application/json'));
      final result = json.decode(responseApi.data);
      if (result['success'] == true) return ModelDashboard.fromJson(result['data']);
      CustomToast.error(result['message']?.toString() ?? 'Failed to load home'.tr);
      return null;
    } on DioException catch (e) {
      ClientApi.handleException(e);
      return null;
    }
  }
}
