import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

/// Input berkotak untuk layar akun (canvas: Login, ForgotPassword, ChangePassword):
/// label di atas, kotak 52px sudut 14, ikon di kiri, tombol lihat password.
class EssBoxField extends StatefulWidget {
  const EssBoxField({
    super.key,
    required this.label,
    required this.controller,
    this.icon,
    this.hint,
    this.password = false,
    this.error,
    this.keyboardType,
    this.textInputAction,
    this.onSubmitted,
    this.onChanged,
    this.autofillHints,
    this.required = false,
    this.autofocus = false,
  });

  final String label;
  final TextEditingController controller;
  final IconData? icon;
  final String? hint;
  final bool password;
  final String? error;
  final TextInputType? keyboardType;
  final TextInputAction? textInputAction;
  final ValueChanged<String>? onSubmitted;
  final ValueChanged<String>? onChanged;
  final Iterable<String>? autofillHints;

  /// Tanda * merah di label (canvas PayslipPassword).
  final bool required;
  final bool autofocus;

  @override
  State<EssBoxField> createState() => _EssBoxFieldState();
}

class _EssBoxFieldState extends State<EssBoxField> {
  final _focus = FocusNode();
  bool _hidden = true;

  @override
  void initState() {
    super.initState();
    _focus.addListener(() => setState(() {}));
  }

  @override
  void dispose() {
    _focus.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final border = widget.error != null ? appDanger : (_focus.hasFocus ? appInk : appLine);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text.rich(TextSpan(text: widget.label, style: AppText.label.copyWith(color: appInkSoft, fontWeight: FontWeight.w500), children: [
          if (widget.required) TextSpan(text: ' *', style: AppText.label.copyWith(color: appDanger)),
        ])),
        SizedBox(height: 6.sp),
        Container(
          height: 52.sp,
          padding: EdgeInsets.only(left: 14.sp, right: 6.sp),
          decoration: BoxDecoration(
            color: appWhite,
            borderRadius: BorderRadius.circular(14.sp),
            border: Border.all(color: border, width: 1.5),
          ),
          child: Row(
            children: [
              if (widget.icon != null) ...[Icon(widget.icon, size: 18.sp, color: appTextMuted), SizedBox(width: 10.sp)],
              Expanded(
                child: TextField(
                  controller: widget.controller,
                  focusNode: _focus,
                  autofocus: widget.autofocus,
                  obscureText: widget.password && _hidden,
                  keyboardType: widget.keyboardType,
                  textInputAction: widget.textInputAction,
                  onSubmitted: widget.onSubmitted,
                  onChanged: widget.onChanged,
                  autofillHints: widget.autofillHints,
                  style: AppText.input,
                  decoration: InputDecoration(
                    hintText: widget.hint,
                    hintStyle: AppText.input.copyWith(color: appTextFaint),
                    border: InputBorder.none,
                    isDense: true,
                    contentPadding: EdgeInsets.zero,
                  ),
                ),
              ),
              if (widget.password)
                IconButton(
                  tooltip: _hidden ? 'Show password'.tr : 'Hide password'.tr,
                  onPressed: () => setState(() => _hidden = !_hidden),
                  icon: Icon(_hidden ? Icons.visibility_outlined : Icons.visibility_off_outlined, size: 20.sp, color: appTextMuted),
                ),
            ],
          ),
        ),
        if (widget.error != null) ...[
          SizedBox(height: 6.sp),
          Text(widget.error!, style: AppText.caption.copyWith(color: appDanger)),
        ],
      ],
    );
  }
}

/// Kotak pesan error di atas form (canvas LoginError).
class EssErrorBanner extends StatelessWidget {
  const EssErrorBanner(this.message, {super.key});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.all(12.sp),
      decoration: BoxDecoration(
        color: appDangerSoft,
        borderRadius: BorderRadius.circular(14.sp),
        border: Border.all(color: appDangerBorder),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(Icons.error_outline_rounded, size: 18.sp, color: appDanger),
          SizedBox(width: 10.sp),
          Expanded(child: Text(message.tr, style: AppText.label.copyWith(color: appDanger, height: 1.45))),
        ],
      ),
    );
  }
}

/// Logo aplikasi: kotak putih dengan ikon (canvas Splash dan Login).
class EssAppLogo extends StatelessWidget {
  const EssAppLogo({super.key, this.size = 44});

  final double size;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size.sp,
      height: size.sp,
      decoration: BoxDecoration(
        color: appWhite,
        borderRadius: BorderRadius.circular((size * 0.29).sp),
        boxShadow: const [BoxShadow(color: appShadowSheet, blurRadius: 30, offset: Offset(0, 10))],
      ),
      padding: EdgeInsets.all((size * 0.16).sp),
      // Logo Informance yang sama dengan ikon aplikasi (assets/icon/app_icon.png).
      child: Image.asset('assets/icon/app_icon.png', fit: BoxFit.contain, semanticLabel: 'Informance'.tr),
    );
  }
}
