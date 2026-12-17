import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/format.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';

/// Jenis permintaan di approval MSS ("cuti", "izin", "dinas", "medical", "attendance" dari API).
enum ApprovalKind {
  leave('Leave', Icons.event_outlined, appBlue, appBlueSoft),
  permission('Permission', Icons.schedule_outlined, appWarning, appWarningSoft),
  trip('Trip', Icons.flight_takeoff_rounded, appPurple, appPurpleSoft),
  medical('Medical', Icons.medical_services_outlined, appDanger, appDangerSoft),
  attendance('Attendance', Icons.fingerprint_rounded, appGreen, appGreenSoft);

  const ApprovalKind(this._label, this.icon, this.color, this.background);
  final String _label;
  String get label => _label.tr;
  final IconData icon;
  final Color color;
  final Color background;

  /// Aplikasi lama: tipe tak dikenal dianggap medical.
  static ApprovalKind fromApi(String? t) => switch ((t ?? '').toLowerCase()) {
        'cuti' => leave,
        'izin' => permission,
        // "dinas_request" = business trip baru (dinas_request/*), "dinas" = trip lama,
        // "dinas_cancellation" = permintaan membatalkan trip baru, "dinas_reschedule" = reschedule tiket issued.
        'dinas' || 'dinas_request' || 'dinas_cancellation' || 'dinas_reschedule' => trip,
        'attendance' => attendance,
        _ => medical,
      };
}

/// Satu permintaan yang menunggu persetujuan, atau satu aktivitas tim (GET /get_trn_approval).
/// Disalin dari Approval / RecentActivity di lib/ess_new/mms/model/model_approval.dart.
class ModelApprovalItem {
  ModelApprovalItem({
    this.id,
    this.requestDate,
    this.nik,
    this.nama,
    this.activityId,
    this.activityName,
    this.startDate,
    this.endDate,
    this.deskripsi,
    this.startTime,
    this.shift,
    this.lateMinutes = 0,
    this.earlyMinutes = 0,
    this.endTime,
    this.purpose,
    this.departureCity = const [],
    this.arrivalCity = const [],
    this.namaKeluarga,
    this.claimType,
    this.claimAmount,
    this.diagnosa,
    this.hari,
    this.actualBiayaKamar,
    this.image = const [],
    this.type,
    this.updatedAt,
    this.photoPath,
    this.finalStage = false,
    this.cancelStage = false,
    this.cancelReason,
    this.revision = 1,
    this.requestedBy,
    this.requesterName,
    this.idDinas,
    this.requestReason,
    this.idRound,
    this.rescheduleItem,
    this.rescheduleFrom,
    this.rescheduleTo,
  });

  /// Business trip baru: disetujui / ditolak lewat PATCH dinas_request/approve|reject, bukan trn_approved.
  bool get isDinasRequest => type == 'dinas_request';

  /// Permintaan membatalkan trip. [id] adalah id permintaan, bukan id trip; trip ada di [idDinas].
  bool get isDinasCancellation => type == 'dinas_cancellation';

  /// Reschedule tiket issued. Tidak ikut GET /get_trn_approval, datang dari GET /dinas_request/reschedule/approvals.
  bool get isDinasReschedule => type == 'dinas_reschedule';

  /// Id trip untuk membuka detail. Null untuk trip lama dan jenis lain.
  String? get tripId => isDinasCancellation || isDinasReschedule ? idDinas : (isDinasRequest ? id : null);

  /// Label jenis permintaan trip di kartu. Null untuk trip lama dan jenis lain.
  String? get requestLabel => isDinasReschedule ? 'Reschedule'.tr : (isDinasCancellation ? 'Cancellation'.tr : (isDinasRequest ? 'New trip'.tr : null));

  /// NIK pembuat trip. Pada trip Employee berbeda dari [nik], yaitu karyawan yang berangkat.
  final String? requestedBy;

  /// Nama pembuat trip. Server hanya mengirim NIK, jadi controller mengisinya dari detail trip.
  String? requesterName;

  /// Trip ini dibuat orang lain untuk karyawan [nama].
  bool get byOtherRequester => (isDinasRequest || isDinasCancellation) && (requestedBy ?? '').isNotEmpty && requestedBy != nik;

  final int? idRound;

  /// Transport atau hotel yang di-reschedule, dan tanggal lama / barunya.
  final String? rescheduleItem;
  final String? rescheduleFrom;
  final String? rescheduleTo;

  final String? idDinas;

  /// Alasan yang ditulis pemohon pembatalan.
  final String? requestReason;

  /// Business trip baru: >1 = pemohon mengubah trip setelah disetujui, jadi perlu disetujui lagi.
  final int revision;

