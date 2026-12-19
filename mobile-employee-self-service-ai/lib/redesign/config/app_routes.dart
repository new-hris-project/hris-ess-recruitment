import 'package:flutter/foundation.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/modules/activity/screen/screen_activity.dart';
import 'package:mobile_employee_self_service/redesign/modules/attendance/screen/screen_attendance.dart';
import 'package:mobile_employee_self_service/redesign/modules/auth/screen/screen_account_simple.dart';
import 'package:mobile_employee_self_service/redesign/modules/auth/screen/screen_change_password.dart';
import 'package:mobile_employee_self_service/redesign/modules/auth/screen/screen_login.dart';
import 'package:mobile_employee_self_service/redesign/modules/auth/screen/screen_splash.dart';
import 'package:mobile_employee_self_service/redesign/modules/company/screen/screen_company.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/screen/screen_all_services.dart';
// import 'package:mobile_employee_self_service/redesign/modules/hotel/screen/screen_hotel.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/screen/screen_leave_dashboard.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/screen/screen_leave_history.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/screen/screen_medical.dart';
import 'package:mobile_employee_self_service/redesign/modules/navigation/screen/screen_main.dart';
import 'package:mobile_employee_self_service/redesign/modules/showcase/screen/screen_showcase.dart';
// import 'package:mobile_employee_self_service/redesign/modules/transport/screen/screen_transport.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip.dart';

/// Nama route redesign. Navigasi tetap GetX (Get.toNamed / Get.offAllNamed).
class AppRoutes {
  AppRoutes._();

  static const String splash = '/redesign/splash';
  static const String login = '/redesign/login';
  static const String forgotPassword = '/redesign/forgot-password';
  static const String resetSent = '/redesign/reset-sent';
  static const String changePassword = '/redesign/change-password';

  /// Ganti password wajib setelah login (user baru / setelah reset password): tanpa tombol kembali.
  static const String changePasswordRequired = '/redesign/change-password-required';
  static const String passwordUpdated = '/redesign/password-updated';
  static const String main = '/redesign/main';
  static const String allServices = '/redesign/all-services';
  static const String activity = '/redesign/activity';
  static const String attendance = '/redesign/attendance';
  static const String leave = '/redesign/leave';
  static const String leaveDashboard = '/redesign/leave/dashboard';
  static const String trip = '/redesign/trip';
  // Transport dan Hotel digabung ke Business trip (2026-10-31); layarnya dikomentari, nama route tetap.
  static const String transport = '/redesign/transport';
  static const String hotel = '/redesign/hotel';
  static const String medical = '/redesign/medical';
  static const String company = '/redesign/company';
  static const String showcase = '/redesign/showcase';

  static const String initial = splash;

  static final pages = <GetPage>[
    GetPage(name: splash, page: () => const ScreenSplash()),
    GetPage(name: login, page: () => const ScreenLogin()),
    GetPage(name: forgotPassword, page: () => ScreenForgotPassword()),
    GetPage(name: resetSent, page: () => ScreenResetSent()),
    GetPage(name: changePassword, page: () => ScreenChangePassword()),
    GetPage(name: changePasswordRequired, page: () => ScreenChangePassword(required: true)),
    GetPage(name: passwordUpdated, page: () => const ScreenPasswordUpdated()),
    GetPage(name: main, page: () => const ScreenMain()),
    GetPage(name: allServices, page: () => const ScreenAllServices()),
    GetPage(name: activity, page: () => ScreenActivity()),
    GetPage(name: attendance, page: () => ScreenAttendanceHistory()),
    GetPage(name: leave, page: () => ScreenLeaveHistory()),
    GetPage(name: leaveDashboard, page: () => ScreenLeaveDashboard()),
    GetPage(name: trip, page: () => ScreenTripHistory()),
    // GetPage(name: transport, page: () => ScreenTransportHistory()),
    // GetPage(name: hotel, page: () => ScreenHotelHistory()),
    GetPage(name: medical, page: () => ScreenMedicalHistory()),
    GetPage(name: company, page: () => const ScreenCompanyProfile()),
    if (kDebugMode) GetPage(name: showcase, page: () => const ScreenShowcase()),
  ];
}
