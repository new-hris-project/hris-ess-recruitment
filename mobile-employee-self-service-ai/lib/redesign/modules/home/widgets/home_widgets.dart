import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/model/model_dashboard.dart';

/// Tile cepat di header Home (LEAVE · TRIP · CLAIM · MORE).
class HomeQuickTile extends StatelessWidget {
  const HomeQuickTile({super.key, required this.icon, required this.label, required this.onTap, this.badge = 0, this.inDevelopment = false});

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  /// Angka merah di pojok kanan atas (MSS: jumlah approval per jenis).
  final int badge;

  /// Titik kuning "In development" di pojok kanan atas (MSS: Face Card).
  final bool inDevelopment;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: appTileSurface,
      borderRadius: BorderRadius.circular(10.sp),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(10.sp),
        child: Container(
          height: 74.sp,
          padding: EdgeInsets.all(10.sp),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Container(
                  width: 22.sp,
                  height: 22.sp,
                  decoration: BoxDecoration(color: appInk, borderRadius: BorderRadius.circular(5.sp)),
                  child: Icon(icon, size: 13.sp, color: appWhite),
                ),
                const Spacer(),
                if (inDevelopment) const EssDevDot(),
                if (badge > 0)
                  Container(
                    constraints: BoxConstraints(minWidth: 18.sp),
                    height: 18.sp,
                    alignment: Alignment.center,
                    padding: EdgeInsets.symmetric(horizontal: 4.sp),
                    decoration: BoxDecoration(color: appDangerBright, borderRadius: BorderRadius.circular(radiusPill)),
                    child: Text('$badge', style: AppText.badge.copyWith(fontSize: 11.sp, color: appWhite)),
                  ),
              ]),
              Text(label, style: AppText.badge.copyWith(fontSize: 10.5.sp, letterSpacing: 0.6, color: appInk)),
            ],
          ),
        ),
      ),
    );
  }
}

/// Kartu "Today's attendance" di header Home: jam masuk/keluar, lama kerja, bar shift, lokasi kantor.
/// Semua dari `today` di GET /dashboard; jam "Now" diperbarui tiap menit.
class HomeTodayCard extends StatefulWidget {
  const HomeTodayCard({super.key, required this.data, required this.onHistory});

  final DashboardToday data;
  final VoidCallback onHistory;

  @override
  State<HomeTodayCard> createState() => _HomeTodayCardState();
}

