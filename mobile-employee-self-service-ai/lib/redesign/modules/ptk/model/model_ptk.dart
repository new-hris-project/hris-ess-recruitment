import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

// PTK = Permintaan Tenaga Kerja (canvas PtkList, PtkListClosed, PtkVacant, PtkForm, PtkDetail, PtkReview).
// Bentuk JSON mengikuti api-ess `talentRequestRow` (MSSController) dan docs/ptk-backend-requirements.md.
// Field baru (can_approve, can_cancel, is_me, my_role, ...) belum tentu dikirim server: kalau tidak ada,
// nilainya diturunkan dari NIK yang login ([me]).

/// `state` PTK di server. Label dan warna badge mengikuti [AppStatus].
enum PtkState {
  pending('pending', 'Waiting approval', AppStatus.pending),
  approved('approved', 'Approved', AppStatus.approved),

  /// Onboarding kandidat PTK ini sudah di-Post recruiter (warna abu seperti Cancelled, labelnya dari [label]).
  closed('closed', 'Closed', AppStatus.canceled),
  canceled('canceled', 'Cancelled', AppStatus.canceled);

  const PtkState(this.api, this._label, this.status);

  /// Nilai `state` di API dan query `?state=`.
  final String api;
  final String _label;
  String get label => _label.tr;
  final AppStatus status;

  static PtkState? fromApi(dynamic value) {
    final v = (asString(value) ?? '').trim().toLowerCase();
    if (v.startsWith('cancel')) return canceled;
    if (v.startsWith('approve')) return approved;
    if (v == 'closed') return closed;
    if (v == 'pending') return pending;
    return null;
  }
}

/// `kategori_kebutuhan`: penggantian (ada yang keluar) / penambahan (headcount baru).
enum PtkCategory {
  replacement('penggantian', 'Replacement'),
  additional('penambahan', 'Additional');

  const PtkCategory(this.api, this._label);
  final String api;
  final String _label;
  String get label => _label.tr;

  static PtkCategory? fromApi(dynamic value) {
    final v = (asString(value) ?? '').toLowerCase();
    if (v.contains('ganti') || v.contains('replace')) return replacement;
    if (v.contains('tambah') || v.contains('nambah') || v.contains('add')) return additional;
    return null;
  }
}

/// verifier: memverifikasi PTK lokasi ini setelah atasan menyetujui (PTK Verification di HRIS), bukan atasannya.
enum PtkRole { requester, approver, verifier }

/// `od.status`: verifikasi OD di HRIS setelah semua approver menyetujui (UAT 2026-11-30).
enum PtkOdStatus {
  waiting('waiting'),
  verified('verified'),
  rejected('rejected');

  const PtkOdStatus(this.api);
  final String api;

  static PtkOdStatus? fromApi(dynamic value) {
    final v = (asString(value) ?? '').trim().toLowerCase();
    for (final s in values) {
      if (s.api == v) return s;
    }
    return null;
  }
}

/// Verifikasi OD (`od` di api-ess): OD memverifikasi PTK yang sudah approved sebelum HR menugaskan recruiter. Reject OD
/// juga membatalkan PTK (state canceled, canceled_by = OD) dengan alasan di [note].
class PtkOd {
  const PtkOd({required this.status, this.nik, this.name, this.at, this.note});

  final PtkOdStatus status;
  final String? nik;
  final String? name;
  final DateTime? at;
  final String? note;

  static PtkOd? fromJson(dynamic json) {
    if (json is! Map) return null;
    final status = PtkOdStatus.fromApi(json['status']);
    if (status == null) return null;
    return PtkOd(status: status, nik: _text(json['nik']), name: _text(json['nama']), at: _date(json['at']), note: _text(json['catatan']));
  }
}

/// `verification.status`: verifikasi PTK per lokasi, setelah semua atasan menyetujui dan sebelum OD (17-12-2026).
enum PtkVerifyStatus {
  notYet('not_yet'),
  waiting('waiting'),
  verified('verified'),
  rejected('rejected');

  const PtkVerifyStatus(this.api);
  final String api;

