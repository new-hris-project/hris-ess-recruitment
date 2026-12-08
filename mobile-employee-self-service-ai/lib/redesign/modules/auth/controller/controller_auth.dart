import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:async';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/app_routes.dart';
import 'package:mobile_employee_self_service/redesign/helper/session.dart';
import 'package:mobile_employee_self_service/redesign/helper/toast.dart';
import 'package:mobile_employee_self_service/redesign/modules/auth/services/service_auth.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/controller/controller_notification.dart';
import 'package:mobile_employee_self_service/redesign/utils/custom_confirmation_dialog.dart';
import 'package:mobile_employee_self_service/redesign/utils/custom_loading_dialog.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/services/service_push.dart';

/// Login (canvas Login + LoginError).
class ControllerLogin extends GetxController {
  final username = TextEditingController();
  final password = TextEditingController();

  final isLoading = false.obs;
  final usernameError = RxnString();
  final passwordError = RxnString();

  /// Pesan dari server, tampil sebagai banner merah di atas form.
  final bannerError = RxnString();

  @override
  void onClose() {
    username.dispose();
    password.dispose();
    super.onClose();
  }

  void clearErrors() {
    usernameError.value = null;
    passwordError.value = null;
    bannerError.value = null;
  }

  bool _validate() {
    clearErrors();
    if (username.text.trim().isEmpty) usernameError.value = 'Username is required'.tr;
    if (password.text.isEmpty) passwordError.value = 'Password is required'.tr;
    return usernameError.value == null && passwordError.value == null;
  }

  Future<void> login() async {
    if (isLoading.value || !_validate()) return;
    isLoading.value = true;
    final result = await ServiceAuth().login(username.text.trim(), password.text);
    if (!result.success) {
      isLoading.value = false;
      bannerError.value = result.message;
      return;
    }
    final user = result.user!;
    final nik = user.nik ?? '';
    final store = InformanceStore.to;
    if (store.waitingFromOther(nik)) {
      // Entri Informance user sebelumnya belum terupload (sesinya berakhir). Jangan dihapus diam-diam.
      final n = store.pendingCount;
      final ok = await ConfirmDialog.show(
        title: 'Entries from @ownerName are waiting'.trWith({'ownerName': store.ownerName}),
        message: n == 1
            ? '1 entry from @ownerName is only on this phone. Ask them to sign in and upload first. If you sign in now, it is removed.'.trWith({'ownerName': store.ownerName})
            : '@n entries from @ownerName are only on this phone. Ask them to sign in and upload first. If you sign in now, they are removed.'.trWith({'n': '$n', 'ownerName': store.ownerName}),
        confirmText: 'Remove and sign in'.tr,
        cancelText: 'Cancel'.tr,
        type: ConfirmType.danger,
        icon: Icons.cloud_off_outlined,
      );
      if (!ok) {
        isLoading.value = false;
        return;
      }
    }
    await Session.saveLogin(user, result.token!);
    await Session.rememberPasswordCheck(nik, password.text);
    await Session.setMustChangePassword(result.mustChangePassword);
    await store.bindUser(nik, user.nama ?? 'You'.tr);
    await ControllerNotification.to.bindUser(nik);
    unawaited(ServicePush.registerDevice());
    isLoading.value = false;
    // User baru / setelah reset password: ganti password dulu, tidak bisa ke Home sebelum selesai.
    Get.offAllNamed(result.mustChangePassword ? AppRoutes.changePasswordRequired : AppRoutes.main);
  }
}

/// Lupa password (canvas ForgotPassword → ResetConfirm → ResetSent).
class ControllerForgotPassword extends GetxController {
  final username = TextEditingController();
  final usernameError = RxnString();

  /// Hitung mundur "Send again in 0:45" di layar ResetSent.
  final resendIn = 0.obs;
  Timer? _timer;

  @override
  void onClose() {
    _timer?.cancel();
    username.dispose();
    super.onClose();
  }

