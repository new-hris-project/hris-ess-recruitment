import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_dev.dart';

/// Baris pilihan di form (`.row`): label kiri, nilai, chevron. Untuk tanggal, tipe, kota, hotel.
class EssPickerRow extends StatelessWidget {
  const EssPickerRow({super.key, required this.label, this.value, this.caption, this.placeholder = 'Select', this.required = false, this.onTap, this.error});

  final String label;
  final String? value;

  /// Keterangan kecil di bawah nilai (canvas: "Max 12 days a year · 8 left").
  final String? caption;
  final String placeholder;
  final bool required;
  final VoidCallback? onTap;
  final String? error;

  @override
  Widget build(BuildContext context) {
    final empty = value == null || value!.isEmpty;
    return InkWell(
      onTap: onTap,
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 14.sp),
        decoration: BoxDecoration(border: Border(bottom: BorderSide(color: error != null ? appDanger : appLine))),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                // 128: "Attendance date *" dan "Family member *" muat satu baris. Tanda * menempel di kata terakhir
                // (spasi tak terputus), jadi kalau label panjang turun baris, * tidak pernah sendirian di baris bawah.
                SizedBox(
                  width: 128.sp,
                  child: Text.rich(TextSpan(text: label.tr, style: AppText.label.copyWith(fontSize: 14.sp), children: [
                    if (required) TextSpan(text: '\u00A0*', style: AppText.label.copyWith(color: appDanger, fontSize: 14.sp)),
                  ])),
                ),
                SizedBox(width: 12.sp),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(
                      empty ? placeholder.tr : value!,
                      style: AppText.bodyStrong.copyWith(color: empty ? appTextFaint : appInk, fontWeight: empty ? FontWeight.w400 : FontWeight.w500),
                    ),
                    if ((caption ?? '').isNotEmpty) ...[SizedBox(height: 2.sp), Text(caption!, style: AppText.caption)],
                  ]),
                ),
                if (onTap != null) Icon(Icons.chevron_right_rounded, color: appTextFaint, size: 20.sp),
              ],
            ),
            if (error != null) ...[
              SizedBox(height: 6.sp),
              Text(error!, style: AppText.caption.copyWith(color: appDanger)),
            ],
          ],
        ),
      ),
    );
  }
}

/// Baris menu dengan ikon tile (Profile: Download data, Notifications, Font size, ...).
class EssMenuRow extends StatelessWidget {
  const EssMenuRow({super.key, required this.icon, required this.title, this.caption, this.onTap, this.danger = false, this.inDevelopment = false});

  final IconData icon;
  final String title;
  final String? caption;
  final VoidCallback? onTap;
  final bool danger;

  /// Titik kuning "In development" di pojok ikon.
  final bool inDevelopment;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 12.sp),
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
        child: Row(
          children: [
            EssDevDot(
              show: inDevelopment,
              child: Container(
                width: 34.sp,
                height: 34.sp,
                decoration: BoxDecoration(color: danger ? appDangerSoft : appSurfaceMuted, borderRadius: BorderRadius.circular(10.sp)),
                child: Icon(icon, size: 16.sp, color: danger ? appDanger : appInkSoft),
              ),
            ),
            SizedBox(width: 12.sp),
            Expanded(child: Text(title.tr, style: AppText.bodyStrong.copyWith(color: danger ? appDanger : appInk))),
            if (caption != null) ...[
              ConstrainedBox(
                constraints: BoxConstraints(maxWidth: 170.sp),
                child: Text(caption!.tr, style: AppText.label, overflow: TextOverflow.ellipsis),
              ),
              SizedBox(width: 6.sp),
            ],
            Icon(Icons.chevron_right_rounded, color: appTextFaint, size: 18.sp),
          ],
        ),
      ),
    );
  }
}

/// Baris aksi di bottom sheet "… Actions" (View detail, Edit request, Cancel request).
class EssActionRow extends StatelessWidget {
  const EssActionRow({
    super.key,
    required this.icon,
    required this.label,
    this.caption,
    this.onTap,
    this.danger = false,
    this.showChevron = true,
    this.showDivider = true,
  });

  final IconData icon;
  final String label;
  final String? caption;
  final VoidCallback? onTap;
  final bool danger;

  /// Panah kanan dan garis bawah. Matikan untuk sheet pilihan singkat (Take photo / Gallery).
  final bool showChevron;
  final bool showDivider;

  @override
  Widget build(BuildContext context) {
    final color = danger ? appDanger : appInk;
    return InkWell(
      onTap: onTap,
      borderRadius: showDivider ? null : BorderRadius.circular(12.sp),
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 14.sp),
        decoration: showDivider ? const BoxDecoration(border: Border(bottom: BorderSide(color: appLine))) : null,
        child: Row(
          children: [
            Icon(icon, size: 18.sp, color: color),
            SizedBox(width: 12.sp),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(label.tr, style: AppText.bodyStrong.copyWith(color: color)),
                  if (caption != null) Text(caption!, style: AppText.caption),
                ],
              ),
            ),
            if (!danger && showChevron) Icon(Icons.chevron_right_rounded, color: appTextFaint, size: 18.sp),
          ],
        ),
      ),
    );
  }
}

/// Pasangan label–nilai di card (`.kv`: "Type  Annual leave").
class EssKeyValue extends StatelessWidget {
  const EssKeyValue({super.key, required this.label, required this.value, this.labelWidth = 84});

  final String label;
  final String value;
  final double labelWidth;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.symmetric(vertical: 3.sp),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(width: labelWidth.sp, child: Text(label.tr, style: AppText.label)),
          SizedBox(width: 8.sp),
          Expanded(child: Text(value.tr, style: AppText.label.copyWith(color: appInk))),
        ],
      ),
    );
  }
}

/// Judul bagian kecil ("October 2026", "SETTINGS").
class EssSectionLabel extends StatelessWidget {
  const EssSectionLabel(this.text, {super.key, this.caps = false, this.trailing});

  final String text;
  final bool caps;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(top: 14.sp, bottom: 8.sp),
      child: Row(
        children: [
          Expanded(
            child: Text(
              caps ? text.toUpperCase() : text,
              style: AppText.caption.copyWith(letterSpacing: caps ? 0.7 : 0, fontWeight: caps ? FontWeight.w600 : FontWeight.w400),
            ),
          ),
          if (trailing != null) trailing!,
        ],
      ),
    );
  }
}

/// Judul bagian di form (canvas `.sec`: "Dates *", "Medical details", "Attachments · optional").
class EssFormSection extends StatelessWidget {
  const EssFormSection(this.title, {super.key, this.required = false, this.note, this.caption, this.trailing});

  final String title;
  final bool required;

  /// Teks abu kecil di belakang judul ("optional").
  final String? note;

  /// Penjelasan di bawah judul.
  final String? caption;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(top: 18.sp, bottom: 2.sp),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(
            child: Text.rich(TextSpan(text: title.tr, style: AppText.section.copyWith(fontSize: 15.sp), children: [
              if (required) TextSpan(text: '\u00A0*', style: AppText.section.copyWith(fontSize: 15.sp, color: appDanger)),
              if (note != null) TextSpan(text: ' · $note', style: AppText.caption),
            ])),
          ),
          if (trailing != null) trailing!,
        ]),
        if (caption != null) ...[SizedBox(height: 2.sp), Text(caption!, style: AppText.caption)],
      ]),
    );
  }
}
