import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/model/model_approver.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

/// Pengajuan koreksi absen. Disalin dari lib/ess_new/apply_attendance/model/model_apply_attendance.dart.
class ModelAttendance {
  ModelAttendance({
    this.id,
    this.date,
    this.timeIn,
    this.timeOut,
    this.shift,
    this.lateMinutes = 0,
    this.earlyMinutes = 0,
    this.deskripsi,
    this.status,
    this.rejectedSuperiorReason,
    this.rejectedHrdReason,
    this.canceledReason,
    this.createdAt,
    ModelDecidedBy? decidedBy,
  }) : decidedBy = decidedBy ?? ModelDecidedBy();

  /// Siapa yang approve / reject: atasan, lalu HR.
  final ModelDecidedBy decidedBy;
  final String? id;
  final String? date;
  final String? timeIn;
  final String? timeOut;

  /// Shift hari itu ("08:00 - 17:00"), null bila libur / tanpa shift; terlambat / pulang awal jam yang diajukan terhadapnya.
  final String? shift;
  final int lateMinutes;
  final int earlyMinutes;
  final String? deskripsi;
  final String? status;
  final String? rejectedSuperiorReason;
  final String? rejectedHrdReason;
  final String? canceledReason;
  final String? createdAt;

  factory ModelAttendance.fromJson(Map<String, dynamic> json) => ModelAttendance(
        id: asString(json['id']),
        date: json['date'],
        timeIn: json['time_in'],
        timeOut: json['time_out'],
        shift: json['shift'],
        lateMinutes: asInt(json['late_minutes']) ?? 0,
        earlyMinutes: asInt(json['early_minutes']) ?? 0,
        deskripsi: json['deskripsi'],
        status: json['status'],
        rejectedSuperiorReason: json['rejected_superior_reason'],
        rejectedHrdReason: json['rejected_hrd_reason'],
        canceledReason: json['canceled_reason'],
        createdAt: json['created_at'],
        decidedBy: ModelDecidedBy.fromJson(json),
      );

  /// Body POST /create_attendance: kunci sama persis dengan aplikasi lama (termasuk yang kosong).
  Map<String, dynamic> toJson() => {
        'id': id,
        'date': date,
        'time_in': timeIn,
        'time_out': timeOut,
        'deskripsi': deskripsi,
        'status': status,
        'rejected_superior_reason': rejectedSuperiorReason,
        'rejected_hrd_reason': rejectedHrdReason,
        'canceled_reason': canceledReason,
        'created_at': createdAt,
      };

  AppStatus get appStatus => AppStatus.fromApi(status);
}

/// GET /attendance_correction_setting: tanggal yang bisa dikoreksi dan kuota bulan berjalan
/// (setting per perusahaan di API, ess_master.mst_setting_attendance).
class ModelAttendanceCorrectionSetting {
  ModelAttendanceCorrectionSetting({
    required this.maxDaysBack,
    this.maxCorrections,
    this.firstDate,
    this.lastDate,
    this.periodStart,
    this.periodEnd,
    this.usedInPeriod = 0,
    this.superiorMissing = false,
  });

  final int maxDaysBack;

  /// null = tidak dibatasi.
  final int? maxCorrections;
  final DateTime? firstDate;
  final DateTime? lastDate;
  final DateTime? periodStart;
  final DateTime? periodEnd;
  final int usedInPeriod;

  /// Atasan belum diisi di HRIS: koreksi tidak bisa diajukan, hubungi HRD.
  final bool superiorMissing;

  factory ModelAttendanceCorrectionSetting.fromJson(Map<String, dynamic> json) => ModelAttendanceCorrectionSetting(
        maxDaysBack: int.tryParse('${json['max_days_back']}') ?? 14,
        maxCorrections: int.tryParse('${json['max_corrections']}'),
        firstDate: DateTime.tryParse('${json['first_date']}'),
        lastDate: DateTime.tryParse('${json['last_date']}'),
        periodStart: DateTime.tryParse('${json['period_start']}'),
        periodEnd: DateTime.tryParse('${json['period_end']}'),
        usedInPeriod: int.tryParse('${json['used_in_period']}') ?? 0,
        superiorMissing: json['superior_missing'] == true,
      );
}
