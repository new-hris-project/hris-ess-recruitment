import 'package:get/get.dart' show Trans;
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';

/// Status persetujuan screening (`status` dari API).
enum ScreeningReviewStatus {
  pending('pending'),
  approved('approved'),
  rejected('rejected'),
  cancelled('cancelled');

  const ScreeningReviewStatus(this.api);

  final String api;

  static ScreeningReviewStatus of(dynamic value) => ScreeningReviewStatus.values.firstWhere((s) => s.api == value, orElse: () => ScreeningReviewStatus.pending);
}

/// Satu kandidat yang CV-nya dikirim HR ke user PTK (pembuat PTK + approver) setelah lolos screening HR.
/// Approve approval 2 (approver teratas PTK) final; approve approval 1 hanya dicatat; reject dari level mana pun final
/// (`GET /screening_review`). Spek: api-portal-recruitment docs/superpowers/specs/2026-11-04-screening-user-approval-design.md
/// dan 2026-11-21-screening-approval-levels-design.md.
class ModelScreeningReview {
  const ModelScreeningReview({
    required this.id,
    required this.status,
    this.candidateCode,
    required this.candidateName,
    this.ptkCode,
    this.position,
    this.department,
    this.location,
    this.sentAt,
    this.iAmRequester = false,
    this.level,
    this.label,
    this.myDecision,
    this.myDecidedAt,
    this.waitState,
    this.canDecide = false,
    this.decidedByName,
    this.decidedAt,
  });

  final int id;
  final ScreeningReviewStatus status;
  final String? candidateCode;
  final String candidateName;
  final String? ptkCode;
  final String? position;
  final String? department;
  final String? location;
  final DateTime? sentAt;

  /// Saya pembuat PTK-nya (bukan approver).
  final bool iAmRequester;

  /// Level saya: 2 = approver teratas PTK (approve saya final), 1 = user lain (approve saya hanya dicatat).
  final int? level;

  /// "Approval 1" | "Approval 2" dari API.
  final String? label;

  /// Keputusan saya sendiri (`my_keputusan`): approved | rejected | null.
  final String? myDecision;

  /// Kapan saya memutuskan (`my_diputuskan_at`).
  final DateTime? myDecidedAt;

  /// Kenapa baris pending tanpa tombol (`wait_state`): `decided_by_me` | `candidate_closed` | null.
  final String? waitState;

  /// Masih menunggu, kandidat masih dalam proses dan saya belum memutuskan: tombol Approve / Reject tampil.
  final bool canDecide;
  final String? decidedByName;
  final DateTime? decidedAt;

  bool get pending => status == ScreeningReviewStatus.pending;

  bool get isFinalApprover => level == 2;

  String get levelLabel => label ?? 'Approval ${level ?? 1}';

  /// Approval 1 sudah approve, approval 2 belum: tetap di Pending, tanpa tombol.
  /// Dari `wait_state`; API lama tanpa field itu dikira dari `my_keputusan`.
  bool get decidedByMe => waitState != null ? waitState == 'decided_by_me' : pending && !canDecide && myDecision == 'approved';

  bool get candidateClosed => waitState == 'candidate_closed';

  factory ModelScreeningReview.fromJson(Map json) => ModelScreeningReview(
        id: asInt(json['id']) ?? 0,
        status: ScreeningReviewStatus.of(json['status']),
        candidateCode: asString(json['kode_candidate']),
        candidateName: asString(json['nama_kandidat']) ?? '-',
        ptkCode: asString(json['kode_talent_request']),
        position: asString(json['posisi']),
        department: asString(json['department']),
        location: asString(json['lokasi']),
        sentAt: _date(json['sent_at']),
        iAmRequester: json['peran'] == 'requester',
        level: asInt(json['level']),
        label: asString(json['label']),
        myDecision: asString(json['my_keputusan']),
        myDecidedAt: _date(json['my_diputuskan_at']),
        waitState: asString(json['wait_state']),
        canDecide: json['can_decide'] == true,
        decidedByName: asString(json['diputuskan_by_nama']),
        decidedAt: _date(json['diputuskan_at']),
      );
}

/// Satu user yang dikirimi CV, dengan level approval dan keputusannya sendiri.
class ScreeningReviewUser {
  const ScreeningReviewUser({required this.nik, this.name, this.requester = false, this.level = 1, this.levelName, this.decision, this.decidedAt});

  final String nik;
  final String? name;
  final bool requester;
  final int level;

  /// "Approval 1" | "Approval 2" dari API.
  final String? levelName;

  /// approved | rejected | null.
  final String? decision;
  final DateTime? decidedAt;

  String get label => name ?? 'NIK $nik';
  String get levelLabel => levelName ?? 'Approval $level';
}

/// Satu pengalaman kerja kandidat.
class CandidateJob {
  const CandidateJob({this.company, this.position, this.location, this.start, this.end, this.duties});

