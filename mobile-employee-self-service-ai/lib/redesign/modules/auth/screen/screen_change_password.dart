import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/auth/controller/controller_auth.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Ganti password (canvas ChangePassword): tiga field, checklist aturan, tombol Update password.
/// [required]: wajib setelah login (user baru / setelah reset password), tanpa tombol kembali dan tanpa jalan keluar
/// selain mengganti password.
class ScreenChangePassword extends StatelessWidget {
  ScreenChangePassword({super.key, this.required = false});

  final bool required;
  final controller = findOrPutController(() => ControllerChangePassword());

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: !required,
      child: EssScaffold(
        header: EssHeader(
          leading: required ? EssHeaderLeading.none : EssHeaderLeading.back,
          title: required ? 'Set a new password'.tr : 'Change password'.tr,
          subtitle: 'Secure your account. You will log in again after this.'.tr,
        ),
        bottomBar: EssBottomBar(children: [EssButton(label: 'Update password'.tr, onPressed: controller.submit)]),
        children: [
          if (required) ...[
            SizedBox(height: 8.sp),
            EssInfoNote('This is your first sign-in, or your password was reset. Change your password before using the app.'.tr,
                icon: Icons.lock_reset_rounded),
          ],
          ..._form(),
        ],
      ),
    );
  }

  List<Widget> _form() {
    return [
      SizedBox(height: 8.sp),
      Obx(() => Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              EssBoxField(
                label: 'Current password'.tr,
                controller: controller.current,
                icon: Icons.lock_outline_rounded,
                password: true,
                error: controller.currentError.value,
                textInputAction: TextInputAction.next,
              ),
              SizedBox(height: 16.sp),
              EssBoxField(
                label: 'New password'.tr,
                controller: controller.newPassword,
                icon: Icons.key_outlined,
                password: true,
                error: controller.newError.value,
                textInputAction: TextInputAction.next,
              ),
              SizedBox(height: 16.sp),
              EssBoxField(
                label: 'Confirm new password'.tr,
                controller: controller.confirm,
                icon: Icons.key_outlined,
                password: true,
                hint: 'Type the new password again'.tr,
                error: controller.confirmError.value,
                textInputAction: TextInputAction.done,
                onSubmitted: (_) => controller.submit(),
              ),
              SizedBox(height: 16.sp),
              _Rule(ok: controller.longEnough, text: 'At least @minLength characters'.trWith({'minLength': '${ControllerChangePassword.minLength}'})),
              _Rule(ok: controller.matches, text: 'New password and confirmation match'.tr),
            ],
          )),
    ];
  }
}

class _Rule extends StatelessWidget {
  const _Rule({required this.ok, required this.text});

  final bool ok;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(bottom: 6.sp),
      child: Row(children: [
        Icon(ok ? Icons.check_circle_rounded : Icons.radio_button_unchecked_rounded, size: 16.sp, color: ok ? appSuccess : appTextFaint),
        SizedBox(width: 8.sp),
        Expanded(child: Text(text, style: AppText.label.copyWith(color: ok ? appSuccess : appTextMuted))),
      ]),
    );
  }
}
