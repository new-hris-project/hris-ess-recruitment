import 'package:flutter/widgets.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';

/// Bahasa aplikasi: teks layar (`.tr`, lihat redesign/translations), format tanggal (`intl`)
/// dan pesan dari server (header `Accept-Language`).
enum AppLanguage {
  indonesian('id', 'Bahasa Indonesia'),
  english('en', 'English');

  const AppLanguage(this.code, this.label);
  final String code;
  final String label;

  Locale get locale => Locale(code);

  /// Belum pernah memilih = English (Excel, 2026-11-11).
  static AppLanguage fromCode(String? code) => values.firstWhere((x) => x.code == code, orElse: () => english);
}

/// Pilihan Language di Profile. Disimpan di HP dan tetap ada sesudah log out, sama dengan Font size.
class AppLanguageController extends GetxController {
  static const _storage = FlutterSecureStorage();
  static const String _key = 'redesign_app_language';

  static AppLanguageController get to => Get.find<AppLanguageController>();

  /// Nilai header `Accept-Language`.
  static String get headerValue => Get.isRegistered<AppLanguageController>() ? to.language.value.code : AppLanguage.english.code;

  final language = AppLanguage.english.obs;

  Future<void> load() async {
    language.value = AppLanguage.fromCode(await _storage.read(key: _key));
    Intl.defaultLocale = language.value.code;
  }

  /// Ganti bahasa: semua layar langsung digambar ulang dengan bahasa baru.
  Future<void> change(AppLanguage value) async {
    language.value = value;
    Intl.defaultLocale = value.code;
    await Get.updateLocale(value.locale);
    await _storage.write(key: _key, value: value.code);
  }
}