class _HomeTodayCardState extends State<HomeTodayCard> {
  late final Timer _timer;
  DateTime _now = DateTime.now();

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(const Duration(minutes: 1), (_) => setState(() => _now = DateTime.now()));
  }

  @override
  void dispose() {
    _timer.cancel();
    super.dispose();
  }

  /// "08:21" → 501 menit; null kalau bukan jam.
  static int? _minutes(String? hhmm) {
    final p = (hhmm ?? '').split(':');
    if (p.length < 2) return null;
    final h = int.tryParse(p[0]), m = int.tryParse(p[1]);
    return h == null || m == null ? null : h * 60 + m;
  }

  static String _duration(int m) => m % 60 == 0
      ? '@hoursh'.trWith({'hours': '${m ~/ 60}'})
      : '@hoursh @minutesm'.trWith({'hours': '${m ~/ 60}', 'minutes': '${m % 60}'});

  @override
  Widget build(BuildContext context) {
    final d = widget.data;
    final isToday = d.date == null || DateUtils.isSameDay(d.date, _now);
    final (label, color, background) = switch (d.status) {
      TodayStatus.present => ('Present'.tr, appSuccess, appSuccessChip),
      TodayStatus.late => ('Late'.tr, appWarning, appWarningSoft),
      TodayStatus.leave => ('On leave'.tr, appBlue, appBlueSoft),
      TodayStatus.trip => ('On trip'.tr, appPurple, appPurpleSoft),
      TodayStatus.holiday => ('Holiday'.tr, appTextMuted, appSurfaceMuted),
      TodayStatus.off => ('Day off'.tr, appTextMuted, appSurfaceMuted),
      TodayStatus.absent => ('Absent'.tr, appDanger, appDangerSoft),
      TodayStatus.notIn => ('Not in yet'.tr, appTextMuted, appSurfaceMuted),
    };

    // Shift yang lewat tengah malam: jam setelah 00:00 dihitung +24 jam.
    final start = _minutes(d.shiftStart), rawEnd = _minutes(d.shiftEnd);
    final end = start != null && rawEnd != null && rawEnd <= start ? rawEnd + 1440 : rawEnd;
    int? onShift(int? m) => m == null || start == null || end == null || end < 1440 || m >= start ? m : m + 1440;
    final checkIn = _minutes(d.checkIn);
    final checkOut = onShift(_minutes(d.checkOut));
    final now = onShift(_now.hour * 60 + _now.minute)!;

    final early = checkIn == null || start == null ? null : start - checkIn;
    final workedUntil = checkOut ?? (isToday ? now : null);
    final worked = checkIn == null || workedUntil == null || workedUntil < checkIn ? null : workedUntil - checkIn;
    final shiftLength = start == null || end == null ? null : end - start;

    // Posisi di bar shift: jam pulang kalau sudah check out, selain itu jam sekarang.
    final marker = checkOut ?? now;
    final ratio = shiftLength == null || shiftLength <= 0 ? null : ((marker - start!) / shiftLength).clamp(0.0, 1.0);

    return _TodayCardFrame(
      onHistory: widget.onHistory,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        SizedBox(height: 4.sp),
        Row(crossAxisAlignment: CrossAxisAlignment.start, spacing: 8.sp, children: [
          Expanded(
            child: EssHeaderStat(
              'Check in'.tr,
              d.checkIn ?? '--:--',
              valueSize: 22,
              note: switch (early) {
                null => d.shiftStart == null ? null : 'Starts @shiftStart'.trWith({'shiftStart': '${d.shiftStart}'}),
                0 => 'On time'.tr,
                > 0 => '@early min early'.trWith({'early': '$early'}),
                _ => '@value min late'.trWith({'value': '${-early}'}),
              },
              noteColor: switch (early) { null || 0 => appOnDarkFaint, > 0 => appSuccessChip, _ => appWarningBorder },
            ),
          ),
          Expanded(
            child: EssHeaderStat('Check out'.tr, d.checkOut ?? '--:--', valueSize: 22, note: d.shiftEnd == null ? null : 'Ends @shiftEnd'.trWith({'shiftEnd': '${d.shiftEnd}'})),
          ),
          Expanded(
            child: EssHeaderStat('Worked'.tr, worked == null ? '--' : _duration(worked), valueSize: 22, note: shiftLength == null ? null : 'of @value shift'.trWith({'value': _duration(shiftLength)})),
          ),
        ]),
        if (ratio != null && isToday) ...[
          SizedBox(height: 16.sp),
          _ShiftBar(ratio: ratio, filled: checkIn != null, start: d.shiftStart!, end: d.shiftEnd!, marker: d.checkOut != null ? 'Out @checkOut'.trWith({'checkOut': '${d.checkOut}'}) : 'Now @value'.trWith({'value': DateFormat('HH:mm').format(_now)})),
        ],
        // Baris bawah: lokasi kantor di kiri, status hari ini di kanan.
        SizedBox(height: 12.sp),
        const Divider(color: appOnDarkCardLine, height: 1),
        SizedBox(height: 10.sp),
        Row(children: [
          if (d.location != null) ...[
            Icon(Icons.location_on_outlined, size: 16.sp, color: appOnDarkFaint),
            SizedBox(width: 6.sp),
            Expanded(child: Text(d.location!, style: AppText.caption.copyWith(color: appOnDarkMuted), maxLines: 1, overflow: TextOverflow.ellipsis)),
            SizedBox(width: 8.sp),
          ] else
            const Spacer(),
          EssBadge(label: label, color: color, background: background),
        ]),
      ]),
    );
  }
}

/// Bingkai kartu "Today's attendance": judul + History, dipakai kartu asli dan versi memuat.
class _TodayCardFrame extends StatelessWidget {
  const _TodayCardFrame({required this.onHistory, required this.child});

