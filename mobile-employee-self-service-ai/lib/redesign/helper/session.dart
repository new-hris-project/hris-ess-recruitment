import 'dart:convert';

import 'package:crypto/crypto.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/app_routes.dart';
import 'package:mobile_employee_self_service/redesign/modules/auth/model/model_user.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/services/service_push.dart';

/// Status login di HP: token di secure storage (`api_token`) + data user di box Hive `user_model`.
/// Tempatnya sama dengan aplikasi lama, jadi login tetap berlaku saat pindah ke redesign.
class Session {
  Session._();

  static const _storage = FlutterSecureStorage();
  static const String tokenKey = 'api_token';

  static Future<String?> token() async {
    final value = await _storage.read(key: tokenKey);
    return (value == null || value.isEmpty) ? null : value;
  }

  static Future<bool> isLoggedIn() async => await token() != null && ModelUser.current != null;

  static ModelUser? get user => ModelUser.current;

  static Future<void> saveLogin(ModelUser user, String token) async {
    final box = ModelUser.userBox();
    await box.clear(); // aplikasi lama menambah tanpa menghapus; di sini selalu satu user
    await box.add(user);
    await _storage.write(key: tokenKey, value: token);
  }

  // ---- wajib ganti password ----
  // Sumber kebenarannya users.is_password_changed di server (dikirim saat login). Disimpan di HP hanya supaya
  // user yang menutup aplikasi di layar ganti password tetap kembali ke layar itu, bukan ke Home.
  static const _mustChangePasswordKey = 'must_change_password';

  static Future<void> setMustChangePassword(bool value) =>
      value ? _storage.write(key: _mustChangePasswordKey, value: '1') : _storage.delete(key: _mustChangePasswordKey);

  static Future<bool> mustChangePassword() async => await _storage.read(key: _mustChangePasswordKey) == '1';

  // ---- cek password login di HP ----
  // Payslip dibuka dengan password login. API payslip (payslip_gaji_pdf) tidak memeriksa password, jadi HP menyimpan
  // SHA-256 dari NIK + password saat login, bukan passwordnya. Dihapus saat log out.
  static const _passwordCheckKey = 'password_check';

  static String _hash(String nik, String password) => sha256.convert(utf8.encode('ess:$nik:$password')).toString();

  static Future<void> rememberPasswordCheck(String nik, String password) => _storage.write(key: _passwordCheckKey, value: _hash(nik, password));

  /// True kalau [password] sama dengan password login terakhir di HP ini.
  static Future<bool> passwordMatches(String password) async {
    final nik = user?.nik;
    final saved = await _storage.read(key: _passwordCheckKey);
    return nik != null && saved != null && saved == _hash(nik, password);
  }

  /// Hapus token dan data user, tutup semua controller, lalu ke halaman login.
  /// Pilihan Font size (`app_scale`) sengaja tidak ikut dihapus.
  static Future<void> logout({bool goToLogin = true}) async {
    await ServicePush.unregisterDevice(); // pakai token login, jadi sebelum token dihapus
    await _storage.delete(key: tokenKey);
    await _storage.delete(key: _passwordCheckKey);
    await _storage.delete(key: _mustChangePasswordKey);
    await ModelUser.userBox().clear();
    disposeAllControllers();
    if (goToLogin) Get.offAllNamed(AppRoutes.login);
  }
}
