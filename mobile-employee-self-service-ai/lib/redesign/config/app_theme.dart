import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

ThemeData appTheme() {
  final base = ThemeData(
    useMaterial3: true,
    fontFamily: AppText.family,
    scaffoldBackgroundColor: appWhite,
    canvasColor: appWhite,
    colorScheme: ColorScheme.fromSeed(
      seedColor: appInk,
      primary: appInk,
      onPrimary: appWhite,
      secondary: appBlue,
      error: appDanger,
      surface: appWhite,
      onSurface: appInk,
    ),
  );

  return base.copyWith(
    textTheme: base.textTheme.apply(bodyColor: appInk, displayColor: appInk, fontFamily: AppText.family),
    dividerColor: appLine,
    dividerTheme: const DividerThemeData(color: appLine, thickness: 1, space: 1),
    textSelectionTheme: const TextSelectionThemeData(cursorColor: appInk, selectionColor: appBlueLight, selectionHandleColor: appInk),
    progressIndicatorTheme: const ProgressIndicatorThemeData(color: appInk),
    inputDecorationTheme: const InputDecorationTheme(
      isDense: true,
      border: InputBorder.none,
      contentPadding: EdgeInsets.zero,
      hintStyle: TextStyle(color: appTextFaint),
    ),
    bottomSheetTheme: const BottomSheetThemeData(backgroundColor: Colors.transparent, elevation: 0),
    dialogTheme: const DialogThemeData(backgroundColor: appWhite, surfaceTintColor: Colors.transparent),
    splashFactory: InkSparkle.splashFactory,
  );
}
