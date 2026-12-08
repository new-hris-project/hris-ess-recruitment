import 'package:get/get.dart' show Trans;
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';

/// Status satu hari di kalender kehadiran anggota tim (canvas MemberStatus / MemberAttendance).
enum MemberDayStatus {
  onTime('On time', appSuccess, appSuccessSoft, appChartOnTime),
  late('Late', appWarning, appWarningSoft, appChartLate),
  leave('Leave / trip', appBlue, appBlueSoft, appChartLeave),
  absent('Absent', appDanger, appDangerSoft, appChartAbsent),
  holiday('Holiday', appTextMuted, appSurfaceMuted, appTextFaint);

  const MemberDayStatus(this._label, this.color, this.background, this.dot);

  /// Nilai `status` dari API: on_time, late, leave, trip (digabung dengan leave), absent, holiday. Lainnya = null.
  static MemberDayStatus? fromApi(String? v) => switch ((v ?? '').toLowerCase()) {
        'on_time' || 'ontime' || 'present' => onTime,
        'late' => late,
        'leave' || 'trip' => leave,
        'absent' => absent,
        'holiday' => holiday,
        _ => null,
      };
  final String _label;
  String get label => _label.tr;

  /// Warna teks badge.
  final Color color;
  final Color background;

  /// Warna titik di kalender.
  final Color dot;
}

/// Satu hari kehadiran anggota tim.
class ModelMemberDay {
  const ModelMemberDay({required this.date, required this.status, this.checkIn, this.checkOut, this.location, this.lateMinutes = 0, this.holidayName});

  final DateTime date;
  final MemberDayStatus status;

  /// "HH:mm"; null = tidak ada check-in.
  final String? checkIn;
  final String? checkOut;
  final String? location;
  final int lateMinutes;
  final String? holidayName;

  /// Satu item `days[]` dari GET /team_member_attendance. Null kalau tanggal atau status tidak dikenal.
  static ModelMemberDay? fromJson(Map<String, dynamic> j) {
    final date = DateTime.tryParse(asString(j['date']) ?? '');
    final status = MemberDayStatus.fromApi(asString(j['status']));
    if (date == null || status == null) return null;
    String? text(String k) => (asString(j[k]) ?? '').trim().isEmpty ? null : asString(j[k])!.trim();
    return ModelMemberDay(
      date: DateTime(date.year, date.month, date.day),
      status: status,
      checkIn: text('check_in'),
      checkOut: text('check_out'),
      location: text('location'),
      lateMinutes: asInt(j['late_minutes']) ?? 0,
      holidayName: text('holiday_name'),
    );
  }

  /// Lama kerja "8 h 22 m" kalau jam masuk dan keluar ada.
  String? get worked {
    final a = minutesOf(checkIn), b = minutesOf(checkOut);
    if (a == null || b == null || b <= a) return null;
    final m = b - a;
    return '${m ~/ 60} h ${m % 60} m';
  }
}

/// "08:21" → 501 menit; null kalau bukan jam.
int? minutesOf(String? hhmm) {
  final p = (hhmm ?? '').split(':');
  if (p.length < 2) return null;
  final h = int.tryParse(p[0]), m = int.tryParse(p[1].substring(0, p[1].length.clamp(0, 2)));
  return h == null || m == null ? null : h * 60 + m;
}

/// Kehadiran satu bulan: hari kerja yang sudah lewat (sampai [until]) dan hari libur.
class ModelMemberMonth {
  const ModelMemberMonth({required this.month, required this.days, this.until, required this.shiftStart, required this.shiftEnd});

  final DateTime month;

  /// Hari kerja dan hari libur, terbaru dulu. Akhir pekan tidak ada.
  final List<ModelMemberDay> days;

  /// Bulan berjalan: dihitung sampai hari ini ("so far"). Null = bulan sudah selesai.
  final DateTime? until;
  final String shiftStart;
  final String shiftEnd;

  /// `data` dari GET /team_member_attendance. Hari dengan status tak dikenal dilewati; urutan dibuat terbaru dulu.
  factory ModelMemberMonth.fromJson(Map<String, dynamic> j, DateTime requested) {
    final m = DateTime.tryParse('${asString(j['month']) ?? ''}-01') ?? requested;
    final shift = (j['shift'] as Map?)?.cast<String, dynamic>() ?? const {};
    final days = (j['days'] as List? ?? const []).whereType<Map>().map((d) => ModelMemberDay.fromJson(d.cast<String, dynamic>())).whereType<ModelMemberDay>().toList()
      ..sort((a, b) => b.date.compareTo(a.date));
    final until = DateTime.tryParse(asString(j['until']) ?? '');
    return ModelMemberMonth(
      month: DateTime(m.year, m.month),
      days: days,
      until: until == null ? null : DateTime(until.year, until.month, until.day),
      shiftStart: asString(shift['start']) ?? '08:00',
      shiftEnd: asString(shift['end']) ?? '17:00',
    );
  }

