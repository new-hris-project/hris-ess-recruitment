import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/helper/responsive.dart';
import 'package:mobile_employee_self_service/redesign/config/app_routes.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/auth/controller/controller_auth.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Lupa password (canvas ForgotPassword).
class ScreenForgotPassword extends StatelessWidget {
  ScreenForgotPassword({super.key});

  final controller = findOrPutController(() => ControllerForgotPassword());

  @override
  Widget build(BuildContext context) {
    return _WhitePage(
      showBack: true,
      bottom: [
        EssButton(label: 'Send reset request'.tr, onPressed: controller.submit),
        TextButton(onPressed: () => Get.back(), child: Text('Back to login'.tr, style: AppText.body.copyWith(color: appInkSoft))),
      ],
      children: [
        const _IconTile(icon: Icons.lock_reset_rounded, color: appBlue, background: appBlueSoft),
        SizedBox(height: 20.sp),
        Text('Reset password'.tr, style: AppText.title.copyWith(fontSize: 30.sp, fontWeight: FontWeight.w500)),
        SizedBox(height: 8.sp),
        Text("Enter your NIK. We'll send a temporary password to the email registered with HR.".tr, style: AppText.body),
        SizedBox(height: 20.sp),
        Obx(() => EssBoxField(
              label: 'Username'.tr,
              controller: controller.username,
              icon: Icons.person_outline_rounded,
              hint: 'Enter your username'.tr,
              error: controller.usernameError.value,
              onSubmitted: (_) => controller.submit(),
            )),
      ],
    );
  }
}

/// Link reset terkirim (canvas ResetSent).
class ScreenResetSent extends StatelessWidget {
  ScreenResetSent({super.key});

  final controller = findOrPutController(() => ControllerForgotPassword());

  @override
  Widget build(BuildContext context) {
    return _WhitePage(
      centered: true,
      bottom: [
        EssButton(label: 'Back to login'.tr, onPressed: () => Get.offAllNamed(AppRoutes.login)),
        Obx(() {
          final s = controller.resendIn.value;
          return TextButton(
            onPressed: s > 0 ? null : controller.resend,
            child: Text(
              s > 0 ? "Didn't get it? Send again in 0:@value".trWith({'value': s.toString().padLeft(2, '0')}) : "Didn't get it? Send again".tr,
              style: AppText.body.copyWith(color: s > 0 ? appTextMuted : appBlue),
            ),
          );
        }),
      ],
      children: [
        const _IconTile(icon: Icons.mark_email_read_outlined, color: appBlue, background: appBlueSoft, round: true),
        SizedBox(height: 20.sp),
        Text('Check your email'.tr, style: AppText.title.copyWith(fontSize: 28.sp, fontWeight: FontWeight.w500), textAlign: TextAlign.center),
        SizedBox(height: 8.sp),
        Text('We sent a temporary password to the email registered with HR for this NIK. Log in with it, then change your password.'.tr, style: AppText.body, textAlign: TextAlign.center),
      ],
    );
  }
}

/// Password berhasil diganti (canvas PasswordUpdated). User sudah logout di controller.
class ScreenPasswordUpdated extends StatelessWidget {
  const ScreenPasswordUpdated({super.key});

  @override
  Widget build(BuildContext context) {
    return _WhitePage(
      centered: true,
      bottom: [EssButton(label: 'OK, log in again'.tr, onPressed: () => Get.offAllNamed(AppRoutes.login))],
      children: [
        const _IconTile(icon: Icons.check_rounded, color: appSuccess, background: appSuccessSoft, round: true),
        SizedBox(height: 20.sp),
        Text('Password updated'.tr, style: AppText.title.copyWith(fontSize: 28.sp, fontWeight: FontWeight.w500), textAlign: TextAlign.center),
        SizedBox(height: 8.sp),
        Text("For your security you've been logged out. Log in again with your new password.".tr, style: AppText.body, textAlign: TextAlign.center),
      ],
    );
  }
}

class _WhitePage extends StatelessWidget {
  const _WhitePage({required this.children, required this.bottom, this.showBack = false, this.centered = false});

  final List<Widget> children;
  final List<Widget> bottom;
  final bool showBack;
  final bool centered;

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: showBack,
      child: Scaffold(
        backgroundColor: appWhite,
        body: SafeArea(
          child: EssContentWidth(
            child: Column(
              children: [
                if (showBack)
                  Align(
                    alignment: Alignment.centerLeft,
                    child: Padding(
                      padding: EdgeInsets.fromLTRB(14.sp, 12.sp, 0, 0),
                      child: IconButton(tooltip: 'Back'.tr, onPressed: () => Get.back(), icon: Icon(Icons.chevron_left_rounded, size: 30.sp, color: appInk)),
                    ),
                  ),
                Expanded(
                  child: SingleChildScrollView(
                    padding: EdgeInsets.fromLTRB(centered ? 32.sp : 24.sp, 20.sp, centered ? 32.sp : 24.sp, 20.sp),
                    child: centered
                        ? ConstrainedBox(
                            constraints: BoxConstraints(minHeight: MediaQuery.of(context).size.height * 0.55),
                            child: Column(mainAxisAlignment: MainAxisAlignment.center, children: children),
                          )
                        : Column(crossAxisAlignment: CrossAxisAlignment.start, children: children),
                  ),
                ),
                Padding(
                  padding: EdgeInsets.fromLTRB(24.sp, 0, 24.sp, 16.sp),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: bottom),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _IconTile extends StatelessWidget {
  const _IconTile({required this.icon, required this.color, required this.background, this.round = false});

  final IconData icon;
  final Color color;
  final Color background;
  final bool round;

  @override
  Widget build(BuildContext context) {
    final size = round ? 84.0 : 56.0;
    return Container(
      width: size.sp,
      height: size.sp,
      decoration: BoxDecoration(
        color: background,
        shape: round ? BoxShape.circle : BoxShape.rectangle,
        borderRadius: round ? null : BorderRadius.circular(16.sp),
      ),
      child: Icon(icon, color: color, size: (round ? 36 : 26).sp),
    );
  }
}