  final String? company;
  final String? position;
  final String? location;

  /// `YYYY-MM`.
  final String? start;
  final String? end;
  final String? duties;
}

/// Detail satu persetujuan (`GET /screening_review/{id}`): ringkasan kandidat untuk diputuskan.
class ModelScreeningReviewDetail {
  const ModelScreeningReviewDetail({
    required this.item,
    this.users = const [],
    this.sentByName,
    this.reason,
    this.gender,
    this.age,
    this.domicile,
    this.phone,
    this.email,
    this.birthDate,
    this.lastEducation,
    this.positionExperience,
    this.lastCompany,
    this.freshGraduate = false,
    this.yearsExperience,
    this.hasCv = false,
    this.educationLevel,
    this.institution,
    this.major,
    this.faculty,
    this.gpa,
    this.yearStart,
    this.yearEnd,
    this.jobs = const [],
    this.currentSalary,
    this.expectedSalary,
  });

  final ModelScreeningReview item;
  final List<ScreeningReviewUser> users;
  final String? sentByName;

  /// Alasan reject (hanya HR dan user PTK yang melihat).
  final String? reason;

  final String? gender;
  final int? age;
  final String? domicile;

  /// Isian profile form kandidat (api-portal-recruitment `candidate`, sejak 2026-11-24). Kosong = tidak diisi atau
  /// kandidat dari HR (tanpa lamaran), dan barisnya tidak tampil.
  final String? phone;
  final String? email;
  final DateTime? birthDate;

  /// Pendidikan terakhir: SMA/SMK, D3, D4, S1, S2, S3.
  final String? lastEducation;

  /// Posisi pengalaman kerja (teks bebas kandidat).
  final String? positionExperience;
  final String? lastCompany;
  final bool freshGraduate;
  final num? yearsExperience;
  final bool hasCv;

  final String? educationLevel;
  final String? institution;
  final String? major;
  final String? faculty;
  final num? gpa;
  final String? yearStart;
  final String? yearEnd;

  final List<CandidateJob> jobs;
  final num? currentSalary;
  final num? expectedSalary;

  factory ModelScreeningReviewDetail.fromJson(Map json) {
    final review = json['review'] is Map ? json['review'] as Map : const {};
    final c = json['candidate'] is Map ? json['candidate'] as Map : const {};
    final e = json['pendidikan'] is Map ? json['pendidikan'] as Map : const {};
    final pay = json['gaji'] is Map ? json['gaji'] as Map : const {};
    return ModelScreeningReviewDetail(
      item: ModelScreeningReview.fromJson(json),
      users: [
        for (final u in review['users'] is List ? review['users'] as List : const [])
          if (u is Map)
            ScreeningReviewUser(
              nik: asString(u['nik']) ?? '',
              name: asString(u['nama']),
              requester: u['peran'] == 'requester',
              level: asInt(u['level']) ?? 1,
              levelName: asString(u['label']),
              decision: asString(u['keputusan']),
              decidedAt: _date(u['diputuskan_at']),
            ),
      ],
      sentByName: asString(review['sent_by_nama']),
      reason: asString(review['alasan']),
      gender: switch (c['jenis_kelamin']) { 'L' => 'Male'.tr, 'P' => 'Female'.tr, _ => null },
      age: asInt(c['usia']),
      domicile: asString(c['domisili']),
      phone: asString(c['no_hp']),
      email: asString(c['email']),
      birthDate: DateTime.tryParse(asString(c['tanggal_lahir']) ?? ''),
      lastEducation: asString(c['pendidikan_terakhir']),
      positionExperience: asString(c['posisi_pengalaman']),
      lastCompany: asString(c['perusahaan_terakhir']),
      freshGraduate: c['is_fresh_graduate'] == true,
      yearsExperience: _num(c['tahun_pengalaman']),
      hasCv: c['has_cv'] == true,
      educationLevel: asString(e['jenjang']),
      institution: asString(e['institusi']),
      major: asString(e['jurusan']),
      faculty: asString(e['fakultas']),
      gpa: _num(e['ipk']),
      yearStart: asString(e['tahun_mulai']),
      yearEnd: asString(e['tahun_selesai']),
      jobs: [
        for (final j in json['pengalaman_kerja'] is List ? json['pengalaman_kerja'] as List : const [])
          if (j is Map)
            CandidateJob(
              company: asString(j['nama_perusahaan']),
              position: asString(j['posisi']),
              location: asString(j['lokasi']),
              start: asString(j['tanggal_mulai']),
              end: asString(j['tanggal_selesai']),
              duties: asString(j['tanggung_jawab']),
            ),
      ],
      currentSalary: _num(pay['saat_ini']),
      expectedSalary: _num(pay['diharapkan']),
    );
  }
}

DateTime? _date(dynamic v) => v == null ? null : DateTime.tryParse('$v');

num? _num(dynamic v) => v is num ? v : num.tryParse('${v ?? ''}');
