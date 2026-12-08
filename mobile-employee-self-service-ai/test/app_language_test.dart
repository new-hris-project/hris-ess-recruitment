import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_language.dart';

// Default language: English until the user picks one (Excel, 2026-11-11; see AppLanguage.fromCode).
void main() {
  tearDown(Get.reset);

  test('the default is English', () {
    expect(AppLanguage.fromCode(null), AppLanguage.english);
    expect(AppLanguage.fromCode('xx'), AppLanguage.english);
    expect(AppLanguageController().language.value, AppLanguage.english);
  });

  test('a saved choice is read back', () {
    expect(AppLanguage.fromCode('en'), AppLanguage.english);
    expect(AppLanguage.fromCode('id'), AppLanguage.indonesian);
  });

  test('the header follows the choice, and is English before the app is ready', () {
    expect(AppLanguageController.headerValue, 'en');
    final c = Get.put(AppLanguageController());
    expect(AppLanguageController.headerValue, 'en');
    c.language.value = AppLanguage.indonesian;
    expect(AppLanguageController.headerValue, 'id');
  });
}
