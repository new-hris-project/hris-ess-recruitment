import 'package:get/get.dart' show Trans;
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';

/// Respons GET /dashboard. Disalin dan dirapikan dari lib/ess_new/dashboard/model/model_dashboard.dart.
class ModelDashboard {
  ModelDashboard(
      {this.today,
      this.attendance,
      this.leave,
      this.medical,
      this.recentActivity = const []});

  final DashboardToday? today;
  final DashboardAttendance? attendance;
  final DashboardLeave? leave;
  final DashboardMedical? medical;
  final List<ModelRecentActivity> recentActivity;

  factory ModelDashboard.fromJson(Map<String, dynamic> json) => ModelDashboard(
        today: json['today'] is Map
            ? DashboardToday.fromJson(
                (json['today'] as Map).cast<String, dynamic>())
            : null,
        attendance: json['attendance'] != null
            ? DashboardAttendance.fromJson(json['attendance'])
            : null,
        leave: json['leave'] != null
            ? DashboardLeave.fromJson(json['leave'])
            : null,
        medical: json['medical'] != null
            ? DashboardMedical.fromJson(json['medical'])
            : null,
        recentActivity: (json['recent_activity'] as List? ?? [])
            .map((v) => ModelRecentActivity.fromJson(v))
            .toList(),
      );
}

/// Status kehadiran hari ini (`today.status` dari GET /dashboard).
enum TodayStatus { present, late, leave, trip, holiday, off, absent, notIn }

/// Kehadiran hari ini (canvas Home · Today's attendance): shift, jam masuk/keluar, lokasi kantor.
class DashboardToday {
  DashboardToday(
      {this.date,
      this.status = TodayStatus.notIn,
      this.shiftStart,
      this.shiftEnd,
      this.checkIn,
      this.checkOut,
      this.location});

  final DateTime? date;
  final TodayStatus status;

  /// "HH:mm"; null = tidak ada jadwal shift hari ini.
  final String? shiftStart;
  final String? shiftEnd;
  final String? checkIn;
  final String? checkOut;
  final String? location;

  factory DashboardToday.fromJson(Map<String, dynamic> json) {
    final shift = (json['shift'] as Map?)?.cast<String, dynamic>() ?? const {};
    String? text(dynamic v) =>
        (asString(v) ?? '').trim().isEmpty ? null : asString(v)!.trim();
    return DashboardToday(
      date: DateTime.tryParse(asString(json['date']) ?? ''),
      status: switch ((asString(json['status']) ?? '').toLowerCase()) {
        'present' => TodayStatus.present,
        'late' => TodayStatus.late,
        'leave' => TodayStatus.leave,
        'trip' => TodayStatus.trip,
        'holiday' => TodayStatus.holiday,
        'off' => TodayStatus.off,
        'absent' => TodayStatus.absent,
        _ => TodayStatus.notIn,
      },
      shiftStart: text(shift['start']),
      shiftEnd: text(shift['end']),
      checkIn: text(json['check_in']),
      checkOut: text(json['check_out']),
      location: text(json['location']),
    );
  }
}

class DashboardAttendance {
  DashboardAttendance(
      {this.workDays = 0,
      this.present = 0,
      this.late = 0,
      this.absent = 0,
      this.leave = 0,
      this.percent = 0});

  final int workDays;
  final int present;
  final int late;
  final int absent;
  final int leave;
  final int percent;

  factory DashboardAttendance.fromJson(Map<String, dynamic> json) =>
      DashboardAttendance(
        workDays: asInt(json['work_days']) ?? 0,
        present: asInt(json['present']) ?? 0,
        late: asInt(json['late']) ?? 0,
        absent: asInt(json['absent']) ?? 0,
        leave: asInt(json['leave']) ?? 0,
        percent: asInt(json['percent']) ?? 0,
      );

  /// Label kehadiran, ambang sama dengan aplikasi lama (attendance_card.dart).
  String get rateLabel {
    if (percent >= 95) return 'Excellent';
    if (percent >= 90) return 'Very good';
    if (percent >= 80) return 'Good';
    if (percent >= 70) return 'Fair';
    return 'Poor'.tr;
  }
}

