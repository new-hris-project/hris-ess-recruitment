import 'dart:math' as math;

import 'package:get/get.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_bottom_sheet.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_button.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_wheel.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

bool sameDay(DateTime a, DateTime b) => a.year == b.year && a.month == b.month && a.day == b.day;
DateTime dateOnly(DateTime d) => DateTime(d.year, d.month, d.day);

/// Kalender bulanan canvas (Activity, form Leave, DatePicker): judul bulan dengan panah,
/// minggu mulai hari Minggu (SUN–SAT), hari bisa dipilih satu atau banyak, titik penanda, akhir pekan dan hari libur merah.
/// `onDark` untuk kalender di dalam header navy (Activity).
class EssMonthCalendar extends StatelessWidget {
  const EssMonthCalendar({
    super.key,
    required this.month,
    required this.onMonthChanged,
    required this.selected,
    required this.onDayTap,
    this.holidays = const [],
    this.dots = const {},
    this.isEnabled,
    this.firstMonth,
    this.lastMonth,
    this.onDark = false,
    this.showNav = true,
  });

  /// Bulan yang ditampilkan (hari diabaikan).
  final DateTime month;
  final ValueChanged<DateTime> onMonthChanged;
  final List<DateTime> selected;
  final ValueChanged<DateTime> onDayTap;
  final List<DateTime> holidays;

  /// Warna titik per hari (contoh: status kehadiran).
  final Map<DateTime, Color> dots;
  final bool Function(DateTime day)? isEnabled;
  final DateTime? firstMonth;
  final DateTime? lastMonth;
  final bool onDark;

  /// false: judul bulan dan panah ditaruh di tempat lain (header Activity), pakai [EssMonthNav].
  final bool showNav;

  bool _canGo(int delta) {
    final target = DateTime(month.year, month.month + delta);
    if (delta < 0 && firstMonth != null) return !target.isBefore(DateTime(firstMonth!.year, firstMonth!.month));
    if (delta > 0 && lastMonth != null) return !target.isAfter(DateTime(lastMonth!.year, lastMonth!.month));
    return true;
  }