  final VoidCallback onHistory;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: appOnDarkCard,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14.sp), side: const BorderSide(color: appOnDarkCardLine)),
      child: Padding(
        padding: EdgeInsets.fromLTRB(14.sp, 6.sp, 6.sp, 12.sp),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Row(children: [
            Expanded(child: Text("Today's attendance".tr, style: AppText.bodyStrong.copyWith(fontSize: 14.sp, fontWeight: FontWeight.w700, color: appOnDark), overflow: TextOverflow.ellipsis)),
            TextButton(
              onPressed: onHistory,
              style: TextButton.styleFrom(padding: EdgeInsets.only(left: 6.sp, right: 2.sp), minimumSize: Size(44.sp, 40.sp)),
              child: Row(mainAxisSize: MainAxisSize.min, children: [
                Text('History'.tr, style: AppText.label.copyWith(color: appOnDarkMuted)),
                Icon(Icons.chevron_right_rounded, size: 18.sp, color: appOnDarkMuted),
              ]),
            ),
          ]),
          Padding(padding: EdgeInsets.only(right: 8.sp), child: child),
        ]),
      ),
    );
  }
}

/// Versi memuat dari [HomeTodayCard]: bingkai dan judul asli, isinya blok berdenyut seperti LoadingView.
/// Tingginya mengikuti kartu hari kerja biasa supaya isi header tidak melompat saat data datang.
class HomeTodayCardLoading extends StatefulWidget {
  const HomeTodayCardLoading({super.key, required this.onHistory});

  final VoidCallback onHistory;

  @override
  State<HomeTodayCardLoading> createState() => _HomeTodayCardLoadingState();
}

class _HomeTodayCardLoadingState extends State<HomeTodayCardLoading> with SingleTickerProviderStateMixin {
  late final AnimationController _pulse = AnimationController(vsync: this, duration: const Duration(milliseconds: 900))..repeat(reverse: true);

  @override
  void dispose() {
    _pulse.dispose();
    super.dispose();
  }

  Widget _stat(String label, String value, String note) => Expanded(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
          _TodaySkeletonText(label, AppText.eyebrow.copyWith(fontSize: 10.sp)),
          SizedBox(height: 2.sp),
          _TodaySkeletonText(value, AppText.bodyStrong.copyWith(fontSize: 22.sp)),
          SizedBox(height: 2.sp),
          _TodaySkeletonText(note, AppText.caption.copyWith(fontSize: 11.5.sp)),
        ]),
      );

  @override
  Widget build(BuildContext context) {
    return _TodayCardFrame(
      onHistory: widget.onHistory,
      child: Semantics(
        label: "Loading today's attendance".tr,
        child: ExcludeSemantics(
          child: FadeTransition(
            opacity: Tween(begin: 0.45, end: 1.0).animate(_pulse),
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              SizedBox(height: 4.sp),
              Row(crossAxisAlignment: CrossAxisAlignment.start, spacing: 8.sp, children: [
                _stat('CHECK IN'.tr, '00:00', 'Starts 00:00'.tr),
                _stat('CHECK OUT'.tr, '00:00', 'Ends 00:00'.tr),
                _stat('WORKED'.tr, '0h 00m'.tr, 'of 0h shift'.tr),
              ]),
              SizedBox(height: 16.sp),
              // Sama dengan _ShiftBar: titik 14, garis 6, jam di bawahnya.
              SizedBox(
                height: 14.sp,
                child: Center(child: Container(height: 6.sp, decoration: BoxDecoration(color: appOnDarkLine, borderRadius: BorderRadius.circular(radiusPill)))),
              ),
              SizedBox(height: 6.sp),
              Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
                _TodaySkeletonText('00:00', AppText.caption),
                _TodaySkeletonText('00:00', AppText.caption),
              ]),
              SizedBox(height: 12.sp),
              const Divider(color: appOnDarkCardLine, height: 1),
              SizedBox(height: 10.sp),
              Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
                _TodaySkeletonText('Head office location'.tr, AppText.caption),
                // Ruang badge sama dengan EssBadge.
                Padding(padding: EdgeInsets.symmetric(vertical: 3.sp), child: _TodaySkeletonText('Not in yet'.tr, AppText.badge)),
              ]),
            ]),
          ),
        ),
      ),
    );
  }
}

