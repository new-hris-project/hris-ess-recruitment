import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/app_routes.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';

/// UAT 17-12-2026: Forgot password > Back to login showed "A TextEditingController was used after being disposed" in the login fields.
void main() {
  testWidgets('the login form works after Forgot password and Back to login', (tester) async {
    Get.put(AppScaleController(), permanent: true);
    tester.view.physicalSize = const Size(1179, 2556);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(GetMaterialApp(initialRoute: AppRoutes.login, getPages: AppRoutes.pages));
    await tester.pumpAndSettle();

    for (var i = 0; i < 2; i++) {
      await tester.tap(find.text('Forgot password?'));
      await tester.pumpAndSettle();
      Get.toNamed(AppRoutes.resetSent);
      await tester.pumpAndSettle();
      await tester.tap(find.text('Back to login'));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);

      await tester.enterText(find.byType(TextField).first, '9928704564');
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(find.text('9928704564'), findsOneWidget);
    }

    // the session ends while the login screen is already open
    Get.offAllNamed(AppRoutes.login);
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField).last, 'secret');
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
  });
}
