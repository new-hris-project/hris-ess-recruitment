import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/face_card/model/model_face_card.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/offline_data/model/model_offline.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance_api.dart';

/// Hasil unduhan satu paket data.
class InformanceDownload {
  InformanceDownload({this.employees, this.programs, this.targets, this.entries, this.rows});

  final List<InfEmployee>? employees;
  final List<InfProgram>? programs;
  final List<InfTarget>? targets;
  final List<InfEntry>? entries;

  /// Baris mentah dari server per paket Face Card, disimpan supaya Face Card bisa dibangun ulang dari
  /// paket-paket terpisah dan unduhan berikutnya hanya meminta yang belum ada (Reload mati).
  final Map<SyncPart, List<Map>>? rows;
}

/// Semua panggilan server untuk fitur Informance.
///
/// Selalu API asli [ApiInformanceApi] (endpoint api-ess /sync/*). Tidak ada data contoh: yang tidak dikirim server dibiarkan kosong.
abstract class InformanceApi {
  static InformanceApi instance = ApiInformanceApi();

  /// Perkiraan ukuran tiap paket (Informance: POST /sync/getSyncDataSize). Lokasi = semua lokasi akses user.
  Future<Map<SyncPart, SyncSize>> sizes({required bool reload});

  /// Unduh satu paket (Informance: /sync/employee, /sync/job_history, /sync/pdr, /sync/pa, /sync/assesment,
  /// /sync/idp_new, /sync/talent_development_new, gambar).
  Future<InformanceDownload> download(SyncPart part, {required bool reload, void Function(double progress)? onProgress});

  /// Kirim satu perubahan dari HP. Null = berhasil, teks = ditolak server dengan alasan itu; exception = tidak ada sinyal.
  /// (Informance: /idp_actual, /idp_actual_review, /talent_development_actual, /talent_development_actual_review, /penilaian.)
  Future<String?> upload(PendingItem item, Map<String, dynamic>? payload);
}
