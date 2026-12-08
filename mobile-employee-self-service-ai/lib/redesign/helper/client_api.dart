import 'package:get/get.dart' show Trans;
import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:dio/io.dart';
import 'package:mobile_employee_self_service/redesign/config/environment.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_language.dart';
import 'package:mobile_employee_self_service/redesign/helper/encription_service.dart';
import 'package:mobile_employee_self_service/redesign/helper/session.dart';
import 'package:mobile_employee_self_service/redesign/helper/toast.dart';
import 'package:mobile_employee_self_service/redesign/utils/custom_confirmation_dialog.dart';

/// Dio client redesign. Perilakunya sama dengan lib/helper/client_api.dart (aplikasi lama):
/// token dari secure storage `api_token`, base URL login untuk endpoint auth, dan respons
/// terenkripsi didekripsi di sini, jadi service cukup `json.decode(response.data)`.
class ClientApi {
  static bool _sessionDialogOpen = false;

  final Dio dio;

  ClientApi()
      : dio = Dio(BaseOptions(
          baseUrl: Environment.baseUrl,
          connectTimeout: const Duration(seconds: 60),
          receiveTimeout: const Duration(seconds: 90),
          responseType: ResponseType.plain,
        )) {
    // Sertifikat server selalu dicek. Hanya untuk server uji dengan sertifikat sendiri:
    // flutter run --dart-define=ALLOW_BAD_CERT=true (tidak pernah aktif di build release).
    if (Environment.allowBadCertificate) {
      (dio.httpClientAdapter as IOHttpClientAdapter).createHttpClient = () {
        final client = HttpClient();
        client.badCertificateCallback = (X509Certificate cert, String host, int port) => true;
        return client;
      };
    }

    dio.interceptors.add(InterceptorsWrapper(
      onRequest: (options, handler) async {
        final uri = options.uri.toString();
        options.headers['Accept-Language'] = AppLanguageController.headerValue;
        // Endpoint akun ada di api-users-new (login, reset_password, update_password).
        if (uri.contains('login') || uri.contains('update_password') || uri.contains('reset_password')) {
          options.baseUrl = Environment.baseUrlLogin;
        }
        if (!uri.contains('login') && !uri.contains('reset_password')) {
          final token = await Session.token() ?? '';
          options.headers['Authorization'] = 'Bearer $token';
        }
        handler.next(options);
      },
      onResponse: (response, handler) async {
        response.data = _decryptIfNeeded(response.data);
        await _checkExpired(response.data);
        handler.next(response);
      },
      onError: (e, handler) async {
        if (e.response?.data != null) {
          e.response!.data = _decryptIfNeeded(e.response!.data);
          await _checkExpired(e.response!.data);
        }
        handler.next(e);
      },
    ));
  }

  /// Respons server bisa terenkripsi (base64) atau JSON biasa.
  static dynamic _decryptIfNeeded(dynamic data) {
    if (data is! String) return data;
    final body = data.trimLeft();
    if (body.startsWith('{') || body.startsWith('[')) return data;
    try {
      return decryp(data);
    } catch (_) {
      return data;
    }
  }

  static Future<void> _checkExpired(dynamic data) async {
    try {
      final decoded = data is String ? json.decode(data) : data;
      if (decoded is Map && decoded['expired_token'] == true) await _sessionExpired();
    } catch (_) {}
  }

  static Future<void> _sessionExpired() async {
    if (_sessionDialogOpen) return;
    _sessionDialogOpen = true;
    await ConfirmDialog.info(
      title: 'Session ended'.tr,
      message: 'Please sign in again to continue.'.tr,
      buttonText: 'Sign in'.tr,
    );
    _sessionDialogOpen = false;
    await Session.logout();
  }

  /// Pesan error yang bisa ditunjukkan ke user dari DioException.
  static String errorMessage(DioException e) {
    final data = e.response?.data;
    if (data != null) {
      try {
        final decoded = data is String ? json.decode(data) : data;
        final message = decoded['message']?.toString();
        if (message != null && message.isNotEmpty) return message;
        return 'Server error'.tr;
      } catch (_) {
        return 'Server error'.tr;
      }
    }
    if (e.type == DioExceptionType.connectionError || e.type == DioExceptionType.connectionTimeout) {
      return "Can't reach the server. Check your connection and try again.".tr;
    }
    return e.message ?? 'Network error'.tr;
  }

  /// Tampilkan error DioException sebagai toast (pola web-hris).
  static void handleException(DioException e) => CustomToast.error(errorMessage(e));
}