  @override
  Widget build(BuildContext context) {
    final fg = onDark ? appOnDark : appInk;
    final muted = onDark ? appOnDarkFaint : appTextFaint;
    final first = DateTime(month.year, month.month, 1);
    final days = DateTime(month.year, month.month + 1, 0).day;
    final lead = first.weekday % 7; // Minggu = 0
    final cells = <DateTime?>[
      for (var i = 0; i < lead; i++) null,
      for (var d = 1; d <= days; d++) DateTime(month.year, month.month, d),
    ];
    while (cells.length % 7 != 0) {
      cells.add(null);
    }
    final today = dateOnly(DateTime.now());

    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        // Canvas: di header (Activity) judul di tengah; di form (Leave) panah di kedua tepi.
        if (showNav) Row(
          mainAxisAlignment: onDark ? MainAxisAlignment.center : MainAxisAlignment.spaceBetween,
          children: [
            _NavButton(tooltip: 'Previous month'.tr, icon: Icons.chevron_left_rounded, color: _canGo(-1) ? fg : muted, onTap: _canGo(-1) ? () => onMonthChanged(DateTime(month.year, month.month - 1)) : null),
            // Ketuk judul untuk langsung memilih bulan dan tahun (tidak perlu menekan panah berkali-kali).
            Semantics(
              button: true,
              label: 'Pick month and year'.tr,
              child: InkWell(
                borderRadius: BorderRadius.circular(10.sp),
                onTap: () async {
                  final m = await MonthYearSheet.show(month: month, firstMonth: firstMonth, lastMonth: lastMonth);
                  if (m != null) onMonthChanged(m);
                },
                child: Padding(
                  padding: EdgeInsets.symmetric(horizontal: 8.sp, vertical: 6.sp),
                  child: Row(mainAxisSize: MainAxisSize.min, children: [
                    Text(DateFormat('MMMM y').format(month), style: AppText.bodyStrong.copyWith(fontSize: onDark ? 15.sp : 14.sp, fontWeight: FontWeight.w600, color: fg)),
                    Icon(Icons.arrow_drop_down_rounded, size: 20.sp, color: fg),
                  ]),
                ),
              ),
            ),
            _NavButton(tooltip: 'Next month'.tr, icon: Icons.chevron_right_rounded, color: _canGo(1) ? fg : muted, onTap: _canGo(1) ? () => onMonthChanged(DateTime(month.year, month.month + 1)) : null),
          ],
        ),
        if (showNav) SizedBox(height: 8.sp),
        Row(
          children: [
            for (final d in _weekdays(short: !onDark).map((e) => onDark ? e.toUpperCase() : e))
              Expanded(child: Text(d, textAlign: TextAlign.center, style: AppText.caption.copyWith(fontSize: 11.sp, letterSpacing: onDark ? 0.6 : 0, color: muted))),
          ],
        ),
        SizedBox(height: 4.sp),
        for (var r = 0; r < cells.length ~/ 7; r++)
          Padding(
            padding: EdgeInsets.only(bottom: 2.sp),
            child: Row(children: [
              for (var c = 0; c < 7; c++) Expanded(child: _cell(cells[r * 7 + c], today)),
            ]),
          ),
      ],
    );
  }

  Widget _cell(DateTime? day, DateTime today) {
    if (day == null) return SizedBox(height: 38.sp);
    final isSel = selected.any((s) => sameDay(s, day));
    final isHoliday = holidays.any((h) => sameDay(h, day));
    final isWeekend = day.weekday >= 6;
    final enabled = isEnabled?.call(day) ?? true;
    final isToday = sameDay(day, today);
    final dot = dots.entries.where((e) => sameDay(e.key, day)).map((e) => e.value).firstOrNull;

    final selBg = onDark ? appWhite : appInk;
    final selFg = onDark ? appInk : appWhite;
    Color numColor;
    if (isSel) {
      numColor = selFg;
    } else if (!enabled) {
      numColor = onDark ? appOnDarkLine : appLineStrong;
    } else if (isHoliday || isWeekend) {
      numColor = onDark ? appToastError : appDanger;
    } else if (onDark && day.isAfter(today)) {
      // Canvas Calendar: hari yang belum datang lebih redup.
      numColor = appOnDarkFaint;
    } else {
      numColor = onDark ? appOnDark : appInk;
    }

    return Semantics(
      button: enabled,
      selected: isSel,
      label: '${DateFormat('d MMMM').format(day)}${isHoliday ? ', ${'Holiday'.tr}' : ''}${isToday ? ', ${'today'.tr}' : ''}',
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: enabled ? () => onDayTap(day) : null,
        child: Container(
          height: 38.sp,
          margin: EdgeInsets.symmetric(horizontal: 1.sp),
          decoration: BoxDecoration(
            color: isSel ? selBg : Colors.transparent,
            borderRadius: BorderRadius.circular(10.sp),
            border: isToday && !isSel && onDark ? Border.all(color: appOnDarkFaint) : null,
          ),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Text(
                '${day.day}',
                style: AppText.bodyStrong.copyWith(fontSize: 13.sp, color: numColor, fontWeight: isSel || (isToday && onDark) ? FontWeight.w600 : FontWeight.w400),
              ),
              SizedBox(height: 3.sp),
              Container(
                width: 5.sp,
                height: 5.sp,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: dot ?? (isHoliday ? (isSel ? selFg : (onDark ? appToastError : appDanger)) : null),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _NavButton extends StatelessWidget {
  const _NavButton({required this.tooltip, required this.icon, required this.color, this.onTap});

  final String tooltip;
  final IconData icon;
  final Color color;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Tooltip(
      message: tooltip,
      child: InkResponse(
        onTap: onTap,
        radius: 20.sp,
        child: SizedBox(width: 36.sp, height: 36.sp, child: Icon(icon, color: color, size: 20.sp)),
      ),
    );
  }
}

/// Pilih bulan dan tahun sekaligus, dibuka dari judul [EssMonthCalendar]: dua roda (Bulan | Tahun) seperti Time picker, Cancel / Done.
/// Roda tahun berisi ±10 tahun; tahun dan bulan di luar rentang tampil pudar dan roda pindah ke yang terdekat yang boleh.
class MonthYearSheet {
  MonthYearSheet._();

  static Future<DateTime?> show({required DateTime month, DateTime? firstMonth, DateTime? lastMonth}) {
    return EssBottomSheet.show<DateTime>(
      title: 'Month and year'.tr,
      showClose: false,
      child: _MonthYearBody(month: month, firstMonth: firstMonth, lastMonth: lastMonth),
    );
  }
}

class _MonthYearBody extends StatefulWidget {
  const _MonthYearBody({required this.month, this.firstMonth, this.lastMonth});

  final DateTime month;
  final DateTime? firstMonth;
  final DateTime? lastMonth;

  @override
  State<_MonthYearBody> createState() => _MonthYearBodyState();
}

class _MonthYearBodyState extends State<_MonthYearBody> {
  /// Roda tahun selalu 10 tahun ke belakang dan ke depan dari bulan yang sedang tampil
  /// (diperluas bila rentang kolom lebih panjang, mis. masa berlaku paspor 15 tahun).
  /// Tahun di luar rentang kolom tampil pudar, seperti bulan.
  late final int _firstYear = math.min(widget.month.year - 10, widget.firstMonth?.year ?? widget.month.year);
  late final int _lastYear = math.max(widget.month.year + 10, widget.lastMonth?.year ?? widget.month.year);
  late final _years = [for (var y = _firstYear; y <= _lastYear; y++) '$y'];
  late final _months = [for (var m = 1; m <= 12; m++) DateFormat('MMMM').format(DateTime(2000, m))];

  late int _yearIndex = (widget.month.year - _firstYear).clamp(0, _years.length - 1);
  late int _monthIndex = widget.month.month - 1;

  int get _year => _firstYear + _yearIndex;

  bool _yearAllowed(int index) {
    final y = _firstYear + index;
    return (widget.firstMonth == null || y >= widget.firstMonth!.year) && (widget.lastMonth == null || y <= widget.lastMonth!.year);
  }

  bool _monthAllowed(int index) => _allowed(_year, index);

  bool _allowed(int year, int monthIndex) {
    final x = DateTime(year, monthIndex + 1);
    final first = widget.firstMonth, last = widget.lastMonth;
    if (first != null && x.isBefore(DateTime(first.year, first.month))) return false;
    if (last != null && x.isAfter(DateTime(last.year, last.month))) return false;
    return true;
  }

  /// Tahun dan bulan terdekat yang boleh (jaga-jaga bila Done ditekan sebelum roda selesai pindah).
  DateTime get _result {
    var year = _year;
    if (widget.firstMonth != null && year < widget.firstMonth!.year) year = widget.firstMonth!.year;
    if (widget.lastMonth != null && year > widget.lastMonth!.year) year = widget.lastMonth!.year;
    for (var d = 0; d < 12; d++) {
      for (final i in [_monthIndex - d, _monthIndex + d]) {
        if (i >= 0 && i < 12 && _allowed(year, i)) return DateTime(year, i + 1);
      }
    }
    return DateTime(year, _monthIndex + 1);
  }

  @override
  Widget build(BuildContext context) {
    return Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Stack(alignment: Alignment.center, children: [
        EssWheel.band(),
        Row(mainAxisAlignment: MainAxisAlignment.center, children: [
          EssWheel(items: _months, value: _monthIndex, width: 150.sp, label: 'Month'.tr, enabled: _monthAllowed, onChanged: (i) => setState(() => _monthIndex = i)),
          EssWheel(items: _years, value: _yearIndex, width: 90.sp, label: 'Year'.tr, enabled: _yearAllowed, onChanged: (i) => setState(() => _yearIndex = i)),
        ]),
      ]),
      SizedBox(height: 12.sp),
      Row(children: [
        Expanded(child: EssButton(label: 'Cancel'.tr, variant: EssButtonVariant.secondary, size: EssButtonSize.medium, onPressed: () => Get.back())),
        SizedBox(width: 8.sp),
        Expanded(child: EssButton(label: 'Done'.tr, size: EssButtonSize.medium, onPressed: () => Get.back(result: _result))),
      ]),
    ]);
  }
}

/// Judul bulan dengan panah, untuk dipakai di luar kalender (baris atas header Activity).
class EssMonthNav extends StatelessWidget {
  const EssMonthNav({super.key, required this.month, required this.onMonthChanged});

  final DateTime month;
  final ValueChanged<DateTime> onMonthChanged;

  @override
  Widget build(BuildContext context) {
    return Row(mainAxisSize: MainAxisSize.min, children: [
      _NavButton(tooltip: 'Previous month'.tr, icon: Icons.chevron_left_rounded, color: appOnDark, onTap: () => onMonthChanged(DateTime(month.year, month.month - 1))),
      SizedBox(
        width: 120.sp,
        child: Text(DateFormat('MMMM y').format(month), textAlign: TextAlign.center, style: AppText.bodyStrong.copyWith(fontSize: 15.sp, color: appOnDark)),
      ),
      _NavButton(tooltip: 'Next month'.tr, icon: Icons.chevron_right_rounded, color: appOnDark, onTap: () => onMonthChanged(DateTime(month.year, month.month + 1))),
    ]);
  }
}

/// Tanda satu hari di [EssStatusCalendar]: titik berwarna, atau hanya garis tepi (libur).
class EssDayMark {
  const EssDayMark(this.color, {this.outlined = false, this.label});

  final Color color;
  final bool outlined;

  /// Untuk pembaca layar, contoh "late".
  final String? label;
}

/// Kalender bulan hanya-baca dengan titik status per hari (canvas MemberStatus: kalender kehadiran).
/// Akhir pekan dan hari libur merah, hari setelah [today] redup; [today] diberi bingkai.
class EssStatusCalendar extends StatelessWidget {
  const EssStatusCalendar({super.key, required this.month, required this.marks, this.today});

  final DateTime month;

  /// Tanda per tanggal (jam diabaikan).
  final Map<DateTime, EssDayMark> marks;
  final DateTime? today;

  @override
  Widget build(BuildContext context) {
    final first = DateTime(month.year, month.month, 1);
    final days = DateTime(month.year, month.month + 1, 0).day;
    final lead = first.weekday % 7; // Minggu = 0
    final cells = <DateTime?>[
      for (var i = 0; i < lead; i++) null,
      for (var d = 1; d <= days; d++) DateTime(month.year, month.month, d),
    ];
    while (cells.length % 7 != 0) {
      cells.add(null);
    }
    final byDay = {for (final e in marks.entries) dateOnly(e.key): e.value};

    return Column(mainAxisSize: MainAxisSize.min, children: [
      Row(children: [
        for (final d in _weekdays()) Expanded(child: Text(d, textAlign: TextAlign.center, style: AppText.caption)),
      ]),
      SizedBox(height: 4.sp),
      for (var r = 0; r < cells.length ~/ 7; r++)
        Padding(
          padding: EdgeInsets.only(bottom: 2.sp),
          child: Row(children: [for (var c = 0; c < 7; c++) Expanded(child: _cell(cells[r * 7 + c], byDay))]),
        ),
    ]);
  }

  Widget _cell(DateTime? day, Map<DateTime, EssDayMark> byDay) {
    if (day == null) return SizedBox(height: 40.sp);
    final mark = byDay[day];
    final isToday = today != null && sameDay(day, today!);
    final red = day.weekday >= 6 || (mark?.outlined ?? false);
    final muted = today != null && day.isAfter(dateOnly(today!));
    return Semantics(
      label: '${DateFormat('d MMMM').format(day)}${mark?.label == null ? '' : ', ${mark!.label}'}${isToday ? ', ${'today'.tr}' : ''}',
      child: Container(
        height: 40.sp,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(12.sp),
          border: isToday ? Border.all(color: appInk, width: 1.5) : null,
        ),
        child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
          Text('${day.day}',
              style: AppText.bodyStrong.copyWith(
                fontWeight: isToday ? FontWeight.w600 : FontWeight.w500,
                color: red ? appDanger : (muted ? appTextFaint : appInk),
              )),
          SizedBox(height: 3.sp),
          Container(
            width: 6.sp,
            height: 6.sp,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: mark == null || mark.outlined ? null : mark.color,
              border: mark != null && mark.outlined ? Border.all(color: mark.color, width: 1.5) : null,
            ),
          ),
        ]),
      ),
    );
  }
}

/// Nama hari Minggu–Sabtu dalam bahasa aplikasi (ikut `Intl.defaultLocale`).
/// `short` = satu huruf (S M S R K J S), selain itu tiga huruf (Min Sen ...).
List<String> _weekdays({bool short = false}) => [
      for (var i = 0; i < 7; i++)
        short ? DateFormat.E().format(DateTime(2023, 1, 1 + i)).substring(0, 1) : DateFormat.E().format(DateTime(2023, 1, 1 + i)),
    ];
