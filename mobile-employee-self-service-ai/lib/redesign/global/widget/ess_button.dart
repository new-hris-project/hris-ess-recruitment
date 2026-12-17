import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/responsive.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

enum EssButtonVariant {
  /// Navy, aksi utama (Submit, Approve, Save).
  primary,

  /// Putih dengan garis, pilihan aman (Cancel, Back, Not now).
  secondary,

  /// Merah, aksi merusak (Reject, Delete, Log out).
  danger,

  /// Putih dengan garis merah, aksi merusak yang bukan utama (Reject di kartu approval).
  dangerOutline,

  /// Biru, aksi utama di layar IDP/Talent (Log progress).
  accent,
}

enum EssButtonSize {
  /// 54px: tombol utama di bawah layar.
  large,

  /// 50px: tombol di dialog dan sheet.
  medium,

  /// 40px: tombol di dalam card.
  small,
}

/// Tombol pill canvas. Lebarnya mengikuti parent; bungkus dengan Expanded/SizedBox untuk lebar penuh.
class EssButton extends StatelessWidget {
  const EssButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.variant = EssButtonVariant.primary,
    this.size = EssButtonSize.large,
    this.icon,
    this.isLoading = false,
  });

  final String label;
  final VoidCallback? onPressed;
  final EssButtonVariant variant;
  final EssButtonSize size;
  final IconData? icon;
  final bool isLoading;

  @override
  Widget build(BuildContext context) {
    final (bg, fg, border) = switch (variant) {
      EssButtonVariant.primary => (appInk, appWhite, null),
      EssButtonVariant.secondary => (appWhite, appInk, appLine),
      EssButtonVariant.danger => (appDanger, appWhite, null),
      EssButtonVariant.dangerOutline => (appWhite, appDanger, appDangerBorder),
      EssButtonVariant.accent => (appBlue, appWhite, null),
    };
    final height = switch (size) {
      EssButtonSize.large => 54.0,
      EssButtonSize.medium => 50.0,
      EssButtonSize.small => 40.0,
    };
    final fontSize = size == EssButtonSize.small ? 13.0 : 15.0;
    final disabled = onPressed == null || isLoading;

    return Opacity(
      opacity: onPressed == null ? 0.5 : 1,
      child: Material(
        color: bg,
        shape: StadiumBorder(side: border == null ? BorderSide.none : BorderSide(color: border)),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: disabled ? null : onPressed,
          child: Container(
            height: height.sp,
            padding: EdgeInsets.symmetric(horizontal: 18.sp),
            alignment: Alignment.center,
            child: isLoading
                ? SizedBox(width: 20.sp, height: 20.sp, child: CircularProgressIndicator(strokeWidth: 2.2, color: fg))
                : Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      if (icon != null) ...[Icon(icon, size: 18.sp, color: fg), SizedBox(width: 8.sp)],
                      Flexible(
                        // Huruf besar atau teks panjang: tulisan diperkecil agar muat, tidak dipotong "…".
                        child: FittedBox(
                          fit: BoxFit.scaleDown,
                          child: Text(
                            label.tr,
                            maxLines: 1,
                            // Canvas: tombol putih (Cancel, Stay, Close) tulisannya normal, bukan medium.
                            style: AppText.button.copyWith(
                              color: fg,
                              fontSize: fontSize.sp,
                              fontWeight: variant == EssButtonVariant.secondary ? FontWeight.w400 : null,
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
          ),
        ),
      ),
    );
  }
}

/// Bar tombol di bawah layar form (canvas: "Submit request", "Save memo", dua tombol Reject/Confirm).
class EssBottomBar extends StatelessWidget {
  const EssBottomBar({super.key, required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.fromLTRB(16.sp, 12.sp, 16.sp, 12.sp + MediaQuery.of(context).padding.bottom),
      decoration: const BoxDecoration(color: appWhite, border: Border(top: BorderSide(color: appSurfaceMuted))),
      child: EssContentWidth(
        child: Row(
          children: [
            for (var i = 0; i < children.length; i++) ...[
              if (i > 0) SizedBox(width: 8.sp),
              Expanded(child: children[i]),
            ],
          ],
        ),
      ),
    );
  }
}
