import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';

/// Gaya teks dari canvas. Berupa getter karena ukurannya ikut skala Font size.
class AppText {
  AppText._();

  static const String family = 'Geist';

  // Judul besar di header (34, tipis)
  static TextStyle get display => TextStyle(fontFamily: family, fontSize: 34.sp, fontWeight: FontWeight.w300, letterSpacing: -0.7, height: 1.1, color: appOnDark);
  // Angka besar (contoh: "2 days", "Performer")
  static TextStyle get hero => TextStyle(fontFamily: family, fontSize: 44.sp, fontWeight: FontWeight.w300, letterSpacing: -1.3, height: 1.1, color: appOnDark);
  // Label kecil kapital di header ("MANAGER SELF SERVICE")
  static TextStyle get eyebrow => TextStyle(fontFamily: family, fontSize: 10.5.sp, fontWeight: FontWeight.w500, letterSpacing: 0.84, color: appOnDarkFaint);
  // Judul dialog
  static TextStyle get dialogTitle => TextStyle(fontFamily: family, fontSize: 18.sp, fontWeight: FontWeight.w600, color: appInk);
  // Judul sheet / section
  static TextStyle get title => TextStyle(fontFamily: family, fontSize: 17.sp, fontWeight: FontWeight.w600, color: appInk);
  static TextStyle get section => TextStyle(fontFamily: family, fontSize: 16.sp, fontWeight: FontWeight.w600, color: appInk);
  // Isi
  static TextStyle get body => TextStyle(fontFamily: family, fontSize: 14.sp, height: 1.5, color: appTextBody);
  static TextStyle get bodyStrong => TextStyle(fontFamily: family, fontSize: 14.sp, fontWeight: FontWeight.w500, color: appInk);
  static TextStyle get input => TextStyle(fontFamily: family, fontSize: 15.sp, color: appInk);
  static TextStyle get label => TextStyle(fontFamily: family, fontSize: 13.sp, color: appTextMuted);
  static TextStyle get caption => TextStyle(fontFamily: family, fontSize: 12.sp, color: appTextMuted);
  static TextStyle get button => TextStyle(fontFamily: family, fontSize: 15.sp, fontWeight: FontWeight.w500);
  static TextStyle get chip => TextStyle(fontFamily: family, fontSize: 13.sp);
  static TextStyle get badge => TextStyle(fontFamily: family, fontSize: 11.5.sp, fontWeight: FontWeight.w600);
}
