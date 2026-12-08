import 'package:flutter/foundation.dart' show kReleaseMode;

// Base URL API. Disalin dari lib/helper/app_setting.dart (aplikasi lama) supaya
// redesign berdiri sendiri. Ganti di sini saja kalau server berubah.
class Environment {
  Environment._();

  // Semua alamat server bisa diganti saat build/run tanpa ubah kode, mis. untuk server lokal:
  //   --dart-define=ESS_LOGIN_URL=http://127.0.0.1:8200/api --dart-define=ESS_BASE_URL=http://127.0.0.1:8201/api
  // Tanpa --dart-define nilainya tetap server HRM di bawah.
  static const String baseUrlLogin = String.fromEnvironment('ESS_LOGIN_URL',
      defaultValue: 'https://example.invalid/api-users-new/public/api'); // HRM
  static const String baseUrl = String.fromEnvironment('ESS_BASE_URL',
      defaultValue: 'https://example.invalid/api-employee-self-service/public/api');

  /// api-portal-recruitment: persetujuan CV kandidat di MSS (`/mss/screening-reviews`), token ESS yang sama.
  static const String baseUrlPortalRecruitment = String.fromEnvironment('ESS_RECRUITMENT_URL',
      defaultValue: 'https://example.invalid/api-portal-recruitment/public/api');

  /// Lewati cek sertifikat HTTPS. Hanya untuk server uji, hanya di debug: --dart-define=ALLOW_BAD_CERT=true.
  static const bool allowBadCertificate = !kReleaseMode && bool.fromEnvironment('ALLOW_BAD_CERT');

  /// Versi yang ditampilkan di Splash, Login dan Profile. Samakan dengan `version` di pubspec.yaml.
  static const String appVersion = '1.0.0';
}
