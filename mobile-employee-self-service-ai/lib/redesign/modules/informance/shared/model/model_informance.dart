/// Bagian bersama model fitur Informance (Face Card, IDP, Talent Development, Offline data): pembaca JSON dan
/// hitungan bulan. Model per fitur ada di `face_card/model`, `development/model` dan `offline_data/model`.
///
/// Disimpan di HP sebagai JSON di box Hive `informance` (lihat InformanceStore), jadi tidak perlu adapter/typeId.
/// Nama field mengikuti arti di aplikasi Informance (main yang di-clone ulang 2026-10-09); nama kunci API asli
/// menyusul di laporan untuk backend.
library;

import 'package:mobile_employee_self_service/redesign/translations/tr.dart';

T? jsonOpt<T>(Map j, String k) => j[k] as T?;
List<String> jsonStrings(dynamic v) => (v as List? ?? []).map((e) => e.toString()).toList();
List<T> jsonList<T>(dynamic v, T Function(Map<String, dynamic>) f) => (v as List? ?? []).map((e) => f((e as Map).cast<String, dynamic>())).toList();

/// Dulu: field yang diisi data dummy. Data dummy sudah dihapus dari aplikasi, jadi selalu kosong untuk data baru;
/// hanya dibaca supaya data lama di HP tetap bisa dibuka.
Set<String> jsonFallback(dynamic v) => {...(v as List? ?? const []).map((e) => e.toString())};
Map<String, dynamic> fallbackJson(Set<String> f) => f.isEmpty ? const {} : {'fallback': f.toList()};

/// Jumlah bulan penuh dari [from] sampai [to].
int monthsBetween(DateTime from, DateTime to) => (to.year - from.year) * 12 + to.month - from.month - (to.day < from.day ? 1 : 0);

/// "6 yr 2 mo", "7 mo" (Indonesia: "6 th 2 bln").
String formatMonths(int months) {
  final y = months ~/ 12, m = months % 12;
  return [if (y > 0) '@value yr'.trWith({'value': '$y'}), if (m > 0 || y == 0) '@value mo'.trWith({'value': '$m'})].join(' ');
}

/// "2024-01" → 1 Jan 2024.
DateTime? parseMonth(String? s) {
  if (s == null || s.isEmpty) return null;
  final p = s.split('-');
  final y = int.tryParse(p[0]);
  if (y == null) return null;
  return DateTime(y, p.length > 1 ? int.tryParse(p[1]) ?? 1 : 1);
}
