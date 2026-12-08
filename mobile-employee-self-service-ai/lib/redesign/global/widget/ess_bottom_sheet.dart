import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_backdrop.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_button.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/responsive.dart';

/// Bottom sheet canvas: grab handle, judul, subjudul, isi, tombol Close.
/// Dipakai untuk "… Actions", picker (tipe cuti, kota, hotel) dan form pendek (alasan, expense).
class EssBottomSheet {
  EssBottomSheet._();

  static Future<T?> show<T>({
    required String title,
    String? subtitle,
    required Widget child,
    bool showClose = true,
    String closeLabel = 'Close',
    bool scrollable = false,
  }) {
    // Route sendiri (bukan Get.bottomSheet) supaya layar belakang bisa di-blur seperti canvas.
    // Get.back() tetap menutupnya karena sheet ada di navigator GetX.
    return Get.key.currentState!.push<T>(EssSheetRoute<T>(
      barrierColor: appScrim,
      builder: (_) => _SheetFrame(
        title: title,
        subtitle: subtitle,
        showClose: showClose,
        closeLabel: closeLabel,
        scrollable: scrollable,
        child: child,
      ),
    ));
  }
}

class _SheetFrame extends StatelessWidget {
  const _SheetFrame({
    required this.title,
    this.subtitle,
    required this.child,
    required this.showClose,
    required this.closeLabel,
    required this.scrollable,
  });

  final String title;
  final String? subtitle;
  final Widget child;
  final bool showClose;
  final String closeLabel;
  final bool scrollable;

  @override
  Widget build(BuildContext context) {
    final media = MediaQuery.of(context);
    final content = Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Center(
          child: Container(
            width: 40.sp,
            height: 4.sp,
            margin: EdgeInsets.only(bottom: 12.sp),
            decoration: BoxDecoration(color: appLineStrong, borderRadius: BorderRadius.circular(radiusPill)),
          ),
        ),
        Text(title.tr, style: AppText.title),
        if (subtitle != null) ...[
          SizedBox(height: 4.sp),
          Text(subtitle!.tr, style: AppText.caption),
        ],
        SizedBox(height: 8.sp),
        child,
        if (showClose) ...[
          SizedBox(height: 12.sp),
          EssButton(label: closeLabel, variant: EssButtonVariant.secondary, size: EssButtonSize.medium, onPressed: () => Get.back()),
        ],
      ],
    );

    // Layar lebar: sheet selebar isi screen, di tengah bawah.
    return EssContentWidth(
      alignment: Alignment.bottomCenter,
      child: Padding(
        padding: EdgeInsets.only(bottom: media.viewInsets.bottom),
        child: Container(
          constraints: BoxConstraints(maxHeight: media.size.height * 0.9),
          padding: EdgeInsets.fromLTRB(16.sp, 10.sp, 16.sp, 24.sp + media.padding.bottom),
          decoration: const BoxDecoration(
            color: appWhite,
            borderRadius: BorderRadius.vertical(top: Radius.circular(radiusSheet)),
            boxShadow: [BoxShadow(color: appShadowSheet, blurRadius: 40, offset: Offset(0, -12))],
          ),
          child: scrollable ? SingleChildScrollView(child: content) : content,
        ),
      ),
    );
  }
}
