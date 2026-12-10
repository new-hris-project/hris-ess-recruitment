import 'package:get/get.dart' show Trans;
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/face_card/model/model_face_card.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/model/model_informance.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance_api.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance_online.dart';

class ModelJob {
  const ModelJob({required this.title, required this.place, required this.period});

  final String title;
  final String place;
  final String period;
}

/// Bagian My Info di luar data login: masa kerja, data pribadi, riwayat jabatan, pendidikan dan pengalaman.
class ModelMyInfoExtra {
  const ModelMyInfoExtra({
    required this.atLocation,
    required this.atJobLevel,
    required this.jobs,
    required this.education,
    this.birthDate,
    this.gender,
    this.personalEmail,
    this.employmentType,
  });

  final String atLocation;
  final String atJobLevel;
  final DateTime? birthDate;

  /// "L" / "P" dari server, ditampilkan Male / Female.
  final String? gender;
  final String? personalEmail;

  /// Kode tipe karyawan jabatan sekarang (mis. PMN), apa adanya dari server.
  final String? employmentType;
  final List<ModelJob> jobs;
  final List<ModelJob> education;
}

/// My Info dari api-ess: `GET face_card/{nik}` untuk NIK sendiri (Facecard HRIS: data pribadi, riwayat jabatan,
/// pengalaman, pendidikan; bukan database informance, pengguna 10-12-2026). Dirakit dengan InformanceMapper yang sama dengan Face Card. KPI belum ada (In development).
class MyInfoApi {
  static MyInfoApi instance = MyInfoApi();

  Future<ModelMyInfoExtra> extra(String nik) async {
    final api = InformanceOnlineApi.instance;
    final data = (await api.get('/face_card/$nik', const {}))['data'];
    final card = data is Map ? data : const {};
    final row = card['employee'] is Map ? card['employee'] as Map : const {};
    final rows = card['job_history'] is List ? card['job_history'] as List : const [];
    final e = api.cardOf(nik, {...card, 'employee': row}) ?? InformanceMapper().employees(employees: [{'nik': nik}]).first;

    String month(DateTime? d) => d == null ? '' : DateFormat('MMM y').format(d);
    String period(InfHistory h) => '${month(h.start)} – ${h.current ? 'now' : month(parseMonth(h.to))}';
    String years(InfHistory h) => [h.from, h.to].whereType<String>().where((s) => s.isNotEmpty).join(' – ');
    final (_, atLocation, _) = e.tenure();
    final gender = asString(row['jenis_kelamin']);

    return ModelMyInfoExtra(
      atLocation: e.jobs.isEmpty ? '-' : formatMonths(atLocation),
      atJobLevel: _atJobLevel(rows),
      birthDate: DateTime.tryParse(asString(row['tgl_lahir']) ?? ''),
      gender: switch (gender) { 'L' => 'Male'.tr, 'P' => 'Female'.tr, _ => gender },
      personalEmail: asString(row['email_pribadi']),
      employmentType: e.employmentType ?? e.currentJob?.status,
      jobs: [for (final h in e.jobs) ModelJob(title: h.title, place: [h.place, h.status].whereType<String>().join(' · '), period: period(h))],
      education: [
        for (final h in e.education) ModelJob(title: h.title, place: h.place ?? '', period: years(h)),
        for (final h in e.experience) ModelJob(title: h.title, place: h.place ?? '', period: years(h)),
      ],
    );
  }

  /// Masa di tingkat jabatan sekarang: periode berurutan (terbaru dulu) dengan `kode_tingkat_jabatan` yang sama.
  static String _atJobLevel(List rows) {
    final sorted = [...rows.whereType<Map>()]..sort((a, b) => (asString(b['tgl_awal']) ?? '').compareTo(asString(a['tgl_awal']) ?? ''));
    if (sorted.isEmpty) return '-';
    final level = asString(sorted.first['kode_tingkat_jabatan']);
    DateTime? since;
    for (final r in sorted) {
      if (asString(r['kode_tingkat_jabatan']) != level) break;
      since = DateTime.tryParse(asString(r['tgl_awal']) ?? '') ?? since;
    }
    return since == null ? '-' : formatMonths(monthsBetween(since, DateTime.now()));
  }
}