  static PtkVerifyStatus? fromApi(dynamic value) {
    final v = (asString(value) ?? '').trim().toLowerCase();
    for (final s in values) {
      if (s.api == v) return s;
    }
    return null;
  }
}

/// `verification` di api-ess; null = lokasi PTK ini tidak perlu verifikasi. [verifiers] = siapa yang bisa memverifikasi sekarang
/// (salah satu cukup), hanya selama belum diputuskan. Reject juga mengakhiri PTK dengan alasan di [note].
class PtkVerification {
  const PtkVerification({required this.status, this.nik, this.name, this.at, this.note, this.verifiers = const []});

  final PtkVerifyStatus status;
  final String? nik;
  final String? name;
  final DateTime? at;
  final String? note;
  final List<String> verifiers;

  static PtkVerification? fromJson(dynamic json) {
    if (json is! Map) return null;
    final status = PtkVerifyStatus.fromApi(json['status']);
    if (status == null) return null;
    return PtkVerification(
      status: status,
      nik: _text(json['nik']),
      name: _text(json['nama']),
      at: _date(json['at']),
      note: _text(json['catatan']),
      verifiers: [
        for (final v in json['verifiers'] is List ? json['verifiers'] as List : const [])
          if (v is Map) _text(v['nama']) ?? 'NIK ${asString(v['nik']) ?? ''}',
      ],
    );
  }
}

/// `{kode, nama}` (department, lokasi, posisi).
class PtkRef {
  const PtkRef({this.code, this.name});

  final String? code;
  final String? name;

  static PtkRef? fromJson(dynamic json) {
    if (json is! Map) return null;
    final r = PtkRef(code: _text(json['kode']), name: _text(json['nama']));
    return r.code == null && r.name == null ? null : r;
  }
}

class ModelPtkApprover {
  const ModelPtkApprover({required this.nik, this.name, this.idSoDetail, this.position, this.approvedAt, this.isMe = false});

  final String nik;
  final String? name;
  final int? idSoDetail;
  final PtkRef? position;
  final DateTime? approvedAt;
  final bool isMe;

  bool get approved => approvedAt != null;

  factory ModelPtkApprover.fromJson(Map json, {String? me}) {
    final nik = asString(json['nik'])?.trim() ?? '';
    return ModelPtkApprover(
      nik: nik,
      name: _text(json['nama']),
      idSoDetail: asInt(json['id_struktur_organisasi_detail']),
      position: PtkRef.fromJson(json['posisi']),
      approvedAt: _date(json['approved_at']),
      isMe: _bool(json['is_me']) ?? (me != null && me.isNotEmpty && nik == me),
    );
  }
}

/// Satu PTK (baris `talentRequestRow`).
class ModelPtk {
  const ModelPtk({
    required this.code,
    this.idSoDetail,
    this.department,
    this.location,
    this.company,
    this.position,
    this.neededBy,
    this.categoryRaw,
    this.reason = '',
    this.quantity = 1,
    this.active = true,
    required this.state,
    this.approvedCount = 0,
    this.requiredCount = 1,
    this.approvers = const [],
    this.canceledBy,
    this.canceledByName,
    this.canceledAt,
    this.cancelReason,
    this.cancelNote,
    this.closedAt,
    this.createdBy,
    this.createdByName,
    this.createdByPosition,
    this.createdAt,
    this.isMine = false,
    this.myRole,
    this.canApprove = false,
    this.canCancel = false,
    this.form = const PtkFormDetail(),
    this.isIntern = false,
    this.recruiter,
    this.candidates = const [],
    this.od,
    this.verification,
    this.canVerify = false,
  });

  /// Verifikasi per lokasi antara atasan dan OD; null = tidak perlu.
  final PtkVerification? verification;

  /// Saya yang memverifikasi PTK ini sekarang: Approve = verifikasi, Cancel = tolak dengan alasan.
  final bool canVerify;

  /// Semua atasan sudah menyetujui, menunggu verifikasi (state masih pending).
  /// Tidak ada penyetuju di atas requester dalam struktur (PTK Rule HRIS): disetujui saat dibuat.
  bool get autoApproved => requiredCount == 0;

  bool get waitingVerification => state == PtkState.pending && verification?.status == PtkVerifyStatus.waiting;

