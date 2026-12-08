import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

/// Field form canvas (`.fld`): label kecil di atas, input tanpa kotak, garis bawah.
class EssTextField extends StatelessWidget {
  const EssTextField({
    super.key,
    required this.label,
    this.controller,
    this.hint,
    this.required = false,
    this.optional = false,
    this.maxLines = 1,
    this.maxLength,
    this.keyboardType,
    this.obscureText = false,
    this.autofocus = false,
    this.error,
    this.focused = false,
    this.suffix,
    this.onChanged,
    this.enabled = true,
    this.inputFormatters,
    this.prefixText,
  });

  final String label;
  final TextEditingController? controller;
  final String? hint;
  final bool required;

  /// Teks abu " · optional" di belakang label (sama dengan EssFormSection.note).
  final bool optional;
  final int maxLines;

  /// Tampilkan penghitung "104 / 500".
  final int? maxLength;
  final TextInputType? keyboardType;
  final bool obscureText;
  final bool autofocus;
  final String? error;

  /// Garis bawah tebal navy, untuk field yang sedang diisi di sheet.
  final bool focused;
  final Widget? suffix;
  final ValueChanged<String>? onChanged;
  final bool enabled;

  /// Contoh: [RupiahInputFormatter()] atau FilteringTextInputFormatter.digitsOnly.
  final List<TextInputFormatter>? inputFormatters;

  /// Teks di depan isi (contoh: "Rp ").
  final String? prefixText;

  @override
  Widget build(BuildContext context) {
    final lineColor = error != null ? appDanger : (focused ? appInk : appLine);
    return Container(
      padding: EdgeInsets.symmetric(vertical: 14.sp),
      decoration: BoxDecoration(border: Border(bottom: BorderSide(color: lineColor, width: focused || error != null ? 1.5 : 1))),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text.rich(TextSpan(text: label.tr, style: AppText.label, children: [
            if (required) TextSpan(text: '\u00A0*', style: AppText.label.copyWith(color: appDanger)),
            if (optional && !required) TextSpan(text: ' · optional'.tr, style: AppText.caption),
          ])),
          SizedBox(height: 6.sp),
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Expanded(
                child: TextField(
                  controller: controller,
                  maxLines: obscureText ? 1 : maxLines,
                  minLines: 1,
                  maxLength: maxLength,
                  keyboardType: keyboardType,
                  obscureText: obscureText,
                  autofocus: autofocus,
                  enabled: enabled,
                  onChanged: onChanged,
                  inputFormatters: inputFormatters,
                  style: AppText.input,
                  decoration: InputDecoration(
                    hintText: hint,
                    prefixText: prefixText,
                    prefixStyle: AppText.input,
                    hintStyle: AppText.input.copyWith(color: appTextFaint),
                    counterStyle: AppText.caption,
                    isDense: true,
                    border: InputBorder.none,
                    contentPadding: EdgeInsets.zero,
                  ),
                ),
              ),
              if (suffix != null) ...[SizedBox(width: 10.sp), suffix!],
            ],
          ),
          if (error != null) ...[
            SizedBox(height: 6.sp),
            Text(error!, style: AppText.caption.copyWith(color: appDanger)),
          ],
        ],
      ),
    );
  }
}
