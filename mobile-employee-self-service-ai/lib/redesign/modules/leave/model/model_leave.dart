import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/model/model_approver.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

/// Permintaan cuti/izin. Disalin dan dirapikan dari lib/ess_new/leave/model/model_leave.dart.
class ModelLeave {
  ModelLeave({
    this.id,
    this.reason,
    this.dates = const [],
    this.startTime,
    this.endTime,
    this.idActivity,
    this.type,
    this.activityName,
    this.status,
    this.borrowedDays = 0,
    this.unpaidDays = 0,
    this.image = const [],
    this.rejectedReason,
    this.canceledReason,
    this.cancelRequestReason,
    this.cancelRejectedReason,
    this.createdAt,
    ModelDecidedBy? decidedBy,
  }) : decidedBy = decidedBy ?? ModelDecidedBy();

  final String? id;
  final String? reason;

  /// Siapa yang approve / reject (atasan, penyetuju final potong gaji).
  final ModelDecidedBy decidedBy;

  /// Hari yang diambil, "yyyy-MM-dd" (tidak harus berurutan).
  final List<String> dates;
  final String? startTime;
  final String? endTime;
  final String? idActivity;

  /// "cuti" / "izin": tabel asal pengajuan (id cuti dan izin bisa sama angkanya), dikirim balik saat cancel.
  final String? type;
  final String? activityName;
  final String? status;

  /// Hari pinjam cuti (hutang, dipotong dari jatah tahun berikutnya) dan hari potong gaji di pengajuan ini.
  final int borrowedDays;
  final int unpaidDays;

  /// Saat kirim: foto base64. Saat dibaca: path file di server.
  final List<String> image;
  final String? rejectedReason;
  final String? canceledReason;

  /// Permintaan pembatalan cuti yang sudah di-approve: alasan karyawan, dan alasan atasan bila ditolak.
  final String? cancelRequestReason;
  final String? cancelRejectedReason;
  final String? createdAt;

  factory ModelLeave.fromJson(Map<String, dynamic> json) => ModelLeave(
        id: asString(json['id']),
        reason: json['reason'],
        dates: (json['date'] as List?)?.map((e) => e.toString()).toList() ?? const [],
        startTime: json['start_time'],
        endTime: json['end_time'],
        idActivity: asString(json['kode_activity'] ?? json['activity_id']),
        type: json['type'],
        activityName: json['activity_name'],
        status: json['status'],
        borrowedDays: asInt(json['borrowed_days']) ?? 0,
        unpaidDays: asInt(json['unpaid_days']) ?? 0,
        image: (json['image'] as List?)?.map((e) => e.toString()).toList() ?? const [],
        rejectedReason: json['rejected_reason'],
        canceledReason: json['canceled_reason'],
        cancelRequestReason: json['cancel_request_reason'],
        cancelRejectedReason: json['cancel_rejected_reason'],
        createdAt: json['created_at'],
        decidedBy: ModelDecidedBy.fromJson(json),
      );

  /// Body POST /create_leave (sama dengan aplikasi lama).
  Map<String, dynamic> toJson() => {
        'reason': reason,
        'date': dates,
        'start_time': startTime,
        'end_time': endTime,
        'kode_activity': idActivity,
        'image': image,
      };

  AppStatus get appStatus => AppStatus.fromApi(status);

  List<DateTime> get sortedDates => (dates.map(DateTime.tryParse).whereType<DateTime>().toList())..sort();

  /// Sudah di-approve dan belum dimulai: pembatalan harus disetujui atasan. Tidak untuk cuti potong gaji yang sudah
  /// approval final (gaji mungkin sudah dipotong). Pending dibatalkan langsung ([AppStatus.isCancelable]).
  bool get canRequestCancel {
    final s = appStatus;
    if (s != AppStatus.approved && s != AppStatus.approvedLeader) return false;
    if (s == AppStatus.approved && unpaidDays > 0) return false;
    final first = sortedDates.firstOrNull;
    final now = DateTime.now();
    return first != null && first.isAfter(DateTime(now.year, now.month, now.day));
  }

  bool get isHourly => (startTime ?? '').isNotEmpty && (endTime ?? '').isNotEmpty;
}

/// Jenis cuti/izin dari GET /leave_type.
class ModelLeaveType {
  ModelLeaveType({this.id, this.name, this.category, this.maxDay, this.gender, this.isMarried, this.isPlafonCuti, this.isIzinTime, this.maxPinjamCuti, this.isAttachment, this.isUnpaid = false, this.canUnpaidLeave = true, this.superiorMissing = false, this.daysAhead});

  final String? id;
  final String? name;
  final String? category;
  final int? maxDay;
  final String? gender;
  final String? isMarried;
  final String? isPlafonCuti;
  final String? isIzinTime;
  final int? maxPinjamCuti;

  /// mst_activity.is_attachment: '1' = lampiran wajib. null = server belum mengirim kolom ini.
  final String? isAttachment;

  /// Jenis "Cuti Potong Gaji" (is_cuti_tidak_dibayar).
  final bool isUnpaid;

  /// false = penyetuju cuti potong gaji belum di-setting untuk perusahaan/lokasi karyawan: potong gaji tidak boleh,
  /// karyawan diminta menghubungi HR.
  final bool canUnpaidLeave;

  /// true = atasan karyawan belum diisi di HRIS: cuti dan izin tidak bisa diajukan, karyawan diminta menghubungi HRD.
  final bool superiorMissing;

  /// Hari ke depan yang boleh dipilih (days_ahead): lebih dari 30 untuk cuti panjang (haji, melahirkan). null = server lama.
  final int? daysAhead;

  factory ModelLeaveType.fromJson(Map<String, dynamic> json) => ModelLeaveType(
        id: asString(json['kode'] ?? json['id']),
        name: (json['nama'] as String?)?.trim(),
        category: json['kategori'],
        maxDay: asInt(json['max_day']),
        gender: json['jekel'],
        isMarried: asString(json['is_married']),
        isPlafonCuti: asString(json['is_plafon_cuti']),
        isIzinTime: asString(json['is_izin_time']),
        maxPinjamCuti: asInt(json['max_cuti_pinjam']),
        isAttachment: asString(json['is_attachment']),
        isUnpaid: asString(json['is_cuti_tidak_dibayar']) == '1',
        canUnpaidLeave: json['can_unpaid_leave'] != false,
        superiorMissing: json['superior_missing'] == true,
        daysAhead: asInt(json['days_ahead']),
      );

  /// Izin per jam: isi jam mulai dan selesai.
  bool get needTime => isIzinTime == '1';

  /// Memotong saldo cuti tahunan (cek pinjam cuti / potong gaji).
  bool get usesAnnualBalance => isPlafonCuti == '1';

  /// Lampiran wajib bila is_attachment = 1. Tanpa kolom itu: aturan lama, hanya Sakit.
  bool get needsAttachment => isAttachment == null ? (name ?? '').toLowerCase() == 'sakit' : isAttachment == '1';
}

/// Hari libur dari GET /get_holiday.
class ModelHoliday {
  ModelHoliday({this.id, this.date, this.description});

  final String? id;
  final DateTime? date;
  final String? description;

  factory ModelHoliday.fromJson(Map<String, dynamic> json) => ModelHoliday(
        id: asString(json['id']),
        date: DateTime.tryParse(json['date']?.toString() ?? ''),
        description: (json['deskripsi'] as String?)?.trim(),
      );
}