  /// Ditolak saat verifikasi (PTK berakhir, state canceled).
  bool get rejectedAtVerification => verification?.status == PtkVerifyStatus.rejected;

  /// Verifikasi OD setelah approved; null sebelum approved, atau kalau PTK berakhir sebelum OD memutuskan.
  final PtkOd? od;

  /// Approved, menunggu verifikasi OD sebelum recruiter ditugaskan.
  bool get waitingOd => state == PtkState.approved && od?.status == PtkOdStatus.waiting;

  /// Ditolak OD (PTK berakhir, state canceled).
  bool get rejectedByOd => od?.status == PtkOdStatus.rejected;

  /// Label badge: status PTK, atau langkah OD saat menunggu / ditolak OD.
  String get statusLabel => waitingOd
      ? 'Waiting OD verification'.tr
      : waitingVerification
          ? 'Waiting verification'.tr
      : rejectedAtVerification
          ? 'Rejected'.tr
      : rejectedByOd
          ? 'Rejected by OD'.tr
          : state.label;

  AppStatus get statusColor => waitingOd
      ? AppStatus.pending
      : rejectedByOd || rejectedAtVerification
          ? AppStatus.rejected
          : state.status;

  /// PTK magang: di luar struktur; [position] berisi nama posisi magang yang diketik pemohon.
  final bool isIntern;

  /// Recruiter HR yang ditugaskan (hanya di detail; null = belum ada).
  final PtkRecruiter? recruiter;

  /// Kandidat yang diproses untuk PTK ini, terbaru dulu (hanya di detail).
  final List<PtkCandidate> candidates;

  /// Isian Form PTK (bagian A, B, C) di luar posisi, department, lokasi.
  final PtkFormDetail form;

  /// "PTK2026100005".
  final String code;
  final int? idSoDetail;
  final PtkRef? department;
  final PtkRef? location;

  /// Perusahaan karyawan yang diganti (PTK pengganti); null = kursi baru, perusahaan dipilih saat offering.
  final PtkRef? company;
  final PtkRef? position;
  final DateTime? neededBy;

  /// Nilai `kategori_kebutuhan` apa adanya (data lama bisa berisi teks lain).
  final String? categoryRaw;
  final String reason;
  final int quantity;
  final bool active;
  final PtkState state;
  final int approvedCount;
  final int requiredCount;
  final List<ModelPtkApprover> approvers;
  final String? canceledBy;
  final String? canceledByName;
  final DateTime? canceledAt;

  /// Alasan recruiter membatalkan di HRIS; null kalau dibatalkan approver di MSS (tanpa alasan).
  final String? cancelReason;
  final String? cancelNote;
  final DateTime? closedAt;
  final String? createdBy;
  final String? createdByName;
  final PtkRef? createdByPosition;
  final DateTime? createdAt;

  /// Dibuat oleh user yang login.
  final bool isMine;
  final PtkRole? myRole;
  final bool canApprove;
  final bool canCancel;

  PtkCategory? get category => PtkCategory.fromApi(categoryRaw);
  String? get categoryLabel => category?.label ?? categoryRaw;

  String get positionName => position?.name ?? 'Position'.tr;
  String get title => '$positionName × $quantity';

  ModelPtkApprover? get me => approvers.where((a) => a.isMe).firstOrNull;
  bool get iAmApprover => me != null;
  List<ModelPtkApprover> get approvedBy => approvers.where((a) => a.approved).toList();
  int get remaining => (requiredCount - approvedCount).clamp(0, requiredCount);

  /// Tanggal approval terakhir (PTK approved).
  DateTime? get approvedAt {
    // PTK yang diverifikasi baru approved saat verifikasinya
    if (verification?.status == PtkVerifyStatus.verified && verification!.at != null) return verification!.at;
    final dates = approvedBy.map((a) => a.approvedAt!).toList()..sort();
    return dates.isEmpty ? null : dates.last;
  }

  /// Approver yang membatalkan, kalau ada di daftar approver.
  ModelPtkApprover? get canceler => canceledBy == null ? null : approvers.where((a) => a.nik == canceledBy).firstOrNull;