/// Saldo cuti tahunan: total dari semua plafon yang masih aktif, plus rincian per plafon (`periods`).
class DashboardLeave {
  DashboardLeave(
      {this.remainder = 0,
      this.used = 0,
      this.pending = 0,
      this.borrowed = 0,
      this.borrowLeft = 0,
      this.amount = 0,
      this.percent = 0,
      this.periods = const [],
      this.history = const []});

  /// Sisa semua plafon aktif dikurangi hutang cuti yang belum lunas (bisa minus).
  final int remainder;

  /// Hari yang sudah disetujui.
  final int used;

  /// Hari yang masih menunggu persetujuan (sudah mengurangi `remainder`).
  final int pending;

  /// Hutang cuti yang belum dilunasi (dilunasi saat plafon tahun berikutnya di-generate).
  final int borrowed;

  /// Sisa hari yang masih boleh dipinjam.
  final int borrowLeft;
  final int amount;
  final int percent;

  /// Urut dari yang paling dulu hangus.
  final List<DashboardLeavePeriod> periods;

  /// Plafon 3 tahun terakhir termasuk yang sudah hangus, urut dari yang paling dulu hangus.
  final List<DashboardLeavePeriod> history;

  /// Untuk "Balance by period": history, atau periods kalau server belum mengirim history.
  List<DashboardLeavePeriod> get balancePeriods =>
      history.isEmpty ? periods : history;

  factory DashboardLeave.fromJson(Map<String, dynamic> json) => DashboardLeave(
        remainder: asInt(json['remainder']) ?? 0,
        used: asInt(json['used']) ?? 0,
        pending: asInt(json['pending']) ?? 0,
        borrowed: asInt(json['borrowed']) ?? 0,
        borrowLeft: asInt(json['borrow_left']) ?? 0,
        amount: asInt(json['amount']) ?? 0,
        percent: asInt(json['percent']) ?? 0,
        periods: (json['periods'] as List? ?? [])
            .whereType<Map>()
            .map(
                (v) => DashboardLeavePeriod.fromJson(v.cast<String, dynamic>()))
            .toList(),
        history: (json['history'] as List? ?? [])
            .whereType<Map>()
            .map(
                (v) => DashboardLeavePeriod.fromJson(v.cast<String, dynamic>()))
            .toList(),
      );

  /// Sisa cuti = jumlah sisa plafon aktif (tidak pernah lebih dari jatah, tidak minus). Hutang tidak dikurangkan di sini,
  /// tampil terpisah (`borrowed`).
  int get available => periods.isEmpty
      ? (remainder < 0 ? 0 : remainder)
      : periods.fold(0, (sum, p) => sum + (p.remainder < 0 ? 0 : p.remainder));

  /// Jatah per tahun = plafon terbaru (bukan total, yang bisa berisi sisa tahun lalu).
  int get yearlyAmount => periods.isEmpty ? amount : periods.last.amount;

  /// Plafon lama yang masih punya sisa dan akan hangus lebih dulu; null bila hanya satu periode.
  DashboardLeavePeriod? get expiringFirst => periods.length < 2
      ? null
      : periods
          .take(periods.length - 1)
          .where((p) => p.remainder > 0 && p.expDate != null)
          .firstOrNull;
}

/// Satu plafon cuti (satu periode), mis. jatah 2025 yang berlaku sampai 31 Mar 2026.
class DashboardLeavePeriod {
  DashboardLeavePeriod(
      {this.id,
      this.date,
      this.expDate,
      this.amount = 0,
      this.loanAmount = 0,
      this.used = 0,
      this.pending = 0,
      this.remainder = 0,
      this.borrowed = 0,
      this.isExpired = false});

  final String? id;
  final DateTime? date;
  final DateTime? expDate;
  final int amount;

  /// Hutang cuti tahun sebelumnya yang dipotong dari plafon ini (sudah termasuk di `used`/`pending`).
  final int loanAmount;
  final int used;
  final int pending;
  final int remainder;

  /// Hari pinjam cuti selama periode ini, dibayar dari jatah periode berikutnya (hanya di `history`).
  final int borrowed;

  /// Sudah hangus: sisanya tidak bisa dipakai lagi.
  final bool isExpired;

