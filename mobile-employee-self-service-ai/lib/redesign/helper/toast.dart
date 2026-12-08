import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

enum ToastType { success, error, warning, info }

/// Snackbar canvas (board "Feedback states"): satu kartu gelap di bawah, warna ikon yang membawa arti, 3 detik.
class CustomToast {
  CustomToast._();

  /// [action] + [onAction]: tombol teks di kanan (canvas NotificationsDeleted: "Undo"), toast ditutup saat ditekan.
  static void show(ToastType type, String message, {String? action, VoidCallback? onAction, Duration duration = const Duration(seconds: 3)}) {
    final (color, icon) = switch (type) {
      ToastType.success => (appToastSuccess, Icons.check_rounded),
      ToastType.error => (appToastError, Icons.error_outline_rounded),
      ToastType.warning => (appToastWarning, Icons.warning_amber_rounded),
      ToastType.info => (appToastInfo, Icons.info_outline_rounded),
    };

    Get.closeAllSnackbars();
    Get.rawSnackbar(
      snackPosition: SnackPosition.BOTTOM,
      backgroundColor: Colors.transparent,
      margin: EdgeInsets.fromLTRB(16.sp, 0, 16.sp, 24.sp),
      padding: EdgeInsets.zero,
      duration: duration,
      messageText: Container(
        padding: EdgeInsets.all(12.sp),
        decoration: BoxDecoration(color: appToastSurface, borderRadius: BorderRadius.circular(8)),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(icon, color: color, size: 18.sp),
            SizedBox(width: 10.sp),
            Expanded(
              child: Text(message.tr, style: AppText.body.copyWith(fontSize: 13.sp, color: appWhite, height: 1.45)),
            ),
            if (action != null)
              InkWell(
                onTap: () {
                  Get.closeAllSnackbars();
                  onAction?.call();
                },
                child: Padding(
                  padding: EdgeInsets.symmetric(horizontal: 4.sp, vertical: 2.sp),
                  child: Text(action.tr, style: AppText.body.copyWith(fontSize: 13.sp, fontWeight: FontWeight.w600, color: appToastInfo, height: 1.45)),
                ),
              ),
          ],
        ),
      ),
    );
  }

  static void success(String message) => show(ToastType.success, message);
  static void error(String message) => show(ToastType.error, message);
  static void warning(String message) => show(ToastType.warning, message);
  static void info(String message) => show(ToastType.info, message);
}
