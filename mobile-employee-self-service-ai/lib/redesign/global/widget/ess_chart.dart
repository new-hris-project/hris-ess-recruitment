import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

/// Garis putus-putus mendatar 1.5 (canvas: border-top dashed), contoh garis target 100%.
class EssDashedLine extends StatelessWidget {
  const EssDashedLine({super.key, this.color = appInk});

  final Color color;

  @override
  Widget build(BuildContext context) => CustomPaint(size: const Size(double.infinity, 1.5), painter: _DashPainter(color));
}

class _DashPainter extends CustomPainter {
  _DashPainter(this.color);

  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = color
      ..strokeWidth = 1.5;
    for (var x = 0.0; x < size.width; x += 7) {
      canvas.drawLine(Offset(x, 0.75), Offset((x + 4).clamp(0, size.width), 0.75), paint);
    }
  }

  @override
  bool shouldRepaint(covariant _DashPainter oldDelegate) => oldDelegate.color != color;
}

/// Satu keterangan grafik: kotak warna 10 (atau garis putus-putus) + label.
class EssLegend extends StatelessWidget {
  const EssLegend({super.key, required this.color, required this.label, this.dashed = false, this.dot = false, this.outlined = false});

  final Color color;
  final String label;

  /// Garis putus-putus, untuk garis target.
  final bool dashed;

  /// Titik bulat 8 (kalender kehadiran) bukan kotak 10.
  final bool dot;

  /// Hanya garis tepi (contoh: Holiday).
  final bool outlined;

  @override
  Widget build(BuildContext context) {
    return Row(mainAxisSize: MainAxisSize.min, children: [
      if (dashed)
        SizedBox(width: 12.sp, child: EssDashedLine(color: color))
      else
        Container(
          width: (dot ? 8 : 10).sp,
          height: (dot ? 8 : 10).sp,
          decoration: BoxDecoration(
            color: outlined ? null : color,
            border: outlined ? Border.all(color: color, width: 1.5) : null,
            shape: dot ? BoxShape.circle : BoxShape.rectangle,
            borderRadius: dot ? null : BorderRadius.circular(2),
          ),
        ),
      SizedBox(width: 6.sp),
      Text(label.tr, style: AppText.caption.copyWith(color: appInkSoft)),
    ]);
  }
}

/// Grafik kolom dengan garis target putus-putus (canvas KpiDetail): angka di atas, label di bawah.
/// Skala mulai dari [floor] supaya beda 96 dan 104 tetap terlihat; puncak minimal [target] + 4.
class EssTargetBars extends StatelessWidget {
  const EssTargetBars({
    super.key,
    required this.values,
    required this.labels,
    this.target = 100,
    this.floor = 80,
    this.metColor = appBlueBright,
    this.belowColor = appChartLate,
  });

  final List<double> values;
  final List<String> labels;
  final double target;
  final double floor;
  final Color metColor;
  final Color belowColor;

  @override
  Widget build(BuildContext context) {
    final top = values.fold<double>(target + 4, (m, v) => v > m ? v : m);
    final barMax = 144.sp;
    double barOf(double v) => (barMax * (v - floor) / (top - floor)).clamp(4.sp, barMax);
    final labelH = 13.sp;
    final gap = 6.sp;
    final small = AppText.caption.copyWith(fontSize: 10.sp, height: 1.2);

    return Padding(
      padding: EdgeInsets.only(top: 8.sp),
      child: SizedBox(
        height: barMax + labelH + gap * 2 + 14.sp,
        child: Stack(children: [
          Positioned(left: 0, right: 0, bottom: labelH + gap + barOf(target), child: const EssDashedLine()),
          Row(crossAxisAlignment: CrossAxisAlignment.end, spacing: 6.sp, children: [
            for (final (i, v) in values.indexed)
              Expanded(
                child: Column(mainAxisAlignment: MainAxisAlignment.end, children: [
                  Text(v.round().toString(), style: small.copyWith(color: appInkSoft)),
                  SizedBox(height: gap),
                  Container(
                    height: barOf(v),
                    constraints: BoxConstraints(maxWidth: 22.sp),
                    decoration: BoxDecoration(color: v >= target ? metColor : belowColor, borderRadius: BorderRadius.vertical(top: Radius.circular(4.sp))),
                  ),
                  SizedBox(height: gap),
                  SizedBox(height: labelH, child: Text(i < labels.length ? labels[i] : '', style: small)),
                ]),
              ),
          ]),
        ]),
      ),
    );
  }
}
