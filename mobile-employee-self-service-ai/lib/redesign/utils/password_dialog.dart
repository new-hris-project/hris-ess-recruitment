import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_backdrop.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_button.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_box_field.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

/// Dialog password di tengah layar (canvas PayslipPassword): ikon gembok, judul, satu kalimat, kolom password.
/// [onSubmit] memeriksa password dan mengembalikan pesan salah (dialog tetap terbuka) atau null (dialog tutup).
/// Mengembalikan true kalau berhasil, false kalau user batal.
class PasswordDialog {
  PasswordDialog._();

  static Future<bool> show({
    required String title,
    required String message,
    required Future<String?> Function(String password) onSubmit,
    String confirmText = 'Continue',
    String cancelText = 'Cancel',
  }) async {
    final ok = await Get.dialog<bool>(
      EssBlurredDialog(child: _PasswordDialogView(title: title, message: message, confirmText: confirmText, cancelText: cancelText, onSubmit: onSubmit)),
      barrierColor: appScrim,
      useSafeArea: false,
    );
    return ok ?? false;
  }
}

class _PasswordDialogView extends StatefulWidget {
  const _PasswordDialogView({required this.title, required this.message, required this.confirmText, required this.cancelText, required this.onSubmit});

  final String title;
  final String message;
  final String confirmText;
  final String cancelText;
  final Future<String?> Function(String password) onSubmit;

  @override
  State<_PasswordDialogView> createState() => _PasswordDialogViewState();
}

class _PasswordDialogViewState extends State<_PasswordDialogView> {
  final _controller = TextEditingController();
  String? _error;
  bool _busy = false;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_busy) return;
    if (_controller.text.isEmpty) {
      setState(() => _error = 'Password is required'.tr);
      return;
    }
    setState(() => _busy = true);
    final error = await widget.onSubmit(_controller.text);
    if (!mounted) return;
    if (error == null) {
      Get.back(result: true);
    } else {
      setState(() {
        _busy = false;
        _error = error;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Dialog(
      insetPadding: EdgeInsets.symmetric(horizontal: 24.sp),
      backgroundColor: Colors.transparent,
      surfaceTintColor: Colors.transparent,
      shadowColor: Colors.transparent,
      elevation: 0,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(radiusSheet)),
      child: ConstrainedBox(
        constraints: BoxConstraints(maxWidth: 400.sp),
        child: Container(
          padding: EdgeInsets.fromLTRB(20.sp, 24.sp, 20.sp, 18.sp),
          decoration: BoxDecoration(
            color: appWhite,
            borderRadius: BorderRadius.circular(radiusSheet),
            boxShadow: const [BoxShadow(color: appShadowDialog, blurRadius: 60, offset: Offset(0, 24))],
          ),
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
            Container(
              width: 48.sp,
              height: 48.sp,
              decoration: const BoxDecoration(color: appBlueSoft, shape: BoxShape.circle),
              child: Icon(Icons.lock_outline_rounded, color: appBlue, size: 22.sp),
            ),
            SizedBox(height: 12.sp),
            Text(widget.title.tr, style: AppText.dialogTitle),
            SizedBox(height: 12.sp),
            Text(widget.message.tr, style: AppText.body),
            SizedBox(height: 14.sp),
            // Kotak password dengan tombol lihat (sama dengan Login / Change password), seperti canvas.
            EssBoxField(
              label: 'Password'.tr,
              required: true,
              controller: _controller,
              hint: 'Your login password'.tr,
              password: true,
              autofocus: true,
              error: _error,
              textInputAction: TextInputAction.done,
              onSubmitted: (_) => _submit(),
              onChanged: (_) {
                if (_error != null) setState(() => _error = null);
              },
            ),
            SizedBox(height: 8.sp),
            Text('Wrong password? You stay on this screen and can try again.'.tr, style: AppText.caption),
            SizedBox(height: 18.sp),
            Row(children: [
              Expanded(child: EssButton(label: widget.cancelText, variant: EssButtonVariant.secondary, size: EssButtonSize.medium, onPressed: () => Get.back(result: false))),
              SizedBox(width: 8.sp),
              Expanded(child: EssButton(label: _busy ? 'Checking...'.tr : widget.confirmText, size: EssButtonSize.medium, onPressed: _busy ? null : _submit)),
            ]),
          ]),
        ),
      ),
    );
  }
}
