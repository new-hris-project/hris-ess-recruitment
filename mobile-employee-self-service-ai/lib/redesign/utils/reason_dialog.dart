import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_bottom_sheet.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_button.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_text_field.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

/// Sheet alasan untuk cancel dan reject (canvas: CancelDialog, RejectReason).
/// Alasan wajib, sama seperti aplikasi lama. Mengembalikan alasan, atau null kalau user batal.
class ReasonDialog {
  ReasonDialog._();

  static Future<String?> cancel({String title = 'Cancel this request?', String? subtitle, String? note}) => show(
        title: title,
        subtitle: subtitle,
        label: 'Reason for cancelling'.tr,
        hint: 'e.g. Plans changed'.tr,
        keepText: 'Keep request'.tr,
        confirmText: 'Cancel request'.tr,
        requiredMessage: 'Cancel reason is required'.tr,
        note: note,
      );

  static Future<String?> reject({String title = 'Reject this request?', String? subtitle, String? note}) => show(
        title: title,
        subtitle: subtitle,
        label: 'Reason'.tr,
        hint: 'Tell them why, so they can fix it'.tr,
        keepText: 'Back'.tr,
        confirmText: 'Reject'.tr,
        requiredMessage: 'Reject reason is required'.tr,
        note: note,
      );

  static Future<String?> show({
    required String title,
    String? subtitle,
    required String label,
    required String hint,
    required String keepText,
    required String confirmText,
    required String requiredMessage,
    String? note,
  }) {
    return EssBottomSheet.show<String>(
      title: title,
      subtitle: subtitle,
      showClose: false,
      child: _ReasonForm(
        label: label,
        hint: hint,
        keepText: keepText,
        confirmText: confirmText,
        requiredMessage: requiredMessage,
        note: note,
      ),
    );
  }
}

class _ReasonForm extends StatefulWidget {
  const _ReasonForm({
    required this.label,
    required this.hint,
    required this.keepText,
    required this.confirmText,
    required this.requiredMessage,
    this.note,
  });

  final String label;
  final String hint;
  final String keepText;
  final String confirmText;
  final String requiredMessage;
  final String? note;

  @override
  State<_ReasonForm> createState() => _ReasonFormState();
}

class _ReasonFormState extends State<_ReasonForm> {
  final _controller = TextEditingController();
  String? _error;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _submit() {
    final text = _controller.text.trim();
    if (text.isEmpty) {
      setState(() => _error = widget.requiredMessage);
      return;
    }
    Get.back(result: text);
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        EssTextField(
          label: widget.label,
          hint: widget.hint,
          controller: _controller,
          required: true,
          maxLines: 3,
          autofocus: true,
          error: _error,
          focused: true,
          onChanged: (_) {
            if (_error != null) setState(() => _error = null);
          },
        ),
        if (widget.note != null) ...[
          SizedBox(height: 8.sp),
          Text(widget.note!, style: AppText.caption),
        ],
        SizedBox(height: 12.sp),
        Row(children: [
          Expanded(
            child: EssButton(
              label: widget.keepText,
              variant: EssButtonVariant.secondary,
              size: EssButtonSize.medium,
              onPressed: () => Get.back(),
            ),
          ),
          SizedBox(width: 8.sp),
          Expanded(
            child: EssButton(
              label: widget.confirmText,
              variant: EssButtonVariant.danger,
              size: EssButtonSize.medium,
              onPressed: _submit,
            ),
          ),
        ]),
      ],
    );
  }
}