  /// Cuti / izin yang sudah di-approve dan diminta batal oleh karyawan (`approval_stage` = cancel):
  /// approve = cuti dibatalkan dan saldo kembali, reject = cuti tetap berlaku.
  final bool cancelStage;
  final String? cancelReason;

  final String? id;
  final String? requestDate;
  final String? nik;
  final String? nama;
  final String? activityId;
  final String? activityName;
  final String? startDate;
  final String? endDate;
  final String? deskripsi;
  final String? startTime;

  /// Koreksi absen: shift hari itu, dan terlambat / pulang awal jam yang diajukan terhadapnya.
  final String? shift;
  final int lateMinutes;
  final int earlyMinutes;
  final String? endTime;
  final String? purpose;
  final List<String> departureCity;
  final List<String> arrivalCity;
  final String? namaKeluarga;
  final String? claimType;
  final num? claimAmount;
  final String? diagnosa;

  /// Rawat inap: lama rawat (hari) dan biaya kamar per hari.
  final int? hari;
  final num? actualBiayaKamar;
  final List<String> image;
  final String? type;
  final String? updatedAt;
  /// When the employee sent it: team activity shows and orders by this, not by updated_at, which an approval or a
  /// rejection moves (a rejected request read as a new one, QA 11-12-2026).
  String? get sentAt => requestDate ?? updatedAt;
  final String? photoPath;

  /// Cuti dengan potong gaji yang sudah disetujui atasan, menunggu saya sebagai penyetuju potong gaji
  /// (`approval_stage` = final).
  final bool finalStage;

  factory ModelApprovalItem.fromJson(Map<String, dynamic> json) => ModelApprovalItem(
        id: asString(json['id']),
        requestDate: _requestDate(json),
        nik: asString(json['nik']),
        nama: json['nama'],
        activityId: asString(json['kode_activity'] ?? json['activity_id']),
        activityName: json['activity_name'],
        startDate: json['start_date'],
        endDate: json['end_date'],
        deskripsi: json['deskripsi'],
        startTime: json['start_time'],
        shift: json['shift'],
        lateMinutes: asInt(json['late_minutes']) ?? 0,
        earlyMinutes: asInt(json['early_minutes']) ?? 0,
        endTime: json['end_time'],
        purpose: json['purpose'],
        departureCity: _cities(json['departure_city']),
        arrivalCity: _cities(json['arrival_city']),
        namaKeluarga: json['nama_keluarga'],
        claimType: json['claim_type'],
        claimAmount: asNum(json['claim_amount']),
        diagnosa: json['diagnosa'],
        hari: int.tryParse('${json['hari'] ?? ''}'),
        actualBiayaKamar: num.tryParse('${json['actual_biaya_kamar'] ?? ''}'),
        image: (json['image'] as List?)?.map((e) => e.toString()).toList() ?? const [],
        type: json['type'],
        updatedAt: json['updated_at'],
        photoPath: json['employee_photo'],
        finalStage: json['approval_stage'] == 'final',
        cancelStage: json['approval_stage'] == 'cancel',
        cancelReason: json['cancel_reason'],
        revision: asInt(json['revision']) ?? 1,
        requestedBy: asString(json['requested_by']),
        idDinas: asString(json['id_dinas']),
        requestReason: asString(json['reason']),
      );

  /// Baris GET /dinas_request/reschedule/approvals. Server hanya mengirim kode, jadi nama dan rute dari detail trip.
  /// [tripId] null = trip tidak bisa dibuka approver ini.
  factory ModelApprovalItem.fromReschedule(Map<String, dynamic> j, {String? nama, String? tripId, String? item, List<String> from = const [], List<String> to = const []}) {
    final hotel = j['item_type'] == 'hotel';
    final old = j['original_values'] is Map ? j['original_values'] as Map : const {};
    final fresh = j['requested_values'] is Map ? j['requested_values'] as Map : const {};
    return ModelApprovalItem(
      id: asString(j['id']),
      type: 'dinas_reschedule',
      requestDate: asString(j['created_at']),
      nik: asString(j['created_by']),
      nama: nama ?? asString(j['created_by']),
      idDinas: tripId,
      idRound: asInt(j['id_round']),
      requestReason: asString(j['reason']),
      departureCity: from,
      arrivalCity: to,
      rescheduleItem: item ?? (hotel ? 'Hotel' : 'Transport'),
      rescheduleFrom: _rescheduleDates(old, hotel),
      rescheduleTo: _rescheduleDates(fresh, hotel),
    );
  }

  static String _rescheduleDates(Map v, bool hotel) {
    if (hotel) return Format.dateRange(asString(v['check_in']), asString(v['check_out']));
    String at(String s) => '${Format.dayMonth(s)}${s.length >= 16 ? ' ${s.substring(11, 16)}' : ''}';
    final go = asString(v['departure_at']) ?? '', back = asString(v['return_at']) ?? '';
    return [if (go.isNotEmpty) at(go), if (back.isNotEmpty) 'return ${at(back)}'].join(' · ');
  }

