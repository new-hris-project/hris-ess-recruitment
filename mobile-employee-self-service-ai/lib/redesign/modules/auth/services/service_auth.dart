import 'package:get/get.dart' show Trans;
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/modules/auth/model/model_user.dart';

/// Hasil login: user + token kalau berhasil, atau pesan error dari server.
class LoginResult {
  const LoginResult({this.user, this.token, this.message, this.mustChangePassword = false});

  final ModelUser? user;
  final String? token;
  final String? message;

  /// User baru / setelah reset password: wajib ganti password sebelum memakai aplikasi (users.is_password_changed = 0).
  final bool mustChangePassword;

  bool get success => user != null && token != null;
}

/// Endpoint akun. Disalin dari lib/ui/login/service/service_login.dart dan
/// lib/ess_new/change_password/service/service_change_password.dart (perilaku sama).
class ServiceAuth {
  /// POST /login (base URL login dipilih otomatis oleh ClientApi).
  Future<LoginResult> login(String nik, String password) async {
    try {
      final responseApi = await ClientApi().dio.post(
            '/login',
            data: json.encode({'nik': nik, 'password': password, 'app_name': 'ess_mobile', 'notification_id': ''}),
            options: Options(contentType: 'application/json'),
          );
      final result = json.decode(responseApi.data);
      if (result['success'] == true) {
        return LoginResult(
          user: ModelUser.fromJson(result['data']),
          token: result['remember_token']?.toString(),
          mustChangePassword: result['data']?['must_change_password'] == true,
        );
      }
      return LoginResult(message: result['message']?.toString() ?? 'Login failed'.tr);
    } on DioException catch (e) {
      return LoginResult(message: ClientApi.errorMessage(e));
    }
  }

  /// POST /reset_password (api-users-new, tanpa token): password sementara dikirim ke email karyawan.
  Future<(bool, String)> resetPassword(String nik) =>
      _post('/reset_password', {'nik': nik});

  /// POST /update_password (api-users-new, pakai token login) → (berhasil, pesan dari server).
  Future<(bool, String)> changePassword(String oldPassword, String newPassword) =>
      _post('/update_password', {'old_password': oldPassword, 'new_password': newPassword});

  Future<(bool, String)> _post(String path, Map<String, dynamic> body) async {
    try {
      final responseApi = await ClientApi().dio.post(path, data: json.encode(body), options: Options(contentType: 'application/json'));
      final result = json.decode(responseApi.data);
      return (result['success'] == true, result['message']?.toString() ?? '');
    } on DioException catch (e) {
      return (false, ClientApi.errorMessage(e));
    }
  }
}
