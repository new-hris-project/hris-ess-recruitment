import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';

/// Status permintaan di semua modul. Label dan warnanya sama di mana pun (board "Feedback states").
/// Teks selalu menyebut statusnya, jadi tidak bergantung pada warna saja.
enum AppStatus {
  pending('Pending', appWarning, appWarningSoft),
  approved('Approved', appSuccess, appSuccessSoft),

  /// Cuti dengan potong gaji: atasan sudah approve, menunggu penyetuju potong gaji ("Approved Leader").
  approvedLeader('Waiting final approval', appWarning, appWarningSoft),
  approvedHr('Approved HR', appSuccess, appSuccessSoft),

  /// Cuti/izin yang sudah disetujui dan sedang atau sudah dipakai (tanggal pertama <= hari ini). Tidak bisa dibatalkan.
  realized('Realized', appBlue, appBlueSoft),
  rejected('Rejected', appDanger, appDangerSoft),
  rejectedHr('Rejected HR', appDanger, appDangerSoft),
  canceled('Canceled', appTextMuted, appSurfaceMuted),

  /// Business trip yang sudah ditutup (Close Trip sesudah realisasi). Server: "Closed" (dashboard, activity) atau "Finished" (daftar trip).
  closed('Closed', appBlue, appBlueSoft),

  /// Cuti / izin yang sudah di-approve, karyawan meminta pembatalan; menunggu atasan (masih berlaku sampai disetujui).
  cancelRequested('Cancel requested', appWarning, appWarningSoft),
  booked('Booked', appBlue, appBlueSoft),
  confirmed('Confirmed', appBlue, appBlueSoft),
  issued('Issued', appSuccess, appSuccessSoft),
  present('Present', appSuccess, appSuccessSoft),
  late('Late', appWarning, appWarningSoft),
  absent('Absent', appDanger, appDangerSoft),
  waitingUpload('Waiting to upload', appWarning, appWarningSoft),
  uploadFailed('Upload failed', appDanger, appDangerSoft),
  unknown('Unknown', appTextMuted, appSurfaceMuted);

  const AppStatus(this._label, this.color, this.background);

  final String _label;
  String get label => _label.tr;
  final Color color;
  final Color background;

  /// Ubah status dari API ke AppStatus. Server memakai banyak variasi ("Pending", "approved by hr",
  /// "approved_hr", "Reject HR", "Terlambat"), jadi dicocokkan per kata kunci seperti aplikasi lama
  /// (model_activity.dart). Status HR dicek lebih dulu.
  static AppStatus fromApi(String? value) {
    final v = (value ?? '').toLowerCase().replaceAll(RegExp(r'[\s_-]'), '');
    if (v.isEmpty) return unknown;
    bool has(String k) => v.contains(k);
    if (has('realiz')) return realized;
    if (has('approve') && has('hr')) return approvedHr;
    if (has('reject') && has('hr')) return rejectedHr;
    if (has('cancel') && has('request')) return cancelRequested;
    if (has('cancel')) return canceled;
    if (has('reject')) return rejected;
    if (has('approve') && has('leader')) return approvedLeader;
    if (has('approve')) return approved;
    if (has('pending') || has('waiting')) return pending;
    if (has('booked')) return booked;
    if (has('confirm')) return confirmed;
    if (has('issued')) return issued;
    if (has('closed') || v == 'finished') return closed;
    if (has('terlambat') || has('late')) return late;
    if (has('mangkir') || has('absent')) return absent;
    if (has('hadir') || has('present')) return present;
    return unknown;
  }

  /// Masih bisa dibatalkan pemohon (aplikasi lama: hanya saat pending).
  bool get isCancelable => this == pending;
}

/// Jenis dialog konfirmasi: menentukan ikon dan warna tombol utama.
enum ConfirmType { info, warning, danger, success }