  /// Nama yang membatalkan: `canceled_by_nama`, lalu nama approver dengan NIK itu, lalu "you".
  String? get cancelerName {
    if (canceler?.isMe == true) return 'you';
    return canceledByName ?? canceler?.name;
  }

  /// [me] = NIK yang login, untuk field yang belum dikirim server (is_me, my_role, can_approve, can_cancel).
  factory ModelPtk.fromJson(Map json, {String? me}) {
    final approvers = [
      for (final a in json['approvers'] is List ? json['approvers'] as List : const []) if (a is Map) ModelPtkApprover.fromJson(a, me: me),
    ].where((a) => a.nik.isNotEmpty).toList();
    final approvals = json['approvals'] is Map ? json['approvals'] as Map : const {};
    final approved = asInt(approvals['approved']) ?? approvers.where((a) => a.approved).length;
    // Jumlah approver diatur per perusahaan (1-10); tanpa `required` dari server, anggap semua approver yang tercantum.
    final required = asInt(approvals['required']) ?? (approvers.isEmpty ? 1 : approvers.length);
    final canceledAt = _date(json['canceled_at']);
    final state = PtkState.fromApi(json['state']) ??
        (canceledAt != null
            ? PtkState.canceled
            : approved >= required
                ? PtkState.approved
                : PtkState.pending);
    final createdBy = _text(json['created_by']);
    final isMine = me != null && me.isNotEmpty && createdBy == me;
    final mine = approvers.where((a) => a.isMe).firstOrNull;
    final pending = state == PtkState.pending;
    final role = switch (_text(json['my_role'])?.toLowerCase()) {
      'approver' => PtkRole.approver,
      'requester' => PtkRole.requester,
      'verifier' => PtkRole.verifier,
      _ => mine != null ? PtkRole.approver : (isMine ? PtkRole.requester : null),
    };
    return ModelPtk(
      code: asString(json['kode'])?.trim() ?? '',
      idSoDetail: asInt(json['id_struktur_organisasi_detail']),
      department: PtkRef.fromJson(json['department']),
      location: PtkRef.fromJson(json['lokasi']),
      company: PtkRef.fromJson(json['perusahaan']),
      position: PtkRef.fromJson(json['posisi']),
      neededBy: _date(json['tanggal_dibutuhkan']),
      categoryRaw: _text(json['kategori_kebutuhan']),
      reason: _text(json['alasan_permohonan']) ?? '',
      quantity: (asInt(json['jumlah_kebutuhan']) ?? 1).clamp(1, 65535),
      active: _bool(json['aktif']) ?? true,
      state: state,
      approvedCount: approved,
      requiredCount: required,
      approvers: approvers,
      canceledBy: _text(json['canceled_by']),
      canceledByName: _text(json['canceled_by_nama']),
      canceledAt: canceledAt,
      cancelReason: _text(json['alasan_cancel']),
      cancelNote: _text(json['catatan_cancel']),
      closedAt: _date(json['closed_at']),
      createdBy: createdBy,
      createdByName: _text(json['created_by_nama']),
      createdByPosition: PtkRef.fromJson(json['created_by_posisi']),
      createdAt: _date(json['created_at']),
      isMine: isMine,
      myRole: role,
      canApprove: _bool(json['can_approve']) ?? (pending && mine != null && !mine.approved),
      canCancel: _bool(json['can_cancel']) ?? (pending && mine != null),
      form: PtkFormDetail.fromJson(json),
      // jenis karyawan di luar struktur (mst_tipe_karyawan.check_so = 0)
      isIntern: _bool(json['check_so']) == false,
      recruiter: json['recruiter'] is Map ? PtkRecruiter.fromJson(json['recruiter'] as Map) : null,
      candidates: [for (final k in json['kandidat'] is List ? json['kandidat'] as List : const []) if (k is Map) PtkCandidate.fromJson(k)],
      od: PtkOd.fromJson(json['od']),
      verification: PtkVerification.fromJson(json['verification']),
      canVerify: _bool(json['can_verify']) ?? false,
    );
  }
}

/// Recruiter HR untuk lowongan PTK (trn_job_vacancy di portal rekrutmen).
class PtkRecruiter {
  const PtkRecruiter({required this.nik, this.name, this.assignedAt, this.jobId});

