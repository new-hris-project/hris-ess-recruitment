import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

/// Overlay loading saat menyimpan ("Submitting leave..."). Tutup dengan hide() SEBELUM navigasi atau toast.
class LoadingDialog {
  LoadingDialog._();

  static bool _isShowing = false;

  static void show({String message = 'Please wait...'}) {
    if (_isShowing) return;
    _isShowing = true;
    Get.dialog(
      PopScope(
        canPop: false,
        child: Center(
          child: Container(
            margin: EdgeInsets.symmetric(horizontal: 48.sp),
            padding: EdgeInsets.symmetric(horizontal: 20.sp, vertical: 18.sp),
            decoration: BoxDecoration(color: appWhite, borderRadius: BorderRadius.circular(radiusCard)),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                SizedBox(width: 20.sp, height: 20.sp, child: const CircularProgressIndicator(strokeWidth: 2.4, color: appInk)),
                SizedBox(width: 14.sp),
                Flexible(child: Text(message.tr, style: AppText.bodyStrong.copyWith(decoration: TextDecoration.none))),
              ],
            ),
          ),
        ),
      ),
      barrierDismissible: false,
      barrierColor: appScrim,
    );
  }

  static void hide() {
    if (!_isShowing) return;
    _isShowing = false;
    // Bukan Get.back(): saat toast tampil (mis. error server), Get.back() menutup toast itu dan dialog ini tertinggal.
    if (Get.isDialogOpen ?? false) Get.key.currentState?.pop();
  }
}