  int _count(MemberDayStatus s) => days.where((d) => d.status == s).length;
  int get onTime => _count(MemberDayStatus.onTime);
  int get late => _count(MemberDayStatus.late);
  int get leave => _count(MemberDayStatus.leave);
  int get absent => _count(MemberDayStatus.absent);
  int get attended => onTime + late;

  /// Hari kerja yang dihitung: masuk + tidak masuk. Cuti, dinas, dan libur tidak dihitung.
  int get workingDays => attended + absent;
  double get rate => workingDays == 0 ? 0 : attended / workingDays;

  /// Hari yang tampil di daftar detail (tanpa libur).
  List<ModelMemberDay> get listed => days.where((d) => d.status != MemberDayStatus.holiday).toList();

  String? get avgCheckIn {
    final ms = days.map((d) => minutesOf(d.checkIn)).whereType<int>().toList();
    if (ms.isEmpty) return null;
    final avg = (ms.reduce((a, b) => a + b) / ms.length).round();
    return '${(avg ~/ 60).toString().padLeft(2, '0')}:${(avg % 60).toString().padLeft(2, '0')}';
  }

  int get totalLateMinutes => days.fold(0, (a, d) => a + d.lateMinutes);

  /// Ganti satu hari dengan data asli dari /team_activity (jam yang sama dengan header). Null = hapus tanda hari itu.
  ModelMemberMonth withDay(DateTime date, ModelMemberDay? day) {
    final rest = days.where((d) => !DateUtils.isSameDay(d.date, date)).toList();
    final all = [...rest, if (day != null) day]..sort((a, b) => b.date.compareTo(a.date));
    return ModelMemberMonth(month: month, days: all, until: until, shiftStart: shiftStart, shiftEnd: shiftEnd);
  }
}

/// Ringkasan cuti dan klaim medical anggota tim (canvas MemberStatus).
class ModelMemberSummary {
  const ModelMemberSummary({
    required this.leaveQuota,
    required this.leaveTaken,
    required this.leavePending,
    this.nextLeave,
    this.leaveRemainder,
    required this.medicalLimit,
    required this.medicalUsed,
    required this.medicalClaims,
    required this.medicalPending,
  });

  final int leaveQuota;
  final int leaveTaken;
  final int leavePending;
  final DateTime? nextLeave;

  /// Sisa cuti dari server (`remainder`); null = dihitung dari kuota.
  final int? leaveRemainder;

  final int medicalLimit;
  final int medicalUsed;
  final int medicalClaims;
  final int medicalPending;

  int get leaveLeft => leaveRemainder ?? (leaveQuota - leaveTaken - leavePending).clamp(0, leaveQuota);

  /// `data` dari GET /team_member_summary.
  factory ModelMemberSummary.fromJson(Map<String, dynamic> j) {
    final l = (j['leave'] as Map?)?.cast<String, dynamic>() ?? const {};
    final m = (j['medical'] as Map?)?.cast<String, dynamic>() ?? const {};
    final limit = (asNum(m['total_plafon']) ?? 0).round();
    final spent = (asNum(m['total_biaya']) ?? 0).round();
    return ModelMemberSummary(
      leaveQuota: asInt(l['amount']) ?? 0,
      leaveTaken: asInt(l['used']) ?? 0,
      leavePending: asInt(l['pending']) ?? 0,
      leaveRemainder: asInt(l['remainder']),
      nextLeave: DateTime.tryParse(asString(l['next_leave']) ?? ''),
      medicalLimit: limit,
      medicalUsed: spent,
      medicalClaims: asInt(m['claims']) ?? 0,
      medicalPending: asInt(m['pending']) ?? 0,
    );
  }
}

/// Sumber data anggota tim. Belum ada API: [DummyMemberStatusApi] sampai endpoint siap,
/// lalu ganti `MemberStatusApi.instance`. Status hari ini (jam masuk/keluar, lokasi) sudah asli dari /team_activity.
abstract class MemberStatusApi {
  static MemberStatusApi instance = ApiMemberStatusApi();

  Future<ModelMemberSummary> summary(String nik, DateTime day);

  /// Kehadiran satu bulan; [until] = hari terakhir yang dihitung (bulan berjalan).
  Future<ModelMemberMonth> month(String nik, DateTime month, {DateTime? until});
}

/// Gagal memuat data anggota tim; [message] siap ditampilkan.
class MemberApiException implements Exception {
  const MemberApiException(this.message);
  final String message;

  @override
  String toString() => message;
}