  final String nik;
  final String? name;
  final DateTime? assignedAt;
  final String? jobId;

  factory PtkRecruiter.fromJson(Map json) => PtkRecruiter(
        nik: _text(json['nik']) ?? '',
        name: _text(json['nama']),
        assignedAt: _date(json['assigned_at']),
        jobId: _text(json['job_id']),
      );
}

/// Kandidat yang diproses untuk PTK: nama dan sejauh mana prosesnya (tahap di portal rekrutmen).
class PtkCandidate {
  const PtkCandidate({required this.code, required this.name, this.stage, this.stageLabel, this.stageAt, this.status, this.steps = const []});

  final String code;
  final String name;

  /// screening, user_review, interview, technical_test, psychotest, offering, mcu, onboarding, hired, closed.
  final String? stage;
  final String? stageLabel;
  final DateTime? stageAt;

  /// in_process, completed, failed, withdrawn.
  final String? status;

  /// Langkah yang dipilih HR untuk kandidat ini, berurutan (label).
  final List<String> steps;

  bool get hired => stage == 'hired' || status == 'completed';
  bool get closed => stage == 'closed' || status == 'failed' || status == 'withdrawn';

  factory PtkCandidate.fromJson(Map json) => PtkCandidate(
        code: _text(json['kode']) ?? '',
        name: _text(json['nama']) ?? '-',
        stage: _text(json['tahap']),
        stageLabel: _text(json['tahap_label']),
        stageAt: _date(json['tahap_at']),
        status: _text(json['status_rekrutmen']),
        steps: [for (final x in json['steps'] is List ? json['steps'] as List : const []) if (x is Map && _text(x['label']) != null) _text(x['label'])!],
      );
}

/// Satu pilihan di form PTK (`GET /talent_request/form_options`): kode untuk API, nama untuk layar.
class PtkOption {
  const PtkOption(this.code, this.name, {this.months, this.checkSo = true});

  final String code;
  final String name;

  /// Jenis karyawan: lama kontrak bawaan dari mst_tipe_karyawan.bulan (0 / null = tanpa batas).
  final int? months;

  /// Jenis karyawan: mst_tipe_karyawan.check_so. true = PTK mengambil kursi kosong struktur, false = di luar budget
  /// struktur (posisi dipilih di bawah pemohon).
  final bool checkSo;

  static List<PtkOption> list(dynamic v) => [
        for (final x in v is List ? v : const [])
          if (x is Map && _text(x['kode']) != null)
            PtkOption(_text(x['kode'])!, _text(x['nama']) ?? _text(x['kode'])!, months: asInt(x['bulan']), checkSo: _bool(x['check_so']) ?? true),
      ];
}

/// Pilihan form PTK dari server (`GET /talent_request/form_options`). Tidak ada daftar bawaan di app: jenis karyawan dari
/// master mst_tipe_karyawan (is_ptk, diatur di HRIS), pilihan lain dari API.
class PtkFormOptions {
  const PtkFormOptions({
    required this.hireTypes,
    required this.internHireTypes,
    required this.replacementReasons,
    required this.education,
    required this.marital,
    required this.languages,
    required this.levels,
  });

  /// Jenis karyawan untuk kursi kosong struktur (is_ptk = 1, check_so = 1).
  final List<PtkOption> hireTypes;

  /// Jenis karyawan di luar budget struktur, mis. magang (is_ptk = 1, check_so = 0).
  final List<PtkOption> internHireTypes;
  final List<PtkOption> replacementReasons;
  final List<PtkOption> education;
  final List<PtkOption> marital;
  final List<PtkOption> languages;
  final List<PtkOption> levels;

  factory PtkFormOptions.fromJson(Map json) => PtkFormOptions(
        hireTypes: [for (final o in PtkOption.list(json['tipe_karyawan'])) if (o.checkSo) o],
        internHireTypes: [for (final o in PtkOption.list(json['tipe_karyawan'])) if (!o.checkSo) o],
        replacementReasons: PtkOption.list(json['keterangan_penggantian']),
        education: PtkOption.list(json['pendidikan_minimum']),
        marital: PtkOption.list(json['status_pernikahan']),
        languages: PtkOption.list(json['bahasa']),
        levels: PtkOption.list(json['level_bahasa']),
      );