/// Blok abu seukuran satu baris teks: teks contoh tak terlihat menentukan lebar dan tinggi barisnya.
class _TodaySkeletonText extends StatelessWidget {
  const _TodaySkeletonText(this.sample, this.style);

  final String sample;
  final TextStyle style;

  @override
  Widget build(BuildContext context) {
    return Stack(children: [
      Text(sample, style: style.copyWith(color: Colors.transparent), maxLines: 1),
      Positioned.fill(
        child: Padding(
          padding: EdgeInsets.symmetric(vertical: 2.sp),
          child: DecoratedBox(decoration: BoxDecoration(color: appOnDarkLine, borderRadius: BorderRadius.circular(4.sp))),
        ),
      ),
    ]);
  }
}

/// Bar shift (jam masuk → jam pulang) dengan titik di jam sekarang / jam check out.
class _ShiftBar extends StatelessWidget {
  const _ShiftBar({required this.ratio, required this.filled, required this.start, required this.end, required this.marker});

  final double ratio;

  /// Bagian yang sudah dilewati diwarnai hanya kalau sudah check in.
  final bool filled;
  final String start;
  final String end;
  final String marker;

  @override
  Widget build(BuildContext context) {
    final thumb = 14.sp;
    final edge = AppText.caption.copyWith(color: appOnDarkFaint);
    return Semantics(
      label: 'Shift @start to @end, @marker'.trWith({'start': start, 'end': end, 'marker': marker}),
      child: LayoutBuilder(builder: (context, c) {
        final x = (c.maxWidth - thumb) * ratio;
        return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          SizedBox(
            height: thumb,
            child: Stack(alignment: Alignment.centerLeft, children: [
              Container(height: 6.sp, decoration: BoxDecoration(color: appOnDarkCardLine, borderRadius: BorderRadius.circular(radiusPill))),
              if (filled)
                Container(
                  width: x + thumb / 2,
                  height: 6.sp,
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(radiusPill),
                    gradient: const LinearGradient(colors: [appSuccessChip, appChartLeave]),
                  ),
                ),
              Positioned(
                left: x,
                child: Container(
                  width: thumb,
                  height: thumb,
                  decoration: BoxDecoration(color: appOnDark, shape: BoxShape.circle, border: Border.all(color: appOnDarkLine, width: 3)),
                ),
              ),
            ]),
          ),
          SizedBox(height: 6.sp),
          Row(children: [
            Text(start, style: edge),
            Expanded(
              // Label tengah ikut posisi titik; disembunyikan kalau terlalu dekat ke tepi.
              child: ratio < 0.15 || ratio > 0.85 ? const SizedBox.shrink() : Align(alignment: Alignment(((ratio - 0.5) * 2.6).clamp(-1.0, 1.0), 0), child: Text(marker, style: edge.copyWith(color: appOnDarkMuted))),
            ),
            Text(end, style: edge),
          ]),
        ]);
      }),
    );
  }
}

/// Kartu kehadiran bulan ini (canvas Home · Attendance): grafik setengah lingkaran + legenda.
class HomeAttendanceCard extends StatelessWidget {
  const HomeAttendanceCard({super.key, required this.data, required this.onOpen});

  final DashboardAttendance data;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    final (rateColor, rateBg) = switch (data.rateLabel) {
      'Excellent' => (appSuccess, appSuccessChip),
      'Very good' => (appBlue, appBlueSoft),
      'Good' => (appWarning, appWarningSoft),
      'Fair' => (appPurple, appPurpleSoft),
      _ => (appDanger, appDangerSoft),
    };
    final parts = [
      ('Present'.tr, data.present, appChartPresent),
      ('Leave'.tr, data.leave, appChartLeave),
      ('Late'.tr, data.late, appChartLate),
      ('Absent'.tr, data.absent, appChartAbsent),
    ];