  Future<void> submit() async {
    usernameError.value = username.text.trim().isEmpty ? 'Username is required'.tr : null;
    if (usernameError.value != null) return;
    final ok = await ConfirmDialog.show(
      title: 'Send a reset request?'.tr,
      message: 'We email a temporary password to the address saved for this NIK. Change it after you log in.'.tr,
      confirmText: 'Send'.tr,
      icon: Icons.mail_outline_rounded,
    );
    if (!ok) return;
    if (await _send()) Get.toNamed(AppRoutes.resetSent);
  }

  Future<void> resend() async {
    if (resendIn.value > 0) return;
    if (await _send()) CustomToast.success('Temporary password sent again'.tr);
  }

  Future<bool> _send() async {
    LoadingDialog.show(message: 'Sending reset request...'.tr);
    final (success, message) = await ServiceAuth().resetPassword(username.text.trim());
    LoadingDialog.hide();
    if (!success) {
      CustomToast.error(message.isEmpty ? 'Reset request failed'.tr : message);
      return false;
    }
    _startTimer();
    return true;
  }

  void _startTimer() {
    _timer?.cancel();
    resendIn.value = 45;
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      resendIn.value--;
      if (resendIn.value <= 0) t.cancel();
    });
  }
}

/// Ganti password (canvas ChangePassword → PasswordConfirm → PasswordUpdated).
class ControllerChangePassword extends GetxController {
  static const int minLength = 6;

  final current = TextEditingController();
  final newPassword = TextEditingController();
  final confirm = TextEditingController();

  final currentError = RxnString();
  final newError = RxnString();
  final confirmError = RxnString();

  /// Dipakai checklist aturan password yang berubah saat mengetik.
  final newText = ''.obs;
  final confirmText = ''.obs;

  bool get longEnough => newText.value.length >= minLength;
  bool get matches => newText.value.isNotEmpty && newText.value == confirmText.value;

  @override
  void onInit() {
    newPassword.addListener(() => newText.value = newPassword.text);
    confirm.addListener(() => confirmText.value = confirm.text);
    super.onInit();
  }

  @override
  void onClose() {
    current.dispose();
    newPassword.dispose();
    confirm.dispose();
    super.onClose();
  }

  bool _validate() {
    currentError.value = current.text.isEmpty ? 'Current password is required'.tr : null;
    newError.value = newPassword.text.isEmpty
        ? 'New password is required'.tr
        : (!longEnough ? 'Password must be at least @minLength characters'.trWith({'minLength': '$minLength'}) : null);
    confirmError.value = confirm.text.isEmpty
        ? 'Type the new password again'.tr
        : (!matches ? 'Password and confirmation do not match'.tr : null);
    return currentError.value == null && newError.value == null && confirmError.value == null;
  }

  Future<void> submit() async {
    if (!_validate()) return;
    final ok = await ConfirmDialog.show(
      title: 'Update your password?'.tr,
      message: 'You will be logged out and sign in again with the new password.'.tr,
      confirmText: 'Update'.tr,
      icon: Icons.lock_outline_rounded,
      type: ConfirmType.info,
    );
    if (!ok) return;
    LoadingDialog.show(message: 'Updating password...'.tr);
    final (success, message) = await ServiceAuth().changePassword(current.text, newPassword.text);
    LoadingDialog.hide();
    if (!success) {
      CustomToast.error(message.isEmpty ? 'Password update failed'.tr : message);
      return;
    }
    // Sama seperti aplikasi lama: setelah ganti password, user harus login ulang.
    // Pindah halaman dulu, baru logout: logout menghapus controller ini, dan kolom password di layar ini
    // tidak boleh tampil lagi sesudahnya (layar merah "TextEditingController used after being disposed").
    Get.offAllNamed(AppRoutes.passwordUpdated);
    await Session.logout(goToLogin: false);
  }
}