  /// Nama untuk kode [code] di [list], atau kodenya sendiri.
  static String? label(List<PtkOption> list, String? code) => code == null ? null : (list.where((o) => o.code == code).firstOrNull?.name ?? code);
}

/// Teks awal Form PTK dari master job description posisi (mst_posisi_detail), untuk diedit pemohon.
class PtkPrefill {
  const PtkPrefill({this.jobDescription, this.mustHave, this.niceToHave});

  final String? jobDescription;
  final String? mustHave;
  final String? niceToHave;

  bool get isEmpty => jobDescription == null && mustHave == null && niceToHave == null;

  factory PtkPrefill.fromJson(Map json) => PtkPrefill(
        jobDescription: _text(json['deskripsi_pekerjaan']),
        mustHave: _text(json['kompetensi_wajib']),
        niceToHave: _text(json['kompetensi_tambahan']),
      );
}

/// Bahasa yang diminta PTK dengan level tulis dan lisan (trn_talent_request_bahasa).
class PtkLanguage {
  const PtkLanguage({required this.language, required this.written, required this.spoken});

  final String language;
  final String written;
  final String spoken;

  Map<String, dynamic> toJson() => {'bahasa': language, 'level_tertulis': written, 'level_lisan': spoken};
}

/// Isian Form PTK (sheet "New (2)") yang disimpan di trn_talent_request. Kosong untuk PTK lama.
class PtkFormDetail {
  const PtkFormDetail({
    this.hireType,
    this.durationMonths,
    this.needReason,
    this.replaced,
    this.replacementReason,
    this.lastWorkingDay,
    this.budgeted,
    this.confidential = false,
    this.advertised = true,
    this.jobDescription,
    this.mustHave,
    this.niceToHave,
    this.education,
    this.major,
    this.experienceYears,
    this.marital,
    this.ageMin,
    this.ageMax,
    this.languages = const [],
    this.prefIndustry,
    this.prefRegion,
    this.prefCompany,
    this.otherInfo,
  });

  final PtkRef? hireType;
  final int? durationMonths;

  /// `penggantian` | `posisi_baru`.
  final String? needReason;
  final PtkRef? replaced;
  final String? replacementReason;
  final DateTime? lastWorkingDay;
  final bool? budgeted;
  final bool confidential;
  final bool advertised;
  final String? jobDescription;
  final String? mustHave;
  final String? niceToHave;
  final String? education;
  final String? major;
  final num? experienceYears;
  final String? marital;
  final int? ageMin;
  final int? ageMax;
  final List<PtkLanguage> languages;
  final String? prefIndustry;
  final String? prefRegion;
  final String? prefCompany;
  final String? otherInfo;

  factory PtkFormDetail.fromJson(Map json) {
    final r = json['digantikan'];
    return PtkFormDetail(
      hireType: PtkRef.fromJson(json['tipe_karyawan']),
      durationMonths: asInt(json['durasi_bulan']),
      needReason: _text(json['alasan_kebutuhan']),
      replaced: r is Map ? PtkRef(code: _text(r['nik']), name: _text(r['nama'])) : null,
      replacementReason: _text(json['keterangan_penggantian']),
      lastWorkingDay: _date(json['tanggal_terakhir_bekerja']),
      budgeted: _bool(json['is_dianggarkan']),
      confidential: _bool(json['is_rahasia']) ?? false,
      advertised: _bool(json['is_diiklankan']) ?? true,
      jobDescription: _text(json['deskripsi_pekerjaan']),
      mustHave: _text(json['kompetensi_wajib']),
      niceToHave: _text(json['kompetensi_tambahan']),
      education: _text(json['pendidikan_minimum']),
      major: _text(json['jurusan']),
      experienceYears: num.tryParse(asString(json['pengalaman_minimum_tahun']) ?? ''),
      marital: _text(json['status_pernikahan']),
      ageMin: asInt(json['usia_min']),
      ageMax: asInt(json['usia_maks']),
      languages: [
        for (final b in json['bahasa'] is List ? json['bahasa'] as List : const [])
          if (b is Map && _text(b['bahasa']) != null)
            PtkLanguage(language: _text(b['bahasa'])!, written: _text(b['level_tertulis']) ?? '', spoken: _text(b['level_lisan']) ?? ''),
      ],
      prefIndustry: _text(json['preferensi_industri']),
      prefRegion: _text(json['preferensi_wilayah']),
      prefCompany: _text(json['preferensi_perusahaan_universitas']),
      otherInfo: _text(json['informasi_lain']),
    );
  }
}

