import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

/// Card canvas: putih, garis tipis, sudut 16.
class EssCard extends StatelessWidget {
  const EssCard({super.key, required this.child, this.onTap, this.padding});

  final Widget child;
  final VoidCallback? onTap;
  final EdgeInsets? padding;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(bottom: 10.sp),
      child: Material(
        color: appWhite,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(radiusCard), side: const BorderSide(color: appLine)),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(padding: padding ?? EdgeInsets.all(14.sp), child: child),
        ),
      ),
    );
  }
}

/// Badge status ("Pending", "Approved HR"). Label dan warna dari AppStatus.
class StatusBadge extends StatelessWidget {
  const StatusBadge(this.status, {super.key});

  final AppStatus status;

  @override
  Widget build(BuildContext context) => EssBadge(label: status.label, color: status.color, background: status.background);
}

/// Badge bebas (jenis request "Leave", "Trip", peran "Mentor").
class EssBadge extends StatelessWidget {
  const EssBadge({super.key, required this.label, this.color = appBlue, this.background = appBlueSoft, this.icon});

  final String label;
  final Color color;
  final Color background;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(horizontal: 10.sp, vertical: 3.sp),
      decoration: BoxDecoration(color: background, borderRadius: BorderRadius.circular(radiusPill)),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (icon != null) ...[Icon(icon, size: 12.sp, color: color), SizedBox(width: 4.sp)],
          Text(label.tr, style: AppText.badge.copyWith(color: color)),
        ],
      ),
    );
  }
}

/// Avatar inisial ("RK", "AP").
class EssAvatar extends StatelessWidget {
  const EssAvatar({super.key, required this.initials, this.size = 40, this.onDark = false});

  final String initials;
  final double size;
  final bool onDark;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size.sp,
      height: size.sp,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: onDark ? appOnDarkFill : appBlueLight,
        border: onDark ? Border.all(color: appOnDarkLine) : null,
      ),
      child: Text(
        initials,
        style: AppText.badge.copyWith(fontSize: (size * 0.32).sp, color: onDark ? appOnDark : appBlueDeep),
      ),
    );
  }

  /// Inisial dari nama ("Rina Kartika" → "RK").
  static String initialsOf(String? name) {
    final parts = (name ?? '').trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty);
    return parts.take(2).map((p) => p[0].toUpperCase()).join();
  }
}

/// Info dengan ikon (i) di bawah form ("Your leader approves first, then HR.").
class EssInfoNote extends StatelessWidget {
  const EssInfoNote(this.text, {super.key, this.icon = Icons.info_outline_rounded, this.top, this.bottom = 0});

  final String text;
  final IconData icon;

  /// Jarak di atas catatan; null = 14.
  final double? top;

  /// Jarak di bawah catatan, untuk catatan yang diikuti tombol atau kartu.
  final double bottom;

  @override
  Widget build(BuildContext context) {
    final style = AppText.label.copyWith(color: appInkSoft, height: 1.5);
    final iconSize = 16.sp;
    return Padding(
      padding: EdgeInsets.only(top: top ?? 14.sp, bottom: bottom),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Ikon di tengah baris pertama teks, bukan menempel di tepi atas baris.
          Padding(
            padding: EdgeInsets.only(top: ((style.fontSize! * style.height!) - iconSize) / 2),
            child: Icon(icon, size: iconSize, color: appTextMuted),
          ),
          SizedBox(width: 10.sp),
          Expanded(child: Text(text.tr, style: style)),
        ],
      ),
    );
  }
}

/// Kartu angka dengan bar (canvas MemberStatus): ikon, judul, keterangan, nilai besar atau badge, bar, tiga angka kecil.
class EssProgressCard extends StatelessWidget {
  const EssProgressCard({
    super.key,
    required this.icon,
    required this.title,
    required this.subtitle,
    this.value,
    this.valueSuffix,
    this.badge,
    required this.progress,
    required this.color,
    required this.figures,
    this.onTap,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final String? value;

  /// Teks kecil setelah nilai (contoh: " / 12 days").
  final String? valueSuffix;
  final String? badge;

  /// 0..1
  final double progress;
  final Color color;

  /// (label, nilai, warna nilai)
  final List<(String, String, Color)> figures;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return EssCard(
      onTap: onTap,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          Container(
            width: 36.sp,
            height: 36.sp,
            decoration: BoxDecoration(color: appBlueSoft, borderRadius: BorderRadius.circular(10.sp)),
            child: Icon(icon, size: 18.sp, color: appBlue),
          ),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(title.tr, style: AppText.bodyStrong),
              Text(subtitle.tr, style: AppText.caption),
            ]),
          ),
          if (badge != null) EssBadge(label: badge!),
          if (value != null)
            Text.rich(TextSpan(text: value, style: AppText.title.copyWith(fontSize: 20.sp, fontWeight: FontWeight.w500), children: [
              if (valueSuffix != null) TextSpan(text: valueSuffix, style: AppText.caption.copyWith(fontSize: 13.sp)),
            ])),
          if (onTap != null) ...[SizedBox(width: 4.sp), Icon(Icons.chevron_right_rounded, size: 18.sp, color: appTextMuted)],
        ]),
        SizedBox(height: 12.sp),
        ClipRRect(
          borderRadius: BorderRadius.circular(radiusPill),
          child: LinearProgressIndicator(value: progress.clamp(0, 1), minHeight: 8.sp, color: color, backgroundColor: appLine),
        ),
        SizedBox(height: 12.sp),
        EssFigureRow(figures: figures),
      ]),
    );
  }
}

/// Deret angka kecil sama lebar: label abu, nilai tebal berwarna (canvas: On time / Late / Leave/trip / Absent).
class EssFigureRow extends StatelessWidget {
  const EssFigureRow({super.key, required this.figures});

  /// (label, nilai, warna nilai)
  final List<(String, String, Color)> figures;

  @override
  Widget build(BuildContext context) {
    return Row(crossAxisAlignment: CrossAxisAlignment.start, spacing: 8.sp, children: [
      for (final (label, v, c) in figures)
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(label.tr, style: AppText.caption, maxLines: 1, overflow: TextOverflow.ellipsis),
            SizedBox(height: 2.sp),
            Text(v, style: AppText.bodyStrong.copyWith(fontSize: 15.sp, fontWeight: FontWeight.w600, color: c), maxLines: 1, overflow: TextOverflow.ellipsis),
          ]),
        ),
    ]);
  }
}