  /// Baris pembatalan membawa request_date milik trip. Tanggal permintaannya ada di timeline.
  static String? _requestDate(Map<String, dynamic> json) {
    if (json['type'] == 'dinas_cancellation') {
      for (final t in (json['timeline'] as List? ?? const []).whereType<Map>()) {
        if (t['step'] == 'cancellation_requested' && t['at'] != null) return asString(t['at']);
      }
    }
    return json['request_date'];
  }

  /// API mengirim kota sebagai list (["Jakarta"]) atau teks ("Jakarta").
  static List<String> _cities(dynamic v) {
    if (v == null) return const [];
    if (v is List) return v.map((e) => e.toString()).where((e) => e.isNotEmpty).toList();
    final s = v.toString();
    return s.isEmpty ? const [] : [s];
  }

  ApprovalKind get kind => ApprovalKind.fromApi(type);

  /// "Jakarta → Medan" dari daftar kota tiap leg.
  String? get route {
    if (departureCity.isEmpty && arrivalCity.isEmpty) return null;
    return [departureCity.isEmpty ? '-' : departureCity.first, ...arrivalCity].join(' → ');
  }
}

/// Satu anggota tim di status harian (GET /team_activity).
class ModelTeamMember {
  ModelTeamMember({this.nik, this.name, this.position, this.department, this.city, this.photoPath, this.checkIn, this.checkOut, this.status});

  final String? nik;
  final String? name;
  final String? position;
  final String? department;
  final String? city;
  final String? photoPath;
  final String? checkIn;
  final String? checkOut;
  final String? status;

  factory ModelTeamMember.fromJson(Map<String, dynamic> json) => ModelTeamMember(
        nik: asString(json['nik']),
        name: json['nama_lengkap'],
        position: json['jabatan'],
        department: json['departemen'],
        city: json['kota'],
        photoPath: json['file_path'],
        checkIn: json['check_in'],
        checkOut: json['check_out'],
        status: json['status'],
      );

  TeamState get state => TeamState.fromApi(status);
}

/// Status kehadiran tim hari itu ("present", "leave", "trip", "late", "absent", "none" = libur).
enum TeamState {
  present('Present', appSuccess, appSuccessSoft),
  late('Late', appWarning, appWarningSoft),
  leave('Leave', appBlue, appBlueSoft),
  trip('Trip', appPurple, appPurpleSoft),
  absent('Absent', appDanger, appDangerSoft),
  // api-ess mengirim "None" hanya untuk hari tanpa jadwal kerja atau hari libur (hari kerja tanpa absen = "Absent").
  none('Day off', appTextMuted, appSurfaceMuted);

  const TeamState(this._label, this.color, this.background);
  final String _label;
  String get label => _label.tr;
  final Color color;
  final Color background;

  static TeamState fromApi(String? s) => switch ((s ?? '').toLowerCase()) {
        'present' => present,
        'late' => late,
        'leave' => leave,
        'trip' => trip,
        'absent' => absent,
        _ => none,
      };
}

/// GET /team_activity?date=…: anggota tim, jumlah per status, dan insight.
class ModelTeamDay {
  ModelTeamDay({this.members = const [], this.counts = const {}, this.insights = const []});

  final List<ModelTeamMember> members;
  final Map<TeamState, int> counts;
  final List<String> insights;

  factory ModelTeamDay.fromJson(Map<String, dynamic> json) {
    final c = (json['dashboard_count'] as Map?)?.cast<String, dynamic>() ?? {};
    return ModelTeamDay(
      members: (json['team_status'] as List? ?? []).map((v) => ModelTeamMember.fromJson(v)).toList(),
      counts: {
        TeamState.present: asInt(c['present']) ?? 0,
        TeamState.leave: asInt(c['leave']) ?? 0,
        TeamState.trip: asInt(c['trip']) ?? 0,
        TeamState.late: asInt(c['late']) ?? 0,
        TeamState.absent: asInt(c['absent']) ?? 0,
        TeamState.none: asInt(c['none']) ?? 0,
      },
      insights: (json['insight'] as List?)?.map((e) => e.toString()).toList() ?? const [],
    );
  }
}

/// "3 days · Rp 1.000.000 / day" untuk klaim rawat inap, null bila tidak ada lama rawat.
String? medicalStayOf(ModelApprovalItem a) {
  final h = a.hari;
  if (h == null) return null;
  return '${h == 1 ? '1 day'.tr : '@days days'.trWith({'days': '$h'})}${a.actualBiayaKamar == null ? '' : ' · ${'@value / day'.trWith({'value': Format.rupiah(a.actualBiayaKamar)})}'}';
}