/// GET /talent_request/access. [fromServer] false = endpoint belum ada; nilainya tebakan aplikasi.
class ModelPtkAccess {
  const ModelPtkAccess({required this.canRequest, required this.canApprove, this.waitingMe = 0, this.grade, this.group, this.fromServer = true});

  final bool canRequest;
  final bool canApprove;
  final int waitingMe;
  final String? grade;
  final String? group;
  final bool fromServer;

  /// Endpoint belum ada: semua boleh membuat PTK, approve ditentukan dari daftar PTK.
  static const fallback = ModelPtkAccess(canRequest: true, canApprove: false, fromServer: false);

  factory ModelPtkAccess.fromJson(Map json) => ModelPtkAccess(
        canRequest: _bool(json['can_request']) ?? false,
        canApprove: _bool(json['can_approve']) ?? false,
        waitingMe: asInt(json['waiting_me']) ?? 0,
        grade: _text(json['kode_tingkat_jabatan']),
        group: _text(json['kode_group_tingkat_jabatan']),
      );
}

/// Posisi yang bisa diambil magang: node di bawah unit pemohon (GET /talent_request/intern_positions).
class ModelPtkInternPosition {
  const ModelPtkInternPosition({required this.idSoDetail, this.level = 1, this.position, this.department, this.location});

  final int idSoDetail;

  /// 1 = langsung di bawah unit pemohon, 2 = di bawahnya lagi, ...
  final int level;
  final PtkRef? position;
  final PtkRef? department;
  final PtkRef? location;

  String get positionName => position?.name ?? 'Position @idSoDetail'.trWith({'idSoDetail': '$idSoDetail'});

  static ModelPtkInternPosition? fromJson(Map json) {
    final id = asInt(json['id_struktur_organisasi_detail']);
    if (id == null) return null;
    return ModelPtkInternPosition(
      idSoDetail: id,
      level: asInt(json['level']) ?? 1,
      position: PtkRef.fromJson(json['posisi']),
      department: PtkRef.fromJson(json['department']),
      location: PtkRef.fromJson(json['lokasi']),
    );
  }
}

/// Posisi kosong di bawah user (GET /talent_request/vacant_positions).
class ModelPtkVacant {
  const ModelPtkVacant({
    required this.idSoDetail,
    this.position,
    this.department,
    this.location,
    this.company,
    this.group,
    this.vacantSince,
    this.lastHolder,
    this.pendingCode,
    this.requestStatus,
    this.requestStatusLabel,
    this.slot = 1,
    this.totalSlot = 1,
    this.suggestedCategory,
    this.lastHolderNik,
    this.lastHolderLastDay,
    this.reportsTo,
    this.isIntern = false,
  });

  /// Unit magang (GET /talent_request/intern_units), bukan kursi kosong: node pemohon tempat magang ditempatkan.
  /// [position] = posisi pemohon (atasan magang).
  final bool isIntern;

  /// Unit penempatan magang dari `/talent_request/intern_units`.
  static ModelPtkVacant? internUnit(Map json) {
    final id = asInt(json['id_struktur_organisasi_detail']);
    if (id == null) return null;
    final boss = json['atasan'];
    final people = boss is Map && boss['orang'] is List ? [for (final o in boss['orang'] as List) if (o is Map) _text(o['nama'])].whereType<String>().toList() : const <String>[];
    return ModelPtkVacant(
      idSoDetail: id,
      isIntern: true,
      position: PtkRef.fromJson(json['posisi']),
      department: PtkRef.fromJson(json['department']),
      location: PtkRef.fromJson(json['lokasi']),
      suggestedCategory: PtkCategory.additional,
      reportsTo: boss is Map ? [_text(boss['posisi']), if (people.isNotEmpty) people.join(', ')].whereType<String>().join(' · ') : null,
    );
  }

