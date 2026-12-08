import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

/// Badge kuning "In development" (canvas Payslip). Untuk layar yang masih memakai data contoh
/// sambil menunggu API. Taruh di `bottom` atau `actions` header.
class EssDevBadge extends StatelessWidget {
  const EssDevBadge({super.key, this.label = 'In development'});

  final String label;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.fromLTRB(8.sp, 3.sp, 10.sp, 3.sp),
      decoration: BoxDecoration(color: appWarningBorder, borderRadius: BorderRadius.circular(radiusPill)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Icon(Icons.build_rounded, size: 12.sp, color: appWarningDeep),
        SizedBox(width: 4.sp),
        Text(label.tr, style: AppText.badge.copyWith(color: appWarningDeep)),
      ]),
    );
  }
}

/// Titik kuning dengan kunci pas di sudut ikon (canvas: setiap jalan masuk ke fitur yang masih memakai data contoh).
/// Bungkus ikonnya: `EssDevDot(child: icon)`. [left] untuk sudut kiri atas (tab My Task, sudut kanan dipakai angka).
class EssDevDot extends StatelessWidget {
  const EssDevDot({super.key, this.child, this.show = true, this.left = false, this.inset = -6});

  /// Tanpa child: titiknya saja (contoh: di pojok tile MSS).
  final Widget? child;
  final bool show;
  final bool left;

  /// Jarak dari sudut; negatif = sedikit keluar dari ikon.
  final double inset;

  @override
  Widget build(BuildContext context) {
    if (!show) return child ?? const SizedBox.shrink();
    final dot = Semantics(
      label: 'In development'.tr,
      child: Container(
        width: 20.sp,
        height: 20.sp,
        decoration: BoxDecoration(color: appWarningBorder, shape: BoxShape.circle, border: Border.all(color: appWhite, width: 2)),
        child: Icon(Icons.build_rounded, size: 10.sp, color: appWarningDeep),
      ),
    );
    if (child == null) return dot;
    return Stack(clipBehavior: Clip.none, children: [
      child!,
      Positioned(top: inset.sp, right: left ? null : inset.sp, left: left ? 2.sp : null, child: dot),
    ]);
  }
}

/// Kotak kuning di atas isi (canvas Payslip): judul + penjelasan kenapa datanya contoh.
class EssDevNote extends StatelessWidget {
  const EssDevNote({super.key, required this.title, required this.message});

  final String title;
  final String message;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: EdgeInsets.only(bottom: 4.sp),
      padding: EdgeInsets.symmetric(horizontal: 14.sp, vertical: 12.sp),
      decoration: BoxDecoration(color: appWarningSoft, borderRadius: BorderRadius.circular(14.sp), border: Border.all(color: appWarningBorder)),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Icon(Icons.build_rounded, size: 18.sp, color: appWarning),
        SizedBox(width: 10.sp),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(title.tr, style: AppText.label.copyWith(fontWeight: FontWeight.w600, color: appWarningDeep)),
            SizedBox(height: 2.sp),
            Text(message.tr, style: AppText.caption.copyWith(fontSize: 12.5.sp, height: 1.5, color: appWarningInk)),
          ]),
        ),
      ]),
    );
  }
}

/// Angka kecil di header ("RESULT B+", "ALL 17").
class EssHeaderStat extends StatelessWidget {
  const EssHeaderStat(this.label, this.value, {super.key, this.valueSize = 14, this.maxLines, this.note, this.noteColor = appOnDarkFaint});

  final String label;
  final String value;

  /// Ukuran angka: 14 (default), 15 (Leave, Medical), 18 (jam di Team member).
  final double valueSize;

  /// Batasi baris nilai (contoh: lokasi 2 baris); null = bebas.
  final int? maxLines;

  /// Keterangan kecil di bawah nilai (contoh: "Late" kuning, "Wed 7 Oct").
  final String? note;
  final Color noteColor;

  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
      Text(label.tr.toUpperCase(), style: AppText.eyebrow.copyWith(fontSize: 10.sp)),
      SizedBox(height: 2.sp),
      Text(value,
          style: AppText.bodyStrong.copyWith(fontSize: valueSize.sp, height: maxLines == null ? null : 1.3, color: appOnDark),
          maxLines: maxLines,
          overflow: maxLines == null ? null : TextOverflow.ellipsis),
      if (note != null) ...[
        SizedBox(height: 2.sp),
        Text(note!, style: AppText.caption.copyWith(fontSize: 11.5.sp, color: noteColor), maxLines: 2, overflow: TextOverflow.ellipsis),
      ],
    ]);
  }
}

/// Baris angka di bawah header (canvas MemberStatus): kolom sama lebar di bawah garis tipis.
class EssHeaderStatRow extends StatelessWidget {
  const EssHeaderStatRow({super.key, required this.stats});

  final List<EssHeaderStat> stats;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.only(top: 12.sp),
      decoration: const BoxDecoration(border: Border(top: BorderSide(color: appOnDarkCardLine))),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, spacing: 8.sp, children: [
        for (final s in stats) Expanded(child: s),
      ]),
    );
  }
}

/// Tombol pill tembus di header ("2026 ▾", "Sep 2026 ▾", "Mark all read").
class EssHeaderPill extends StatelessWidget {
  const EssHeaderPill({super.key, required this.label, required this.onTap, this.dropdown = false});

  final String label;
  final VoidCallback onTap;
  final bool dropdown;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: appOnDarkCard,
      shape: const StadiumBorder(side: BorderSide(color: appOnDarkCardLine)),
      child: InkWell(
        customBorder: const StadiumBorder(),
        onTap: onTap,
        child: Container(
          height: 32.sp,
          padding: EdgeInsets.symmetric(horizontal: 12.sp),
          child: Row(mainAxisSize: MainAxisSize.min, children: [
            Text(label.tr, style: AppText.caption.copyWith(color: appOnDark)),
            if (dropdown) ...[SizedBox(width: 4.sp), Icon(Icons.keyboard_arrow_down_rounded, size: 16.sp, color: appOnDark)],
          ]),
        ),
      ),
    );
  }
}
