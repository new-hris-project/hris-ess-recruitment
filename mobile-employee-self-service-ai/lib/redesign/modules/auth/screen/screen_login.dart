import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/helper/responsive.dart';
import 'package:mobile_employee_self_service/redesign/config/app_routes.dart';
import 'package:mobile_employee_self_service/redesign/config/environment.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/auth/controller/controller_auth.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Login (canvas Login, LoginError): header navy dengan logo dan sapaan, form putih melengkung di bawahnya.
class ScreenLogin extends StatelessWidget {
  ScreenLogin({super.key});

  final controller = findOrPutController(() => ControllerLogin());

  @override
  Widget build(BuildContext context) {
    final top = MediaQuery.of(context).padding.top;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        backgroundColor: appWhite,
        body: SingleChildScrollView(
          child: Stack(
            children: [
              Container(
                height: 330.sp + top,
                width: double.infinity,
                decoration: const BoxDecoration(gradient: appHeaderGradientLogin),
                padding: EdgeInsets.fromLTRB(24.sp, 56.sp + top, 24.sp, 0),
                child: EssContentWidth(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(children: [
                        const EssAppLogo(),
                        SizedBox(width: 12.sp),
                        Expanded(
                            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text('Informance ESS'.tr, style: AppText.bodyStrong.copyWith(fontSize: 16.sp, fontWeight: FontWeight.w600, color: appOnDark)),
                          Text('Employee Self Service'.tr, style: AppText.caption.copyWith(color: appOnDarkFaint)),
                        ])),
                      ]),
                      SizedBox(height: 22.sp),
                      Text('Welcome back'.tr, style: AppText.display.copyWith(fontWeight: FontWeight.w400)),
                      SizedBox(height: 6.sp),
                      Text('Sign in to continue with your employee account.'.tr, style: AppText.body.copyWith(color: appOnDarkMuted)),
                    ],
                  ),
                ),
              ),
              Container(
                margin: EdgeInsets.only(top: 296.sp + top),
                padding: EdgeInsets.fromLTRB(24.sp, 28.sp, 24.sp, 24.sp),
                decoration: BoxDecoration(color: appWhite, borderRadius: BorderRadius.vertical(top: Radius.circular(28.sp))),
                child: EssContentWidth(
                  child: AutofillGroup(
                    child: Obx(() => Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            if (controller.bannerError.value != null) ...[
                              EssErrorBanner(controller.bannerError.value!),
                              SizedBox(height: 16.sp),
                            ],
                            EssBoxField(
                              label: 'Username'.tr,
                              controller: controller.username,
                              icon: Icons.person_outline_rounded,
                              hint: 'e.g. 20190412'.tr,
                              error: controller.usernameError.value,
                              textInputAction: TextInputAction.next,
                              autofillHints: const [AutofillHints.username],
                              onChanged: (_) => controller.clearErrors(),
                            ),
                            SizedBox(height: 16.sp),
                            EssBoxField(
                              label: 'Password'.tr,
                              controller: controller.password,
                              icon: Icons.lock_outline_rounded,
                              password: true,
                              error: controller.passwordError.value,
                              textInputAction: TextInputAction.done,
                              autofillHints: const [AutofillHints.password],
                              onSubmitted: (_) => controller.login(),
                              onChanged: (_) => controller.clearErrors(),
                            ),
                            Align(
                              alignment: Alignment.centerRight,
                              child: TextButton(
                                onPressed: () => Get.toNamed(AppRoutes.forgotPassword),
                                child: Text('Forgot password?'.tr, style: AppText.label.copyWith(color: appBlue, fontWeight: FontWeight.w500)),
                              ),
                            ),
                            EssButton(label: 'Log in'.tr, isLoading: controller.isLoading.value, onPressed: controller.login),
                            SizedBox(height: 16.sp),
                            Row(
                              mainAxisAlignment: MainAxisAlignment.center,
                              children: [
                                Icon(Icons.verified_user_outlined, size: 14.sp, color: appTextMuted),
                                SizedBox(width: 6.sp),
                                Flexible(child: Text('Your session stays signed in on this phone'.tr, style: AppText.caption)),
                              ],
                            ),
                            SizedBox(height: 32.sp),
                            Text('Trouble signing in? Contact HR · v@appVersion'.trWith({'appVersion': Environment.appVersion}), style: AppText.caption, textAlign: TextAlign.center),
                          ],
                        )),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