/// GET /team_member_attendance dan GET /team_member_summary (spek: dokumen ESS MSS API Spec).
class ApiMemberStatusApi implements MemberStatusApi {
  static final _json = Options(contentType: 'application/json');

  @override
  Future<ModelMemberSummary> summary(String nik, DateTime day) async =>
      ModelMemberSummary.fromJson(await _get('/team_member_summary', {'nik': nik, 'year': '${day.year}'}));

  @override
  Future<ModelMemberMonth> month(String nik, DateTime month, {DateTime? until}) async {
    final data = await _get('/team_member_attendance', {
      'nik': nik,
      'month': DateFormat('yyyy-MM').format(month),
      if (until != null) 'date': DateFormat('yyyy-MM-dd').format(until),
    });
    return ModelMemberMonth.fromJson(data, month);
  }

  /// Amplop `{success|status, message, data}`; `data` harus object.
  Future<Map<String, dynamic>> _get(String path, Map<String, dynamic> query) async {
    try {
      final res = await ClientApi().dio.get(path, queryParameters: query, options: _json);
      return parseEnvelope(res.data);
    } on DioException catch (e) {
      throw MemberApiException(ClientApi.errorMessage(e));
    }
  }

  /// Dipisah supaya bisa diuji tanpa server.
  static Map<String, dynamic> parseEnvelope(dynamic body) {
    final dynamic r;
    try {
      r = body is String ? json.decode(body) : body;
    } catch (_) {
      throw MemberApiException('The server sent something the app cannot read'.tr);
    }
    if (r is! Map) throw MemberApiException('The server sent something the app cannot read'.tr);
    final ok = r['success'] ?? r['status'];
    if (ok != true) throw MemberApiException(asString(r['message'])?.trim().isNotEmpty == true ? asString(r['message'])! : 'Failed to load team member data'.tr);
    final data = r['data'];
    if (data is! Map) throw MemberApiException('The server sent no data'.tr);
    return data.cast<String, dynamic>();
  }
}

/// Data contoh untuk test dan demo. Angka berbeda per NIK supaya tiap orang terlihat beda.
class DummyMemberStatusApi implements MemberStatusApi {
  int _seed(String nik) => nik.codeUnits.fold<int>(0, (a, c) => a + c);

  @override
  Future<ModelMemberSummary> summary(String nik, DateTime day) async {
    final seed = _seed(nik);
    return ModelMemberSummary(
      leaveQuota: 12,
      leaveTaken: 2 + seed % 4,
      leavePending: seed % 2,
      nextLeave: seed % 2 == 1 ? DateTime(day.year, day.month, 19) : null,
      medicalLimit: 5000000,
      medicalUsed: 250000 * (1 + seed % 6),
      medicalClaims: 1 + seed % 4,
      medicalPending: seed % 2,
    );
  }

  @override
  Future<ModelMemberMonth> month(String nik, DateTime month, {DateTime? until}) async {
    final seed = _seed(nik);
    final last = until ?? DateTime(month.year, month.month + 1, 0);
    final office = seed % 2 == 0 ? 'Field office'.tr : 'Head office'.tr;
    final days = <ModelMemberDay>[];
    for (var d = DateTime(month.year, month.month, 1); !d.isAfter(last) && d.month == month.month; d = DateTime(d.year, d.month, d.day + 1)) {
      if (d.weekday > 5) continue;
      final k = seed + d.day * 7 + month.month;
      final today = until != null && DateUtils.isSameDay(d, until);
      final MemberDayStatus status;
      if (k % 29 == 0) {
        status = MemberDayStatus.holiday;
      } else if (!today && k % 19 == 0) {
        status = MemberDayStatus.absent;
      } else if (!today && k % 13 < 1) {
        status = MemberDayStatus.leave;
      } else {
        status = k % 4 == 0 ? MemberDayStatus.late : MemberDayStatus.onTime;
      }
      final present = status == MemberDayStatus.onTime || status == MemberDayStatus.late;
      final lateMin = status == MemberDayStatus.late ? 3 + k % 25 : 0;
      final inMin = status == MemberDayStatus.late ? 8 * 60 + lateMin : 7 * 60 + 40 + k % 19;
      days.add(ModelMemberDay(
        date: d,
        status: status,
        checkIn: present ? _hhmm(inMin) : null,
        checkOut: present && !today ? _hhmm(17 * 60 + k % 15) : null,
        location: present ? (k % 5 == 0 ? 'Head office'.tr : office) : null,
        lateMinutes: lateMin,
      ));
    }
    return ModelMemberMonth(month: DateTime(month.year, month.month), days: days.reversed.toList(), until: until, shiftStart: '08:00', shiftEnd: '17:00');
  }

  String _hhmm(int m) => '${(m ~/ 60).toString().padLeft(2, '0')}:${(m % 60).toString().padLeft(2, '0')}';
}