    return Container(
      padding: EdgeInsets.all(16.sp),
      decoration: BoxDecoration(borderRadius: BorderRadius.circular(20.sp), border: Border.all(color: appLine)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('Attendance · @value'.trWith({'value': Format.monthYear(DateTime.now())}), style: AppText.label),
                  SizedBox(height: 2.sp),
                  Wrap(
                    crossAxisAlignment: WrapCrossAlignment.center,
                    spacing: 8.sp,
                    children: [
                      Text('Attendance rate'.tr, style: AppText.title.copyWith(fontSize: 22.sp, fontWeight: FontWeight.w500)),
                      Container(
                        padding: EdgeInsets.symmetric(horizontal: 8.sp, vertical: 3.sp),
                        decoration: BoxDecoration(color: rateBg, borderRadius: BorderRadius.circular(8.sp)),
                        child: Text(data.rateLabel.tr, style: AppText.badge.copyWith(fontSize: 12.sp, color: rateColor)),
                      ),
                    ],
                  ),
                ]),
              ),
              Material(
                color: appSurfaceStat,
                shape: const CircleBorder(),
                child: IconButton(tooltip: 'Open attendance'.tr, onPressed: onOpen, icon: Icon(Icons.north_east_rounded, size: 18.sp, color: appInk)),
              ),
            ],
          ),
          SizedBox(height: 12.sp),
          Semantics(
            label: 'Attendance this month: @present present, @leave leave, @late late, @absent absent of @workDays work days, @percent percent rate'
                .trWith({'present': '${data.present}', 'leave': '${data.leave}', 'late': '${data.late}', 'absent': '${data.absent}', 'workDays': '${data.workDays}', 'percent': '${data.percent}'}),
            child: SizedBox(
              height: 150.sp,
              child: Stack(
                alignment: Alignment.bottomCenter,
                children: [
                  CustomPaint(
                    size: Size(double.infinity, 150.sp),
                    painter: HalfDonutPainter(values: [for (final p in parts) p.$2.toDouble()], colors: [for (final p in parts) p.$3]),
                  ),
                  Column(mainAxisSize: MainAxisSize.min, children: [
                    Text('${data.percent}%', style: AppText.hero.copyWith(color: appInk, fontWeight: FontWeight.w400, letterSpacing: -0.9)),
                    SizedBox(height: 4.sp),
                    Text('@present of @workDays work days present'.trWith({'present': '${data.present}', 'workDays': '${data.workDays}'}), style: AppText.label),
                  ]),
                ],
              ),
            ),
          ),
          SizedBox(height: 14.sp),
          Row(
            children: [
              for (final p in parts)
                Expanded(
                  child: Padding(
                    padding: EdgeInsets.symmetric(horizontal: 4.sp, vertical: 6.sp),
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Row(children: [
                        Container(width: 10.sp, height: 10.sp, decoration: BoxDecoration(color: p.$3, shape: BoxShape.circle)),
                        SizedBox(width: 6.sp),
                        // Kecilkan sedikit kalau tidak muat ("Terlambat") daripada dipotong jadi "Terlamb…".
                        Flexible(
                          child: FittedBox(
                            fit: BoxFit.scaleDown,
                            alignment: Alignment.centerLeft,
                            child: Text(p.$1, style: AppText.label.copyWith(color: appInkSoft), maxLines: 1),
                          ),
                        ),
                      ]),
                      SizedBox(height: 4.sp),
                      Padding(
                        padding: EdgeInsets.only(left: 16.sp),
                        child: Text('${p.$2}', style: AppText.section),
                      ),
                    ]),
                  ),
                ),
            ],
          ),
          SizedBox(height: 12.sp),
          // Canvas: tiga kotak angka di bawah legenda.
          Row(children: [
            for (final (i, (label, value)) in [
              ('Work days'.tr, data.workDays),
              ('On time'.tr, (data.present - data.late).clamp(0, data.present)),
              // Work days dari server dihitung sampai hari ini, jadi hari libur juga sampai hari ini (bukan sisa bulan).
              ('Off days'.tr, (DateTime.now().day - data.workDays).clamp(0, 31)),
            ].indexed) ...[
              if (i > 0) SizedBox(width: 8.sp),
              Expanded(child: HomeStatBox(label: label, value: '$value')),
            ],
          ]),
        ],
      ),
    );
  }
}

