import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/model/model_approver.dart';

/// GET /approver: atasan dan penyetuju cuti potong gaji milik karyawan yang login.
class ServiceApprover {
  /// null = gagal (tanpa toast: form tetap bisa dikirim, teksnya kembali ke "your leader").
  Future<ModelApprover?> getApprover() async {
    try {
      final responseApi = await ClientApi().dio.get('/approver', options: Options(contentType: 'application/json'));
      final result = json.decode(responseApi.data);
      if (result['success'] == true && result['data'] is Map) {
        return ModelApprover.fromJson((result['data'] as Map).cast<String, dynamic>());
      }
      return null;
    } on DioException {
      return null;
    }
  }
}
