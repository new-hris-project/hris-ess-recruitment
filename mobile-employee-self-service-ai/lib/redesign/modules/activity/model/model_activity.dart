import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

/// Satu aktivitas di hari terpilih (GET /daily_activity). Disalin dari lib/ess_new/activity/model/model_activity.dart.
class ModelActivity {
  ModelActivity({this.type, this.deskripsi, this.status, this.shift});

  final String? type;
  final String? deskripsi;
  final String? status;

  /// Jadwal shift hari itu ("08:00 - 17:00"), hanya di baris kehadiran.
  final String? shift;

  factory ModelActivity.fromJson(Map<String, dynamic> json) =>
      ModelActivity(type: json['type'], deskripsi: json['deskripsi'], status: json['status'], shift: json['shift']);

  AppStatus get appStatus => AppStatus.fromApi(status);

  /// (judul, ikon, warna, latar) per jenis, urutan pencocokan sama dengan aplikasi lama.
  (String, IconData, Color, Color) get look {
    final t = (type ?? '').toLowerCase();
    if (t.contains('correction')) return ('Attendance Correction', Icons.edit_calendar_outlined, appGreen, appGreenSoft);
    if (t == 'ptk') return ('PTK', Icons.badge_outlined, appTeal, appTealSoft);
    if (t.contains('attendance')) return ('Attendance', Icons.fingerprint_rounded, appGreen, appGreenSoft);
    if (t.contains('leave') || t.contains('cuti')) return ('Leave', Icons.event_outlined, appBlue, appBlueSoft);
    if (t.contains('izin')) return ('Permission', Icons.schedule_outlined, appWarning, appWarningSoft);
    if (t.contains('business') || t.contains('dinas')) return ('Business Trip', Icons.flight_takeoff_rounded, appPurple, appPurpleSoft);
    if (t.contains('medical')) return ('Medical Claim', Icons.medical_services_outlined, appDanger, appDangerSoft);
    if (t.contains('transport')) return ('Transport', Icons.directions_bus_outlined, appSky, appSkySoft);
    if (t.contains('akomodasi')) return ('Hotel', Icons.hotel_outlined, appOrange, appOrangeSoft);
    return ('Attendance'.tr, Icons.fingerprint_rounded, appGreen, appGreenSoft);
  }
}
