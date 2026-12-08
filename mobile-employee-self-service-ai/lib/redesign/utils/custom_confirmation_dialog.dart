import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_backdrop.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_button.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

/// Dialog konfirmasi di tengah layar (canvas: ApproveConfirm, LogoutConfirm, FaceSaveConfirm, ...):
/// ikon bulat, judul, satu-dua kalimat, tombol aman di kiri dan aksi di kanan.
class ConfirmDialog {
  ConfirmDialog._();

  /// Mengembalikan true kalau user menekan tombol aksi.
  static Future<bool> show({
    required String title,
    required String message,
    String confirmText = 'Confirm',
    String cancelText = 'Cancel',
    ConfirmType type = ConfirmType.info,
    IconData? icon,
    String? note,
    Widget? content,
  }) async {
    final result = await Get.dialog<bool>(
      EssBlurredDialog(child: _ConfirmDialogView(
        title: title,
        message: message,
        confirmText: confirmText,
        cancelText: cancelText,
        type: type,
        icon: icon,
        note: note,
        content: content,
      )),
      barrierColor: appScrim,
      useSafeArea: false, // blur sampai ke status bar
    );
    return result ?? false;
  }

  /// Dialog informasi dengan satu tombol (contoh: sesi berakhir).
  static Future<void> info({
    required String title,
    required String message,
    String buttonText = 'OK',
    ConfirmType type = ConfirmType.info,
    IconData? icon,
    Widget? content,
  }) async {
    await Get.dialog<bool>(
      PopScope(
        canPop: false,
        child: EssBlurredDialog(child: _ConfirmDialogView(
          title: title,
          message: message,
          confirmText: buttonText,
          cancelText: null,
          type: type,
          icon: icon,
          content: content,
        )),
      ),
      barrierColor: appScrim,
      barrierDismissible: false,
      useSafeArea: false,
    );
  }
}

class _ConfirmDialogView extends StatelessWidget {
  const _ConfirmDialogView({
    required this.title,
    required this.message,
    required this.confirmText,
    required this.cancelText,
    required this.type,
    this.icon,
    this.note,
    this.content,
  });

  final String title;
  final String message;
  final String confirmText;
  final String? cancelText;
  final ConfirmType type;
  final IconData? icon;
  final String? note;

  /// Isi tambahan di bawah pesan (mis. ringkasan per jenis); dialog tetap bisa di-scroll kalau tinggi.
  final Widget? content;

  @override
  Widget build(BuildContext context) {
    final (fg, bg, defaultIcon) = switch (type) {
      ConfirmType.info => (appBlue, appBlueSoft, Icons.info_outline_rounded),
      ConfirmType.warning => (appWarning, appWarningSoft, Icons.warning_amber_rounded),
      ConfirmType.danger => (appDanger, appDangerSoft, Icons.delete_outline_rounded),
      ConfirmType.success => (appSuccess, appSuccessSoft, Icons.check_rounded),
    };
    final confirm = EssButton(
      label: confirmText,
      variant: type == ConfirmType.danger ? EssButtonVariant.danger : EssButtonVariant.primary,
      size: EssButtonSize.medium,
      onPressed: () => Get.back(result: true),
    );

    return Dialog(
      insetPadding: EdgeInsets.symmetric(horizontal: 24.sp),
      // Latar putih dan bayangan ada di Container yang sama, supaya bayangan jatuh di belakang kotak.
      // (Kalau Dialog yang putih, bayangan Container tergambar DI ATAS putih dan dialog jadi abu-abu.)
      backgroundColor: Colors.transparent,
      surfaceTintColor: Colors.transparent,
      shadowColor: Colors.transparent,
      elevation: 0,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(radiusSheet)),
      // Layar lebar: dialog tidak melebar melewati ukuran HP.
      child: ConstrainedBox(
        constraints: BoxConstraints(maxWidth: 400.sp),
        child: Container(
          padding: EdgeInsets.fromLTRB(20.sp, 24.sp, 20.sp, 18.sp),
          decoration: BoxDecoration(
            color: appWhite,
            borderRadius: BorderRadius.circular(radiusSheet),
            boxShadow: const [BoxShadow(color: appShadowDialog, blurRadius: 60, offset: Offset(0, 24))],
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 48.sp,
                height: 48.sp,
                decoration: BoxDecoration(color: bg, shape: BoxShape.circle),
                child: Icon(icon ?? defaultIcon, color: fg, size: 22.sp),
              ),
              SizedBox(height: 12.sp),
              Text(title.tr, style: AppText.dialogTitle),
              SizedBox(height: 12.sp),
              Text(message.tr, style: AppText.body),
              if (content != null) ...[
                SizedBox(height: 12.sp),
                Flexible(child: SingleChildScrollView(child: content!)),
              ],
              if (note != null) ...[
                SizedBox(height: 12.sp),
                Text(note!, style: AppText.caption),
              ],
              SizedBox(height: 24.sp),
              if (cancelText == null)
                SizedBox(width: double.infinity, child: confirm)
              else
                Row(children: [
                  Expanded(
                    child: EssButton(
                      label: cancelText!,
                      variant: EssButtonVariant.secondary,
                      size: EssButtonSize.medium,
                      onPressed: () => Get.back(result: false),
                    ),
                  ),
                  SizedBox(width: 8.sp),
                  Expanded(child: confirm),
                ]),
            ],
          ),
        ),
      ),
    );
  }
}
