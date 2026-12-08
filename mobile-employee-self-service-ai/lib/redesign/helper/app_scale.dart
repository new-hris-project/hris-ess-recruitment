import 'package:flutter/widgets.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:get/get.dart';

/// Skala teks/ukuran untuk fitur Font size (Small · Normal · Large).
/// Normal = 1.0 = ukuran persis di canvas (semua board digambar di Normal).
class AppScaleController extends GetxController {
  static const _storage = FlutterSecureStorage();
  static const String _key = 'redesign_app_scale';

  /// Key aplikasi lama (0.85 / 0.9 / 1.0, Normal = 0.9). Dibaca sekali supaya pilihan user terbawa.
  static const String _legacyKey = 'app_scale';
  static double _fromLegacy(double? v) => switch (v) { 0.85 => small, 1.0 => large, _ => normal };

  static const double small = 0.9;
  static const double normal = 1.0;
  static const double large = 1.1;

  final scale = normal.obs;

  Future<void> load() async {
    final value = double.tryParse(await _storage.read(key: _key) ?? '');
    if (value != null) {
      scale.value = value;
      return;
    }
    final legacy = double.tryParse(await _storage.read(key: _legacyKey) ?? '');
    scale.value = _fromLegacy(legacy);
  }

  Future<void> change(double value) async {
    scale.value = value;
    // `.sp` tidak berlangganan ke nilai ini, jadi gambar ulang semua halaman yang terbuka
    // (seperti hot reload: tumpukan halaman dan isinya tetap).
    WidgetsBinding.instance.reassembleApplication();
    await _storage.write(key: _key, value: value.toString());
  }
}

extension ScaleExtension on num {
  /// Ukuran yang ikut pilihan Font size. Pakai untuk font, padding dan ukuran komponen.
  double get sp => this * Get.find<AppScaleController>().scale.value;
}
