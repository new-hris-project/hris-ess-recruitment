import 'dart:async';

import 'package:device_info_plus/device_info_plus.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/app_routes.dart';
import 'package:mobile_employee_self_service/redesign/config/environment.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/services/service_push.dart';

/// Splash (canvas Splash): logo, nama aplikasi, progress, versi. Lalu ke Home kalau sudah login, atau ke Login.
class ScreenSplash extends StatefulWidget {
  const ScreenSplash({super.key});

  @override
  State<ScreenSplash> createState() => _ScreenSplashState();
}

class _ScreenSplashState extends State<ScreenSplash> with SingleTickerProviderStateMixin {
  late final AnimationController _progress = AnimationController(vsync: this, duration: const Duration(milliseconds: 1400))..forward();

  @override
  void initState() {
    super.initState();
    _start();
  }

  @override
  void dispose() {
    _progress.dispose();
    super.dispose();
  }

  Future<void> _start() async {
    // Aplikasi lama menutup diri di emulator. Dipertahankan di build release saja,
    // supaya pengembangan di emulator tetap bisa.
    if (kReleaseMode && defaultTargetPlatform == TargetPlatform.android) {
      final android = await DeviceInfoPlugin().androidInfo;
      if (!android.isPhysicalDevice) {
        SystemNavigator.pop();
        return;
      }
    }
    await Future.delayed(const Duration(milliseconds: 1400));
    final loggedIn = await Session.isLoggedIn();
    if (loggedIn) unawaited(ServicePush.registerDevice());
    // Aplikasi ditutup di layar ganti password wajib: kembali ke sana, bukan ke Home.
    final mustChange = loggedIn && await Session.mustChangePassword();
    Get.offAllNamed(!loggedIn ? AppRoutes.login : (mustChange ? AppRoutes.changePasswordRequired : AppRoutes.main));
  }

  @override
  Widget build(BuildContext context) {
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        body: Container(
          decoration: const BoxDecoration(gradient: appHeaderGradientSplash),
          child: Stack(
            children: [
              Center(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const EssAppLogo(size: 76),
                    SizedBox(height: 18.sp),
                    Text('Informance ESS'.tr, style: AppText.title.copyWith(fontSize: 26.sp, fontWeight: FontWeight.w500, color: appOnDark)),
                    SizedBox(height: 4.sp),
                    Text('Employee Self Service'.tr, style: AppText.label.copyWith(color: appOnDarkMuted)),
                  ],
                ),
              ),
              Positioned(
                left: 0,
                right: 0,
                bottom: 48.sp + MediaQuery.of(context).padding.bottom,
                child: Column(
                  children: [
                    SizedBox(
                      width: 120.sp,
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(radiusPill),
                        child: AnimatedBuilder(
                          animation: _progress,
                          builder: (_, __) => LinearProgressIndicator(
                            value: _progress.value,
                            minHeight: 3,
                            color: appOnDark,
                            backgroundColor: appOnDarkLine,
                          ),
                        ),
                      ),
                    ),
                    SizedBox(height: 10.sp),
                    Text('v${Environment.appVersion}', style: AppText.caption.copyWith(color: appOnDarkFaint)),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
