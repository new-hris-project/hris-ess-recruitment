import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:get/get.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile_employee_self_service/redesign/config/app_routes.dart';
import 'package:mobile_employee_self_service/redesign/config/app_theme.dart';
import 'package:mobile_employee_self_service/redesign/config/hive_setting.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_language.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/services/service_push.dart';
import 'package:mobile_employee_self_service/redesign/translations/app_translations.dart';

/// Siapkan semua yang dibutuhkan redesign sebelum runApp. Dipanggil dari lib/main.dart.
Future<void> initRedesign() async {
  final scale = Get.put(AppScaleController(), permanent: true);
  await scale.load();
  await initializeDateFormatting();
  await Get.put(AppLanguageController(), permanent: true).load();
  await openHive();
  await ServicePush.init();
  ServicePush.listenLifecycle();
}

/// Aplikasi ESS versi redesign (canvas ESS Redesign). Dipilih lewat switch di lib/main.dart.
class RedesignApp extends StatelessWidget {
  const RedesignApp({super.key});

  @override
  Widget build(BuildContext context) {
    return GetMaterialApp(
      title: 'Informance ESS',
      debugShowCheckedModeBanner: false,
      popGesture: true,
      theme: appTheme(),
      translations: AppTranslations(),
      locale: AppLanguageController.to.language.value.locale,
      fallbackLocale: AppLanguage.english.locale,
      supportedLocales: [for (final x in AppLanguage.values) x.locale],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
      initialRoute: AppRoutes.initial,
      getPages: AppRoutes.pages,
      // Tap di luar kolom isian = tutup keyboard. Di iPhone keyboard tidak punya tombol tutup,
      // dan kolom multi-baris (mis. Reason) memakai return untuk baris baru.
      builder: (context, child) => GestureDetector(
        behavior: HitTestBehavior.translucent,
        onTap: () => FocusManager.instance.primaryFocus?.unfocus(),
        child: child,
      ),
    );
  }
}
