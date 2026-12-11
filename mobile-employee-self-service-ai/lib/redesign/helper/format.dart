import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'package:flutter/services.dart';
import 'package:intl/intl.dart';

/// Format angka dan tanggal yang dipakai di seluruh redesign.
class Format {
  Format._();

  static final _rupiah = NumberFormat.decimalPattern('id');

  /// 3250000 → "Rp 3.250.000"
  static String rupiah(num? value) => 'Rp @value'.trWith({'value': _rupiah.format(value ?? 0)});

  /// 5000000 → "5 jt", 1750000 → "1,75 jt", 750000 → "750 rb" (label batas plafon).
  static String rupiahShort(num? value) {
    final v = value ?? 0;
    if (v >= 1000000) return '${NumberFormat('#,##0.##', 'id').format(v / 1000000)} jt'; // 1750000 → "1,75 jt"
    if (v >= 1000) return '${(v / 1000).round()} rb';
    return '$v';
  }

  /// Tanggal dari API ("2026-10-12" / "2026-10-12 08:00:00") → DateTime, atau null.
  /// Waktu UTC dari api ("...Z") diubah ke jam lokal; tanpa "Z" sudah lokal.
  static DateTime? parse(String? value) => value == null ? null : DateTime.tryParse(value)?.toLocal();

  /// "12 Oct" (tahun ditulis kalau bukan tahun ini).
  static String dayMonth(String? value) {
    final d = parse(value);
    if (d == null) return value ?? '';
    return DateFormat(d.year == DateTime.now().year ? 'd MMM' : 'd MMM y').format(d);
  }

  /// Seperti canvas: "Tue 20 – Fri 23 Oct", "Mon 28 Sep – Fri 2 Oct", "Thu 8 Oct" (tahun ditulis kalau bukan tahun ini).
  /// "1 night" / "3 nights" dalam bahasa aplikasi.
  static String nights(int n) => n == 1 ? '1 night'.tr : '@value nights'.trWith({'value': '$n'});

  /// "1 day" / "3 days" dalam bahasa aplikasi.
  static String days(int n) => n == 1 ? '1 day'.tr : '@value days'.trWith({'value': '$n'});

  static String dateRange(String? start, String? end) {
    final s = parse(start), e = parse(end);
    if (s == null) return start ?? '';
    final year = s.year == DateTime.now().year && (e == null || e.year == s.year) ? '' : ' ${(e ?? s).year}';
    if (e == null || (s.year == e.year && s.month == e.month && s.day == e.day)) return '${DateFormat('EEE d MMM').format(s)}$year';
    if (s.year == e.year && s.month == e.month) return '${DateFormat('EEE d').format(s)} – ${DateFormat('EEE d MMM').format(e)}$year';
    return '${DateFormat('EEE d MMM').format(s)} – ${DateFormat('EEE d MMM').format(e)}$year';
  }

  /// "Wednesday, 7 October 2026"
  static String longDate(DateTime d) => DateFormat('EEEE, d MMMM y').format(d);

  /// "October 2026"
  static String monthYear(DateTime d) => DateFormat('MMMM y').format(d);

  /// Waktu singkat untuk daftar aktivitas: "10:05" (hari ini), "yesterday 16:40", "5 Oct".
  /// [hasTime] false: nilainya hanya tanggal (mis. "2026-12-05"), jadi jam 00:00 tidak ditampilkan: "Today", "Yesterday", "5 Oct".
  static String relative(DateTime t, {DateTime? now, bool hasTime = true}) {
    final n = now ?? DateTime.now();
    final days = DateTime(n.year, n.month, n.day).difference(DateTime(t.year, t.month, t.day)).inDays;
    if (days == 0) return hasTime ? DateFormat('HH:mm').format(t) : 'Today'.tr;
    if (days == 1) return hasTime ? 'yesterday @time'.trWith({'time': DateFormat('HH:mm').format(t)}) : 'Yesterday'.tr;
    return DateFormat(t.year == n.year ? 'd MMM' : 'd MMM y').format(t);
  }

  /// Jam dari API tanpa detik: "08:00:00" → "08:00". Teks lain dikembalikan apa adanya, null jadi "".
  static String hm(String? value) {
    final v = (value ?? '').trim();
    return RegExp(r'^\d{1,2}:\d{2}:\d{2}').hasMatch(v) ? v.substring(0, v.indexOf(':') + 3) : v;
  }

  /// True bila teks tanggal dari API membawa jam ("2026-12-05 09:14:00"), bukan hanya tanggal ("2026-12-05").
  static bool hasTime(String? value) => (value ?? '').trim().length > 10;

  /// Salam sesuai jam.
  static String greeting(DateTime now) {
    if (now.hour < 11) return 'Good morning'.tr;
    if (now.hour < 15) return 'Good afternoon'.tr;
    if (now.hour < 19) return 'Good evening'.tr;
    return 'Good night'.tr;
  }

  /// Angka dari teks rupiah ("Rp 1.250.000" → 1250000), null kalau kosong.
  static int? digits(String text) {
    final d = text.replaceAll(RegExp(r'[^0-9]'), '');
    return d.isEmpty ? null : int.tryParse(d);
  }
}

/// Input angka rupiah: hanya digit, ditampilkan dengan titik ribuan ("1.250.000").
class RupiahInputFormatter extends TextInputFormatter {
  static final _f = NumberFormat.decimalPattern('id');

  @override
  TextEditingValue formatEditUpdate(TextEditingValue oldValue, TextEditingValue newValue) {
    final n = Format.digits(newValue.text);
    if (n == null) return const TextEditingValue();
    final text = _f.format(n);
    return TextEditingValue(text: text, selection: TextSelection.collapsed(offset: text.length));
  }
}