  /// Orang yang diganti (kursi pernah terisi): NIK dan hari kerja terakhirnya, untuk Form PTK no. 11 dan 13.
  final String? lastHolderNik;
  final DateTime? lastHolderLastDay;

  /// Atasan (Form PTK no. 6): posisi di atasnya dan pemegangnya, "General Audit Manager · Budi".
  final String? reportsTo;

  final int idSoDetail;

  /// Kursi ke-[slot] dari [totalSlot] kursi kosong posisi ini (budget struktur, seperti kotak VACANT di HRIS).
  final int slot;
  final int totalSlot;

  /// Replacement kalau kursi ini dulu ada orangnya ([lastHolder]), Additional kalau kursi baru.
  final PtkCategory? suggestedCategory;
  final PtkRef? position;
  final PtkRef? department;
  final PtkRef? location;

  /// Perusahaan orang yang diganti (disimpan di PTK pengganti); null = kursi baru.
  final PtkRef? company;
  final String? group;
  final DateTime? vacantSince;
  final String? lastHolder;

  /// `kode` PTK yang memegang kursi ini (belum closed / canceled: pending, approved atau posted). Ada = tidak bisa dipilih.
  final String? pendingCode;

  /// Status PTK pemegang kursi dari server (`request_status`): pending, approved atau posted.
  final String? requestStatus;

  /// Keterangan status dari server (`request_status_label`, sudah sesuai bahasa), mis. "Approved, recruitment in process".
  final String? requestStatusLabel;

  bool get hasPending => (pendingCode ?? '').isNotEmpty;

  /// PTK pemegang kursi sudah disetujui (approved / posted), bukan lagi menunggu approval.
  bool get requestApproved => requestStatus == 'approved' || requestStatus == 'posted';
  String get positionName => position?.name ?? 'Position'.tr;

  static ModelPtkVacant? fromJson(Map json) {
    final id = asInt(json['id_struktur_organisasi_detail']);
    if (id == null) return null;
    final holder = json['replacement'] ?? json['last_holder'];
    final boss = json['atasan'];
    final bossPeople = boss is Map && boss['orang'] is List ? [for (final o in boss['orang'] as List) if (o is Map) _text(o['nama'])].whereType<String>().toList() : const <String>[];
    return ModelPtkVacant(
      lastHolderNik: holder is Map ? _text(holder['nik']) : null,
      lastHolderLastDay: holder is Map ? _date(holder['tanggal_terakhir_bekerja']) : null,
      reportsTo: boss is Map ? [_text(boss['posisi']), if (bossPeople.isNotEmpty) bossPeople.join(', ')].whereType<String>().join(' · ') : null,
      slot: asInt(json['slot']) ?? 1,
      totalSlot: asInt(json['total_slot']) ?? 1,
      suggestedCategory: PtkCategory.fromApi(json['kategori_kebutuhan']),
      idSoDetail: id,
      position: PtkRef.fromJson(json['posisi']),
      department: PtkRef.fromJson(json['department']),
      location: PtkRef.fromJson(json['lokasi']),
      company: holder is Map ? PtkRef.fromJson(holder['perusahaan']) : null,
      group: _text(json['kode_group_tingkat_jabatan']),
      vacantSince: _date(json['vacant_since']),
      lastHolder: holder is Map ? _text(holder['nama']) : null,
      pendingCode: _text(json['pending_talent_request']),
      requestStatus: _text(json['request_status']),
      requestStatusLabel: _text(json['request_status_label']),
    );
  }
}

String? _text(dynamic v) {
  final s = asString(v)?.trim();
  return (s == null || s.isEmpty) ? null : s;
}

bool? _bool(dynamic v) {
  if (v is bool) return v;
  if (v is num) return v != 0;
  final s = asString(v)?.trim().toLowerCase();
  if (s == 'true' || s == '1') return true;
  if (s == 'false' || s == '0') return false;
  return null;
}

/// "2026-10-20 14:20:00" atau "2026-12-01".
DateTime? _date(dynamic v) => DateTime.tryParse(asString(v)?.trim() ?? '');
