import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_button.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

/// Tampilan kosong (board "Feedback states" · EMPTY): ikon, judul, satu kalimat, tombol opsional.
class EmptyView extends StatelessWidget {
  const EmptyView({super.key, required this.title, this.message, this.icon = Icons.inbox_outlined, this.actionLabel, this.onAction});

  final String title;
  final String? message;
  final IconData icon;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) => _StateMessage(
        icon: icon,
        iconColor: appTextMuted,
        iconBackground: appSurfaceMuted,
        title: title,
        message: message,
        actionLabel: actionLabel,
        onAction: onAction,
      );
}

/// Gagal memuat (board "Feedback states" · LOAD FAILED).
class ErrorView extends StatelessWidget {
  const ErrorView({
    super.key,
    this.title = "Couldn't load this page",
    this.message = "The server didn't respond. Check your connection and try again.",
    this.onRetry,
  });

  final String title;
  final String message;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) => _StateMessage(
        icon: Icons.cloud_off_rounded,
        iconColor: appDanger,
        iconBackground: appDangerSoft,
        title: title,
        message: message,
        actionLabel: onRetry == null ? null : 'Try again'.tr,
        onAction: onRetry,
      );
}

/// Skeleton list (board "Feedback states" · LOADING): bentuknya sama dengan list asli, tanpa spinner di halaman kosong.
class LoadingView extends StatefulWidget {
  const LoadingView({super.key, this.count = 3, this.itemHeight = 96});

  final int count;
  final double itemHeight;

  @override
  State<LoadingView> createState() => _LoadingViewState();
}

class _LoadingViewState extends State<LoadingView> with SingleTickerProviderStateMixin {
  late final AnimationController _pulse = AnimationController(vsync: this, duration: const Duration(milliseconds: 900))..repeat(reverse: true);

  @override
  void dispose() {
    _pulse.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return FadeTransition(
      opacity: Tween(begin: 0.45, end: 1.0).animate(_pulse),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: List.generate(
          widget.count,
          (_) => Container(
            height: widget.itemHeight.sp,
            margin: EdgeInsets.only(bottom: 10.sp),
            decoration: BoxDecoration(color: appSurfaceMuted, borderRadius: BorderRadius.circular(radiusCard)),
          ),
        ),
      ),
    );
  }
}

class _StateMessage extends StatelessWidget {
  const _StateMessage({
    required this.icon,
    required this.iconColor,
    required this.iconBackground,
    required this.title,
    this.message,
    this.actionLabel,
    this.onAction,
  });

  final IconData icon;
  final Color iconColor;
  final Color iconBackground;
  final String title;
  final String? message;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.symmetric(vertical: 32.sp, horizontal: 8.sp),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 56.sp,
            height: 56.sp,
            decoration: BoxDecoration(color: iconBackground, shape: BoxShape.circle),
            child: Icon(icon, color: iconColor, size: 26.sp),
          ),
          SizedBox(height: 14.sp),
          Text(title.tr, style: AppText.section, textAlign: TextAlign.center),
          if (message != null) ...[
            SizedBox(height: 6.sp),
            Text(message!.tr, style: AppText.body, textAlign: TextAlign.center),
          ],
          if (actionLabel != null && onAction != null) ...[
            SizedBox(height: 16.sp),
            EssButton(label: actionLabel!, onPressed: onAction, size: EssButtonSize.medium, variant: EssButtonVariant.secondary),
          ],
        ],
      ),
    );
  }
}
