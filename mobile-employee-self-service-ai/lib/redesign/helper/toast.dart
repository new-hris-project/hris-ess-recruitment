import 'dart:async';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

enum ToastType { success, error, warning, info }

/// Snackbar canvas (board "Feedback states"): satu kartu gelap di bawah, warna ikon yang membawa arti, 3 detik.
///
/// Ditampilkan sebagai OverlayEntry di navigator, bukan snackbar GetX: selama snackbar GetX terbuka,
/// `Get.back()` hanya menutup snackbar dan tidak menutup halaman, dialog atau sheet. Akibatnya simpan/kembali
/// yang dipanggil dalam 3 detik setelah toast tidak menutup layar (bug review IDP 10-12-2026).
class CustomToast {
  CustomToast._();

  static OverlayEntry? _entry;
  static Timer? _timer;

  /// Ada toast yang sedang tampil.
  static bool get isOpen => _entry != null;

  /// Tutup toast yang sedang tampil.
  static void close() {
    _timer?.cancel();
    _timer = null;
    _entry?.remove();
    _entry = null;
  }

  /// [action] + [onAction]: tombol teks di kanan (canvas NotificationsDeleted: "Undo"), toast ditutup saat ditekan.
  static void show(ToastType type, String message, {String? action, VoidCallback? onAction, Duration duration = const Duration(seconds: 3)}) {
    final (color, icon) = switch (type) {
      ToastType.success => (appToastSuccess, Icons.check_rounded),
      ToastType.error => (appToastError, Icons.error_outline_rounded),
      ToastType.warning => (appToastWarning, Icons.warning_amber_rounded),
      ToastType.info => (appToastInfo, Icons.info_outline_rounded),
    };

    close();
    final overlay = Get.key.currentState?.overlay;
    if (overlay == null) return;
    late final OverlayEntry entry;
    entry = OverlayEntry(
      builder: (context) => _ToastView(
        child: Container(
          padding: EdgeInsets.all(12.sp),
          decoration: BoxDecoration(color: appToastSurface, borderRadius: BorderRadius.circular(8)),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(icon, color: color, size: 18.sp),
              SizedBox(width: 10.sp),
              Expanded(
                child: Text(message.tr, style: AppText.body.copyWith(fontSize: 13.sp, color: appWhite, height: 1.45)),
              ),
              if (action != null)
                InkWell(
                  onTap: () {
                    if (_entry == entry) close();
                    onAction?.call();
                  },
                  child: Padding(
                    padding: EdgeInsets.symmetric(horizontal: 4.sp, vertical: 2.sp),
                    child: Text(action.tr, style: AppText.body.copyWith(fontSize: 13.sp, fontWeight: FontWeight.w600, color: appToastInfo, height: 1.45)),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
    _entry = entry;
    overlay.insert(entry);
    _timer = Timer(duration, () {
      if (_entry == entry) close();
    });
  }

  static void success(String message) => show(ToastType.success, message);
  static void error(String message) => show(ToastType.error, message);
  static void warning(String message) => show(ToastType.warning, message);
  static void info(String message) => show(ToastType.info, message);
}

/// Kartu toast di bawah layar, di atas keyboard dan area aman, dengan animasi masuk.
class _ToastView extends StatelessWidget {
  const _ToastView({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final media = MediaQuery.of(context);
    final bottom = (media.viewInsets.bottom > 0 ? media.viewInsets.bottom : media.padding.bottom) + 24.sp;
    return Positioned(
      left: 16.sp,
      right: 16.sp,
      bottom: bottom,
      child: TweenAnimationBuilder<double>(
        tween: Tween(begin: 0, end: 1),
        duration: const Duration(milliseconds: 220),
        curve: Curves.easeOutCubic,
        builder: (context, t, child) => Opacity(opacity: t, child: Transform.translate(offset: Offset(0, (1 - t) * 24), child: child)),
        child: Material(type: MaterialType.transparency, child: child),
      ),
    );
  }
}
