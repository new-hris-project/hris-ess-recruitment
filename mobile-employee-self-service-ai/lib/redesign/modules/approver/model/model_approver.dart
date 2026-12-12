import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';

/// Satu orang di alur approval (GET /approver).
class ModelApproverPerson {
  ModelApproverPerson({this.nik, this.name, this.position});

  final String? nik;
  final String? name;
  final String? position;

  factory ModelApproverPerson.fromJson(Map<String, dynamic> json) => ModelApproverPerson(
        nik: asString(json['nik']),
        name: (json['nama'] as String?)?.trim(),
        position: (json['jabatan'] as String?)?.trim(),
      );

  /// "EVAN CRISTIAN SEMBIRING (Corp Finance Asst. Manager)"
  String get label => [name ?? nik ?? '-', if ((position ?? '').isNotEmpty) '($position)'].join(' ');
}

/// Siapa yang akan memutuskan pengajuan karyawan (GET /approver).
class ModelApprover {
  ModelApprover({this.superiors = const [], this.unpaidLeaveApprover, this.unpaidLeaveApprovers = const []});

  /// Atasan (nik_superior_01 / _02): salah satu cukup untuk approve.
  final List<ModelApproverPerson> superiors;

  /// Penyetuju final cuti dengan hari potong gaji (yang pertama); null = belum di-setting.
  final ModelApproverPerson? unpaidLeaveApprover;

  /// Semua penyetuju final cuti potong gaji (hak di User Group HRIS + data scope); salah satu cukup.
  final List<ModelApproverPerson> unpaidLeaveApprovers;

  factory ModelApprover.fromJson(Map<String, dynamic> json) => ModelApprover(
        superiors: [
          for (final s in (json['superiors'] as List?) ?? const [])
            if (s is Map) ModelApproverPerson.fromJson(s.cast<String, dynamic>()),
        ],
        unpaidLeaveApprover: json['unpaid_leave_approver'] is Map
            ? ModelApproverPerson.fromJson((json['unpaid_leave_approver'] as Map).cast<String, dynamic>())
            : null,
        unpaidLeaveApprovers: [
          for (final s in (json['unpaid_leave_approvers'] as List?) ?? const [])
            if (s is Map) ModelApproverPerson.fromJson(s.cast<String, dynamic>()),
        ],
      );
}

/// Siapa yang sudah memutuskan pengajuan, dari kolom "*_by_name" di endpoint riwayat (cuti, izin, dinas, medical,
/// attendance, transport, hotel). Kolom yang tidak dikirim modul itu tetap null.
class ModelDecidedBy {
  ModelDecidedBy({
    this.approvedBy,
    this.approvedFinalBy,
    this.rejectedBy,
    this.approvedSuperiorBy,
    this.rejectedSuperiorBy,
    this.approvedHrdBy,
    this.rejectedHrdBy,
    this.bookingBy,
    this.issuedBy,
    this.cancelApprovedBy,
    this.cancelRejectedBy,
  });

  /// Cuti / izin: atasan yang menyetujui / menolak permintaan pembatalan.
  final String? cancelApprovedBy;
  final String? cancelRejectedBy;

  /// Atasan (cuti, izin, dinas).
  final String? approvedBy;

  /// Penyetuju final cuti potong gaji; sama dengan [approvedBy] bila tanpa potong gaji.
  final String? approvedFinalBy;
  final String? rejectedBy;

  /// Medical dan attendance: atasan lalu HR.
  final String? approvedSuperiorBy;
  final String? rejectedSuperiorBy;
  final String? approvedHrdBy;
  final String? rejectedHrdBy;

  /// Transport dan hotel: HR yang memesan dan menerbitkan tiket / voucher.
  final String? bookingBy;
  final String? issuedBy;

  factory ModelDecidedBy.fromJson(Map<String, dynamic> json) {
    String? name(String key) {
      final v = (json[key] as String?)?.trim();
      return v == null || v.isEmpty ? null : v;
    }

    return ModelDecidedBy(
      approvedBy: name('approved_by_name'),
      approvedFinalBy: name('approved_final_by_name'),
      rejectedBy: name('rejected_by_name'),
      approvedSuperiorBy: name('approved_superior_by_name'),
      rejectedSuperiorBy: name('rejected_superior_by_name'),
      approvedHrdBy: name('approved_hrd_by_name'),
      rejectedHrdBy: name('rejected_hrd_by_name'),
      bookingBy: name('booking_by_name'),
      issuedBy: name('issued_by_name'),
      cancelApprovedBy: name('cancel_approved_by_name'),
      cancelRejectedBy: name('cancel_rejected_by_name'),
    );
  }

  /// Baris kartu riwayat (EssRequestCard.rows): siapa yang approve (berurutan) dan reject. Kosong = belum diputuskan.
  List<(String, String?)> get rows {
    final leader = approvedBy ?? approvedSuperiorBy;
    final approved = [
      if (leader != null) leader,
      if (approvedFinalBy != null && approvedFinalBy != approvedBy) '@approvedFinalBy (unpaid leave)'.trWith({'approvedFinalBy': '$approvedFinalBy'}),
      if (approvedHrdBy != null) '@approvedHrdBy (HR)'.trWith({'approvedHrdBy': '$approvedHrdBy'}),
    ];
    final rejected = rejectedBy ?? rejectedSuperiorBy ?? (rejectedHrdBy == null ? null : '@rejectedHrdBy (HR)'.trWith({'rejectedHrdBy': '$rejectedHrdBy'}));
    return [
      if (approved.isNotEmpty) ('Approved by'.tr, approved.join(', then '.tr)),
      if (rejected != null) ('Rejected by'.tr, rejected),
      if (cancelApprovedBy != null) ('Cancellation'.tr, 'Approved by @cancelApprovedBy'.trWith({'cancelApprovedBy': '$cancelApprovedBy'})),
      if (cancelRejectedBy != null) ('Cancellation'.tr, 'Rejected by @cancelRejectedBy'.trWith({'cancelRejectedBy': '$cancelRejectedBy'})),
      if (bookingBy != null) ('Booked by'.tr, bookingBy),
      if (issuedBy != null) ('Issued by'.tr, issuedBy),
    ];
  }
}