  factory DashboardLeavePeriod.fromJson(Map<String, dynamic> json) =>
      DashboardLeavePeriod(
        id: asString(json['id']),
        date: DateTime.tryParse(asString(json['date']) ?? ''),
        expDate: DateTime.tryParse(asString(json['exp_date']) ?? ''),
        amount: asInt(json['amount']) ?? 0,
        loanAmount: asInt(json['loan_amount']) ?? 0,
        used: asInt(json['used']) ?? 0,
        pending: asInt(json['pending']) ?? 0,
        remainder: asInt(json['remainder']) ?? 0,
        borrowed: asInt(json['borrowed']) ?? 0,
        isExpired: json['is_expired'] == true,
      );
}

class DashboardMedical {
  DashboardMedical({this.rawatJalan, this.rawatInap});

  final MedicalLimit? rawatJalan;
  final MedicalLimit? rawatInap;

  factory DashboardMedical.fromJson(Map<String, dynamic> json) =>
      DashboardMedical(
        rawatJalan: json['rawat_jalan'] != null
            ? MedicalLimit.fromJson(json['rawat_jalan'])
            : null,
        rawatInap: json['rawat_inap'] != null
            ? MedicalLimit.fromJson(json['rawat_inap'])
            : null,
      );
}

class MedicalLimit {
  MedicalLimit(
      {this.id,
      this.medicalType,
      this.totalPlafon = 0,
      this.sisaPlafon = 0,
      this.totalBiaya = 0,
      this.percent = 0});

  final String? id;
  final String? medicalType;
  final num totalPlafon;
  final num sisaPlafon;
  final num totalBiaya;
  final int percent;

  factory MedicalLimit.fromJson(Map<String, dynamic> json) => MedicalLimit(
        id: asString(json['id']),
        medicalType: json['medical_type'],
        totalPlafon: asNum(json['total_plafon']) ?? 0,
        sisaPlafon: asNum(json['sisa_plafon']) ?? 0,
        totalBiaya: asNum(json['total_biaya']) ?? 0,
        percent: asInt(json['percent']) ?? 0,
      );

  /// Bagian plafon yang masih tersisa (0..1), untuk bar di Home.
  double get remainingRatio =>
      totalPlafon <= 0 ? 0 : (sisaPlafon / totalPlafon).clamp(0, 1).toDouble();
}

enum ActivityType { leave, permission, trip, medical, attendance, other }

/// Satu baris "Recent activity". Field disalin dari RecentActivity di lib/ess_new/mms/model/model_approval.dart.
class ModelRecentActivity {
  ModelRecentActivity({
    this.id,
    this.type,
    this.activityName,
    this.requestDate,
    this.startDate,
    this.endDate,
    this.startTime,
    this.endTime,
    this.deskripsi,
    this.purpose,
    this.departureCity,
    this.arrivalCity,
    this.claimAmount,
    this.status,
  });

  final String? id;
  final String? type;
  final String? activityName;
  final String? requestDate;
  final String? startDate;
  final String? endDate;
  final String? startTime;
  final String? endTime;
  final String? deskripsi;
  final String? purpose;
  final String? departureCity;
  final String? arrivalCity;
  final num? claimAmount;
  final String? status;

  factory ModelRecentActivity.fromJson(Map<String, dynamic> json) =>
      ModelRecentActivity(
        id: asString(json['id']),
        type: json['type'],
        activityName: json['activity_name'],
        requestDate: json['request_date'],
        startDate: json['start_date'],
        endDate: json['end_date'],
        startTime: json['start_time'],
        endTime: json['end_time'],
        deskripsi: json['deskripsi'],
        purpose: json['purpose'],
        departureCity: _city(json['departure_city']),
        arrivalCity: _city(json['arrival_city']),
        claimAmount: asNum(json['claim_amount']),
        status: json['status'],
      );

  static String? _city(dynamic value) {
    if (value == null) return null;
    if (value is List) return value.isEmpty ? null : value.join(', ');
    final city = value.toString();
    return city.isEmpty ? null : city;
  }

  /// "cuti" / "izin" / "dinas" / "medical" / "attendance" dari API.
  ActivityType get activityType => switch (type?.toLowerCase()) {
        'cuti' => ActivityType.leave,
        'izin' => ActivityType.permission,
        // perjalanan dinas alur baru (trn_dinas_new) datang sebagai "dinas_request"; tanpa ini tampil "Dinas · tanggal pengajuan"
        'dinas' || 'dinas_request' => ActivityType.trip,
        'medical' => ActivityType.medical,
        'attendance' => ActivityType.attendance,
        _ => ActivityType.other,
      };
}