/// Kotak angka abu (canvas `.stat`: "Work days 23").
class HomeStatBox extends StatelessWidget {
  const HomeStatBox({super.key, required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(horizontal: 12.sp, vertical: 10.sp),
      decoration: BoxDecoration(color: appSurfaceStat, borderRadius: BorderRadius.circular(12.sp)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: AppText.caption),
        SizedBox(height: 2.sp),
        Text(value, style: AppText.title.copyWith(fontSize: 20.sp, fontWeight: FontWeight.w500)),
      ]),
    );
  }
}

/// Setengah donut bersegmen (canvas Home · Attendance rate, Mss · Team attendance).
class HalfDonutPainter extends CustomPainter {
  HalfDonutPainter({required this.values, required this.colors});

  final List<double> values;
  final List<Color> colors;

  @override
  void paint(Canvas canvas, Size size) {
    final stroke = size.height * 0.27; // canvas: busur tebal
    final radius = math.min(size.width / 2, size.height) - stroke / 2;
    final rect = Rect.fromCircle(center: Offset(size.width / 2, size.height), radius: radius);
    final total = values.fold<double>(0, (a, b) => a + b);
    final paint = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = stroke
      ..strokeCap = StrokeCap.butt;

    if (total <= 0) {
      canvas.drawArc(rect, math.pi, math.pi, false, paint..color = appLine);
      return;
    }
    const gap = 0.025;
    var start = math.pi;
    for (var i = 0; i < values.length; i++) {
      if (values[i] <= 0) continue;
      final sweep = math.pi * values[i] / total;
      canvas.drawArc(rect, start + gap / 2, math.max(sweep - gap, 0.001), false, paint..color = colors[i]);
      start += sweep;
    }
  }

  @override
  bool shouldRepaint(HalfDonutPainter old) => old.values != values;
}

/// Kotak dengan bar progres (canvas Home · "Annual leave available").
class HomeProgressBox extends StatelessWidget {
  const HomeProgressBox({super.key, required this.label, required this.value, required this.unit, required this.ratio, required this.caption, this.onTap, this.inDevelopment = false});

  final String label;
  final String value;
  final String unit;
  final double ratio;
  final String caption;
  final VoidCallback? onTap;

  /// Titik kuning "In development" di pojok kartu.
  final bool inDevelopment;

  @override
  Widget build(BuildContext context) => EssDevDot(show: inDevelopment, inset: -7, child: _box());

  Widget _box() {
    return Material(
      color: appWhite,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14.sp), side: const BorderSide(color: appLine)),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(14.sp),
        child: Padding(
          padding: EdgeInsets.all(12.sp),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(label, style: AppText.caption),
              SizedBox(height: 6.sp),
              Text.rich(TextSpan(
                text: value,
                style: AppText.title.copyWith(fontSize: 24.sp, fontWeight: FontWeight.w400, letterSpacing: -0.5),
                children: [TextSpan(text: ' $unit', style: AppText.label)],
              )),
              SizedBox(height: 6.sp),
              EssProgressBar(ratio: ratio),
              SizedBox(height: 6.sp),
              Text(caption, style: AppText.caption),
            ],
          ),
        ),
      ),
    );
  }
}

/// Bar progres tipis biru.
class EssProgressBar extends StatelessWidget {
  const EssProgressBar({super.key, required this.ratio});

  final double ratio;

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(radiusPill),
      child: LinearProgressIndicator(value: ratio.clamp(0, 1), minHeight: 6.sp, color: appBlueBright, backgroundColor: appLine),
    );
  }
}

/// Plafon medical (canvas Home · Medical claims): sisa per jenis rawat.
class HomeMedicalCard extends StatelessWidget {
  const HomeMedicalCard({super.key, required this.data});

  final DashboardMedical data;

