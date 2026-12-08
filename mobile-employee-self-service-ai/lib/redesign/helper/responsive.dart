import 'dart:math' as math;

import 'package:flutter/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';

/// Lebar maksimum isi screen, sheet dan bar bawah di layar lebar (Fold terbuka, tablet).
/// Di HP (lebar < 600) tidak berpengaruh: tampilan sama persis dengan canvas.
/// Ikut pilihan Font size, jadi teks Large tetap punya ruang yang sama.
const double appContentMaxWidth = 600;

/// Kelompok lebar layar (Material window size classes).
enum ScreenWidthClass { compact, medium, expanded }

extension ResponsiveContext on BuildContext {
  /// compact < 600 (HP, Fold tertutup) · medium 600–839 (Fold terbuka, tablet tegak) · expanded ≥ 840 (tablet miring).
  ScreenWidthClass get widthClass {
    final w = MediaQuery.sizeOf(this).width;
    if (w < 600) return ScreenWidthClass.compact;
    if (w < 840) return ScreenWidthClass.medium;
    return ScreenWidthClass.expanded;
  }

  /// Jarak tambahan kiri-kanan supaya isi selebar [appContentMaxWidth] berada di tengah layar.
  double get contentInset => math.max(0, (MediaQuery.sizeOf(this).width - appContentMaxWidth.sp) / 2);
}

/// Batasi lebar [child] ke [appContentMaxWidth] dan letakkan di tengah. Tinggi mengikuti child,
/// jadi aman dipakai di bar bawah, header dan sheet. Latar di luar widget ini tetap selebar layar.
class EssContentWidth extends StatelessWidget {
  const EssContentWidth({super.key, required this.child, this.alignment = Alignment.topCenter});

  final Widget child;
  final Alignment alignment;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(builder: (context, box) {
      final max = appContentMaxWidth.sp;
      if (!box.hasBoundedWidth || box.maxWidth <= max) return child;
      return Align(alignment: alignment, heightFactor: 1, child: SizedBox(width: max, child: child));
    });
  }
}
