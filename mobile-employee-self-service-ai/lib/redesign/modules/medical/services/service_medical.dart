import 'package:get/get.dart' show Trans;
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/toast.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/model/model_medical.dart';

/// Endpoint klaim medical. Disalin dari lib/ess_new/medical_claim/service/service_medical_claim.dart.
class ServiceMedical {
  static final _json = Options(contentType: 'application/json');

  Future<List<ModelMedicalClaim>?> getClaims() => _list('/get_trn_medical', ModelMedicalClaim.fromJson);
  Future<List<ModelFamily>?> getFamily() => _list('/get_family_member', ModelFamily.fromJson);
  Future<List<ModelMedicalType>?> getTypes() => _list('/get_medical_type', ModelMedicalType.fromJson);

  /// Semua plafon untuk layar Medical balance, termasuk yang sedang tidak bisa diklaim.
  Future<List<ModelMedicalType>?> getBalance() => _list('/get_medical_balance', ModelMedicalType.fromJson);

  Future<(bool, String)> create(ModelMedicalClaim c) => _send(() => ClientApi().dio.post('/create_medical', data: jsonEncode(c.toJson()), options: _json));
  Future<(bool, String)> cancel(String id, String reason) =>
      _send(() => ClientApi().dio.patch('/cancel_medical', data: jsonEncode({'id': id, 'reason': reason}), options: _json));

  Future<List<T>?> _list<T>(String path, T Function(Map<String, dynamic>) parse) async {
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