  @override
  Widget build(BuildContext context) {
    final rows = [
      ('Outpatient'.tr, 'Rawat jalan', data.rawatJalan),
      ('Inpatient'.tr, 'Rawat inap', data.rawatInap),
    ].where((r) => r.$3 != null).toList();

    return Container(
      padding: EdgeInsets.all(12.sp),
      decoration: BoxDecoration(borderRadius: BorderRadius.circular(14.sp), border: Border.all(color: appLine)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          for (var i = 0; i < rows.length; i++) ...[
            if (i > 0) ...[SizedBox(height: 12.sp), const Divider(color: appSurfaceMuted, height: 1), SizedBox(height: 12.sp)],
            Row(children: [
              Expanded(
                // Bahasa Indonesia: nama terjemahan sama dengan nama aslinya, jadi cukup sekali.
                child: Text.rich(TextSpan(text: rows[i].$1 == rows[i].$2 ? rows[i].$1 : '${rows[i].$1} · ', style: AppText.label.copyWith(color: appInk), children: [
                  if (rows[i].$1 != rows[i].$2) TextSpan(text: rows[i].$2, style: AppText.label),
                ])),
              ),
              Text.rich(TextSpan(
                text: Format.rupiah(rows[i].$3!.sisaPlafon),
                style: AppText.label.copyWith(color: appInk, fontWeight: FontWeight.w500),
                children: [TextSpan(text: ' / ${Format.rupiahShort(rows[i].$3!.totalPlafon)}', style: AppText.label)],
              )),
            ]),
            SizedBox(height: 6.sp),
            EssProgressBar(ratio: rows[i].$3!.remainingRatio),
          ],
          SizedBox(height: 12.sp),
          Text('Annual limit @value · remaining amounts'.trWith({'value': '${DateTime.now().year}'}), style: AppText.caption),
        ],
      ),
    );
  }
}

/// Judul section dengan link di kanan ("Medical claims · Claim", "Recent activity · See all").
class HomeSectionTitle extends StatelessWidget {
  const HomeSectionTitle({super.key, required this.title, this.action, this.onAction});

  final String title;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(bottom: 6.sp),
      child: Row(children: [
        Expanded(child: Text(title.tr, style: AppText.title.copyWith(fontWeight: FontWeight.w500))),
        if (action != null)
          TextButton(
            onPressed: onAction,
            style: TextButton.styleFrom(padding: EdgeInsets.symmetric(horizontal: 4.sp), minimumSize: Size(44.sp, 36.sp)),
            child: Text(action!.tr, style: AppText.label.copyWith(color: appBlueBright)),
          ),
      ]),
    );
  }
}

/// Satu baris aktivitas terakhir (canvas Home · Recent activity).
class HomeActivityRow extends StatelessWidget {
  const HomeActivityRow({super.key, required this.item, this.onTap, this.showDivider = true});

  final ModelRecentActivity item;
  final VoidCallback? onTap;
  final bool showDivider;

  @override
  Widget build(BuildContext context) {
    final status = AppStatus.fromApi(item.status);
    final (icon, title, subtitle) = _describe(item);
    return InkWell(
      onTap: onTap,
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 10.sp),
        decoration: BoxDecoration(border: showDivider ? const Border(top: BorderSide(color: appSurfaceMuted)) : null),
        child: Row(children: [
          Container(
            width: 36.sp,
            height: 36.sp,
            decoration: BoxDecoration(borderRadius: BorderRadius.circular(8.sp), border: Border.all(color: appLine)),
            child: Icon(icon, size: 18.sp, color: appInk),
          ),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(title, style: AppText.bodyStrong),
              if (subtitle.isNotEmpty) Text(subtitle, style: AppText.caption),
            ]),
          ),
          SizedBox(width: 8.sp),
          ConstrainedBox(
            constraints: BoxConstraints(maxWidth: 110.sp),
            child: Text(
              status == AppStatus.unknown ? (item.status ?? '') : (status == AppStatus.pending ? 'Waiting'.tr : status.label),
              style: AppText.badge.copyWith(fontSize: 12.sp, color: status.color),
              textAlign: TextAlign.right,
            ),
          ),
        ]),
      ),
    );
  }

  static (IconData, String, String) _describe(ModelRecentActivity a) {
    switch (a.activityType) {
      case ActivityType.leave:
        return (Icons.event_outlined, a.activityName ?? 'Leave request'.tr, Format.dateRange(a.startDate, a.endDate));
      case ActivityType.permission:
        return (Icons.schedule_outlined, a.activityName ?? 'Permission'.tr, [Format.dayMonth(a.startDate), if (a.startTime != null) '${Format.hm(a.startTime)} – ${Format.hm(a.endTime)}'].where((s) => s.isNotEmpty).join(' · '));
      case ActivityType.trip:
        return (Icons.flight_takeoff_rounded, a.arrivalCity != null ? 'Business Trip · @arrivalCity'.trWith({'arrivalCity': '${a.arrivalCity}'}) : 'Business Trip'.tr, Format.dateRange(a.startDate, a.endDate));
      case ActivityType.medical:
        return (Icons.medical_services_outlined, 'Medical Claim'.tr, [if (a.claimAmount != null) Format.rupiah(a.claimAmount), Format.dayMonth(a.requestDate)].where((s) => s.isNotEmpty).join(' · '));
      case ActivityType.attendance:
        return (Icons.fingerprint_rounded, 'Attendance request'.tr, [Format.dayMonth(a.startDate), if (a.deskripsi != null) a.deskripsi!].where((s) => s.isNotEmpty).join(' · '));
      case ActivityType.other:
        return (Icons.description_outlined, a.activityName ?? 'Request'.tr, Format.dayMonth(a.requestDate));
    }
  }
}

