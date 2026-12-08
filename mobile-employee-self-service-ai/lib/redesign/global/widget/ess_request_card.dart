import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_card.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_rows.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

/// Kartu riwayat permintaan (canvas LeaveHistory, AttendanceHistory, TripHistory, ...):
/// ikon jenis, judul, subjudul, tombol ⋮ (aksi), pasangan label–nilai, lalu status di bawah.
class EssRequestCard extends StatelessWidget {
  const EssRequestCard({
    super.key,
    required this.icon,
    required this.iconColor,
    required this.iconBackground,
    required this.title,
    this.subtitle,
    this.rows = const [],
    this.extra = const [],
    required this.status,
    this.statusText,
    this.statusWidget,
    this.footnote,
    this.footnoteBelow = false,
    this.onMore,
    this.onTap,
  });

  final IconData icon;
  final Color iconColor;
  final Color iconBackground;
  final String title;
  final String? subtitle;

  /// Pasangan label–nilai ("Duration", "3 days"). Nilai kosong dilewati.
  final List<(String, String?)> rows;

  /// Isi tambahan di bawah rows (contoh: tombol lampiran).
  final List<Widget> extra;
  final AppStatus status;

  /// Teks status kalau AppStatus tidak mengenalinya.
  final String? statusText;

  /// Pengganti badge [status], untuk status yang teksnya dari server.
  final Widget? statusWidget;

  /// Keterangan kecil di kanan status ("Waiting leader", alasan ditolak).
  final String? footnote;

  /// true = keterangan di bawah status (lebar penuh, tidak terpotong), bukan di sampingnya.
  final bool footnoteBelow;

  /// Tombol ⋮; null = tidak ada aksi untuk status ini.
  final VoidCallback? onMore;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final visibleRows = rows.where((r) => r.$2 != null && r.$2!.trim().isNotEmpty).toList();
    return EssCard(
      onTap: onTap,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 36.sp,
                height: 36.sp,
                decoration: BoxDecoration(color: iconBackground, borderRadius: BorderRadius.circular(10.sp)),
                child: Icon(icon, size: 18.sp, color: iconColor),
              ),
              SizedBox(width: 12.sp),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(title.tr, style: AppText.bodyStrong),
                  if (subtitle != null && subtitle!.isNotEmpty) ...[SizedBox(height: 2.sp), Text(subtitle!, style: AppText.caption)],
                ]),
              ),
              if (onMore != null)
                SizedBox(
                  width: 36.sp,
                  height: 36.sp,
                  child: IconButton(
                    padding: EdgeInsets.zero,
                    tooltip: 'Actions'.tr,
                    onPressed: onMore,
                    icon: Icon(Icons.more_vert_rounded, size: 18.sp, color: appTextMuted),
                  ),
                ),
            ],
          ),
          if (visibleRows.isNotEmpty) ...[
            SizedBox(height: 10.sp),
            for (final r in visibleRows) EssKeyValue(label: r.$1, value: r.$2!),
          ],
          ...extra,
          SizedBox(height: 10.sp),
          const Divider(color: appSurfaceMuted, height: 1),
          SizedBox(height: 10.sp),
          if (footnoteBelow)
            Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Align(alignment: Alignment.centerLeft, child: _badge(flexible: false)),
              if (footnote != null && footnote!.isNotEmpty) ...[
                SizedBox(height: 6.sp),
                Text(footnote!, style: AppText.caption, textAlign: TextAlign.start),
              ],
            ])
          else
            Row(children: [
              _badge(flexible: true),
              SizedBox(width: 10.sp),
              if (footnote != null && footnote!.isNotEmpty)
                Expanded(child: Text(footnote!, style: AppText.caption, textAlign: TextAlign.start, maxLines: 2, overflow: TextOverflow.ellipsis)),
            ]),
        ],
      ),
    );
  }

  /// [flexible] hanya untuk di dalam Row (Flexible butuh induk Flex).
  Widget _badge({required bool flexible}) {
    if (statusWidget != null) return flexible ? Flexible(child: statusWidget!) : statusWidget!;
    if (status == AppStatus.unknown) return EssBadge(label: statusText ?? '-', color: appTextMuted, background: appSurfaceMuted);
    return StatusBadge(status);
  }
}

/// Tombol tambah melayang di kanan bawah (canvas: "Apply", "New leave").
class EssFab extends StatelessWidget {
  const EssFab({super.key, required this.label, required this.onPressed, this.icon = Icons.add_rounded});

  final String label;
  final VoidCallback onPressed;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: appInk,
      shape: const StadiumBorder(),
      elevation: 8,
      shadowColor: appShadowNav,
      child: InkWell(
        customBorder: const StadiumBorder(),
        onTap: onPressed,
        child: Container(
          height: 56.sp,
          padding: EdgeInsets.only(left: 16.sp, right: 20.sp),
          child: Row(mainAxisSize: MainAxisSize.min, children: [
            Icon(icon, size: 20.sp, color: appWhite),
            SizedBox(width: 8.sp),
            Text(label.tr, style: AppText.button.copyWith(color: appWhite)),
          ]),
        ),
      ),
    );
  }
}