/// Kotak info biru (canvas Mss · "Insight this week", Home · "Announcement").
class HomeInfoAside extends StatelessWidget {
  const HomeInfoAside({super.key, required this.icon, required this.title, required this.text, this.onTap, this.onClose});

  final IconData icon;
  final String title;
  final String text;
  final VoidCallback? onTap;
  final VoidCallback? onClose;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: appBlueSoft,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(radiusCard), side: const BorderSide(color: appBlueBorder)),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(radiusCard),
        child: Padding(
          padding: EdgeInsets.fromLTRB(14.sp, 12.sp, onClose == null ? 14.sp : 4.sp, 12.sp),
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Container(
              width: 32.sp,
              height: 32.sp,
              decoration: const BoxDecoration(color: appBlue, shape: BoxShape.circle),
              child: Icon(icon, size: 16.sp, color: appWhite),
            ),
            SizedBox(width: 12.sp),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(title, style: AppText.caption.copyWith(fontWeight: FontWeight.w600, color: appBlue)),
                SizedBox(height: 2.sp),
                Text(text, style: AppText.bodyStrong.copyWith(fontWeight: FontWeight.w400, height: 1.4)),
              ]),
            ),
            if (onClose != null) IconButton(tooltip: 'Dismiss'.tr, onPressed: onClose, icon: Icon(Icons.close_rounded, size: 18.sp, color: appTextMuted)),
          ]),
        ),
      ),
    );
  }
}

/// Baris list dengan ikon kotak bergaris (canvas Home · To do / New in documents).
class HomeListRow extends StatelessWidget {
  const HomeListRow({super.key, required this.icon, required this.title, this.subtitle, this.trailing, this.onTap, this.inDevelopment = false});

  final IconData icon;
  final String title;
  final String? subtitle;
  final Widget? trailing;
  final VoidCallback? onTap;

  /// Titik kuning "In development" di pojok ikon.
  final bool inDevelopment;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 10.sp),
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
        child: Row(children: [
          EssDevDot(
            show: inDevelopment,
            child: Container(
              width: 36.sp,
              height: 36.sp,
              decoration: BoxDecoration(borderRadius: BorderRadius.circular(8.sp), border: Border.all(color: appLine)),
              child: Icon(icon, size: 18.sp, color: appInk),
            ),
          ),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(title, style: AppText.bodyStrong),
              if ((subtitle ?? '').isNotEmpty) Text(subtitle!, style: AppText.caption, maxLines: 1, overflow: TextOverflow.ellipsis),
            ]),
          ),
          if (trailing != null) ...[SizedBox(width: 8.sp), trailing!],
        ]),
      ),
    );
  }
}

/// Angka kecil berwarna di kanan baris To do ("4", "2").
class HomeCountPill extends StatelessWidget {
  const HomeCountPill(this.count, {super.key, this.color = appBlue, this.background = appBlueSoft});

  final int count;
  final Color color;
  final Color background;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(horizontal: 8.sp, vertical: 2.sp),
      decoration: BoxDecoration(color: background, borderRadius: BorderRadius.circular(radiusPill)),
      child: Text('$count', style: AppText.badge.copyWith(fontSize: 12.sp, color: color)),
    );
  }
}
