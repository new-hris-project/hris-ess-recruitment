import 'package:get/get.dart' show Trans;
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/face_card/model/model_face_card.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/offline_data/model/model_offline.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance.dart';

/// Gagal memuat data Informance dari server; [message] siap ditampilkan.
class InformanceApiException implements Exception {
  const InformanceApiException(this.message);
  final String message;

  @override
  String toString() => message;
}

/// Informance dari api-ess: POST /sync/* (dokumentasi: api-employee-self-service/docs/api/sync).
/// Paket dan isi request mengikuti Informance `SyncronizeController` + `APIController.sync*`:
/// Reload mati = kirim ID yang sudah ada di HP, server hanya mengirim yang belum ada (Employees, Education,
/// Job experience, PDR, PA). Job history dan Assessment selalu penuh (server tidak memakai ID-nya).
/// IDP dan Talent selalu penuh, karena InformanceStore mengganti program per jenis.
class ApiInformanceApi implements InformanceApi {
  final mapper = InformanceMapper();

  static final _json = Options(contentType: 'application/json');

  /// Endpoint, nama daftar ID di body, kunci ID baris, dan apakah server memakai daftar ID itu (paket Face Card).
  /// Daftar ID selalu dikirim (validasi server: `id` present|array), tapi untuk Job history dan Assessment
  /// selalu kosong, karena server mengabaikannya dan selalu mengirim semuanya.
  static const _faceCardCalls = <SyncPart, (String path, String body, String key, bool incremental)>{
    SyncPart.employees: ('/sync/employee_new', 'niks', 'nik', true),
    SyncPart.jobHistory: ('/sync/jobHistory_new', 'id', 'id', false),
    SyncPart.pdr: ('/sync/pdr_new', 'id', 'id', true),
    SyncPart.assessment: ('/sync/assessment_new', 'id', 'id', false),
    SyncPart.experience: ('/sync/jobExperience_new', 'id', 'id', true),
    SyncPart.education: ('/sync/education_new', 'id', 'id', true),
    SyncPart.pa: ('/sync/pa_point', 'id', 'id', true),
  };

  /// ID baris [part] yang sudah ada di HP; kosong saat [reload] atau paket yang selalu penuh.
  static List<String> _have(SyncPart part, {required bool reload}) {
    final call = _faceCardCalls[part];
    if (reload || call == null || !call.$4) return const [];
    return [for (final r in InformanceStore.to.rows(part)) if (asString(r[call.$3]) != null) asString(r[call.$3])!];
  }

  /// Body request paket Face Card [part], mis. Job history `{"id": []}`.
  static Map<String, dynamic> requestBody(SyncPart part, {required bool reload}) => {_faceCardCalls[part]!.$2: _have(part, reload: reload)};

  @override
  Future<Map<SyncPart, SyncSize>> sizes({required bool reload}) async {
    List<String> have(SyncPart p) => _have(p, reload: reload);
    // id_talent_development wajib dikirim: tanpa itu server tidak menghitung ukuran Talent Development (selalu 0).
    final data = await _post('/sync/getSyncDataSize_new', {
      'id_employee': have(SyncPart.employees),
      'id_job_history': [],
      'id_education': have(SyncPart.education),
      'id_experience': have(SyncPart.experience),
      'id_pdr': have(SyncPart.pdr),
      'id_assessment': [],
      'id_pa_point': have(SyncPart.pa),
      'id_idp': [],
      'id_talent_development': [],
      'id_notes': [],
      'id_knowledge': [],
    });
    return InformanceMapper.sizes(data is Map ? data : const {});
  }

  @override
  Future<InformanceDownload> download(SyncPart part, {required bool reload, void Function(double progress)? onProgress}) async {
    switch (part) {
      case SyncPart.employees:
      case SyncPart.jobHistory:
      case SyncPart.pdr:
      case SyncPart.assessment:
      case SyncPart.experience:
      case SyncPart.education:
      case SyncPart.pa:
        final (path, _, key, _) = _faceCardCalls[part]!;
        final have = _have(part, reload: reload);
        final fresh = [for (final r in _list(await _post(path, requestBody(part, reload: reload)))) if (r is Map) Map<String, dynamic>.from(r)];
        // Baris baru ditambahkan ke yang sudah ada; baris dengan ID yang sama diganti versi server.
        final ids = {for (final r in fresh) asString(r[key])};
        final kept = have.isEmpty ? const <Map>[] : InformanceStore.to.rows(part).where((r) => !ids.contains(asString(r[key])));
        onProgress?.call(1);
        return faceCard(part, [...kept, ...fresh]);
      case SyncPart.idp:
        final data = _list(await _post('/sync/idp_new', {'id': [], 'id_target': [], 'id_actual': [], 'id_actual_review': []}));
        onProgress?.call(1);
        return mapper.idp(data);
      case SyncPart.talent:
        final data = _list(await _post('/sync/talent_development_new', {'id': [], 'id_target': [], 'id_actual': [], 'id_actual_review': [], 'id_penilaian': []}));
        onProgress?.call(1);
        return mapper.talent(data);
      case SyncPart.idpImages:
      case SyncPart.talentImages:
        final kind = part == SyncPart.idpImages ? ProgramKind.idp : ProgramKind.talent;
        final store = InformanceStore.to;
        final ids = {for (final p in store.programs) if (p.kind == kind) p.id};
        final entries = store.entries.where((e) => ids.contains(e.programId) && !e.id.startsWith('local-')).toList();
        final photos = <String, List<String>>{};
        final path = kind == ProgramKind.idp ? '/sync/idpPhoto' : '/sync/talentDevelopmentPhoto';
        for (var i = 0; i < entries.length; i += 10) {
          final chunk = entries.skip(i).take(10).map((e) => e.id).toList();
          photos.addAll(InformanceMapper.entryPhotos(_list(await _post(path, {'id': chunk}))));
          onProgress?.call((i + chunk.length) / entries.length);
        }
        return InformanceDownload(entries: [
          for (final e in entries)
            if ((photos[e.id] ?? const []).isNotEmpty) InfEntry.fromJson({...e.toJson(), 'photos': photos[e.id]}),
        ]);
      case SyncPart.employeePhotos:
        // Reload mati: hanya orang yang belum punya foto di HP (server menghitung ukuran untuk orang baru saja).
        final everyone = InformanceStore.to.employees.toList();
        final people = reload ? everyone : everyone.where((e) => (e.photo ?? '').isEmpty).toList();
        final photos = <String, String>{};
        for (var i = 0; i < people.length; i += 500) {
          final chunk = people.skip(i).take(500).map((e) => e.nik).toList();
          for (final r in _list(await _post('/sync/employeePhoto', {'nik': chunk}))) {
            final nik = asString(r['nik']), photo = asString(r['photo']);
            if (nik != null && (photo ?? '').isNotEmpty) photos[nik] = photo!;
          }
          onProgress?.call((i + chunk.length) / people.length);
        }
        if (people.isEmpty) onProgress?.call(1);
        return InformanceDownload(employees: [for (final e in everyone) photos.containsKey(e.nik) ? e.withPhoto(photos[e.nik]) : e]);
    }
  }

  /// Face Card dibangun ulang dari semua paket Face Card di HP, dengan [rows] baru untuk [part].
  /// Foto profil yang sudah ada tetap dipakai.
  InformanceDownload faceCard(SyncPart part, List<Map> rows) {
    final store = InformanceStore.to;
    List<Map> of(SyncPart p) => p == part ? rows : store.rows(p);
    final photos = {for (final e in store.employees) if ((e.photo ?? '').isNotEmpty) e.nik: e.photo};
    final people = mapper.employees(
      employees: of(SyncPart.employees),
      jobs: of(SyncPart.jobHistory),
      education: of(SyncPart.education),
      experience: of(SyncPart.experience),
      pa: of(SyncPart.pa),
      pdr: of(SyncPart.pdr),
      assessments: of(SyncPart.assessment),
    );
    return InformanceDownload(
      rows: {part: rows},
      employees: [for (final e in people) photos.containsKey(e.nik) ? e.withPhoto(photos[e.nik]) : e],
    );
  }

  /// Kirim satu simpanan dari HP (Informance APIController.uploadIDP / uploadIDPReview / uploadTalentDevelopment /
  /// uploadTalentDevelopmentReview / uploadTalDevPenilaian). Null = tersimpan di server; teks = ditolak server dengan
  /// alasan itu (tetap di antrean); [InformanceApiException] tanpa respons server = tidak ada sinyal.
  @override
  Future<String?> upload(PendingItem item, Map<String, dynamic>? payload) async {
    if (payload == null) return 'This item is no longer on the phone'.tr;
    final request = uploadRequest(item, payload);
    if (request == null) return 'This item cannot be uploaded'.tr;
    try {
      final res = await ClientApi().dio.post(request.$1, data: request.$2, options: _json);
      envelope(res.data);
      return null;
    } on InformanceApiException catch (e) {
      return e.message;
    } on DioException catch (e) {
      // Server menjawab (400/403/404…): ditolak dengan alasannya. Tanpa jawaban: tidak ada sinyal.
      if (e.response == null) throw InformanceApiException(ClientApi.errorMessage(e));
      return ClientApi.errorMessage(e);
    }
  }

  /// Endpoint dan body untuk satu simpanan; null kalau jenisnya tidak dikenal. Dipisah supaya bisa diuji tanpa server.
  static (String, Map<String, dynamic>)? uploadRequest(PendingItem item, Map<String, dynamic> p) {
    final idp = item.type == PendingType.idp;
    String day(dynamic iso) => (asString(iso) ?? '').length >= 10 ? asString(iso)!.substring(0, 10) : '';
    switch (item.action) {
      case 'entry':
        return idp
            ? ('/idp_actual', {'id': p['id'], 'idp_target_id': p['target_id'], 'actual_date': day(p['date']), 'keterangan_actual': p['text'] ?? '', 'file_actual_base64': p['photos'] ?? []})
            : ('/talent_development_actual', {'id': p['id'], 'talent_development_target_id': p['target_id'], 'actual_date': day(p['date']), 'deskripsi': p['text'] ?? '', 'file_actual_base64': p['photos'] ?? []});
      case 'comment':
        final body = {'people_comment': p['text'] ?? '', 'review': p['quality']};
        return idp ? ('/idp_actual_review', {'idp_actual_id': p['entry_id'], ...body}) : ('/talent_development_actual_review', {'talent_development_actual_id': p['entry_id'], ...body});
      case 'rating':
        final at = DateTime.tryParse(asString(p['date']) ?? '');
        final stamp = at?.toIso8601String().replaceFirst('T', ' ').substring(0, 19);
        return ('/penilaian/${p['program_id']}', {'nilai': p['stars'], 'deskripsi': p['note'], 'actual_date': stamp});
    }
    return null;
  }

  /// Amplop `{success, message, data}`; mengembalikan `data`.
  Future<dynamic> _post(String path, Map<String, dynamic> body) async {
    try {
      final res = await ClientApi().dio.post(path, data: body, options: _json);
      return parseEnvelope(res.data);
    } on DioException catch (e) {
      throw InformanceApiException(ClientApi.errorMessage(e));
    }
  }

  static List _list(dynamic data) => data is List ? data : const [];

  /// Dipisah supaya bisa diuji tanpa server.
  static dynamic parseEnvelope(dynamic body) => envelope(body)['data'];

  /// Seluruh amplop `{success, message, data, …}` (mis. `next_page_url`); gagal → [InformanceApiException].
  static Map envelope(dynamic body) {
    final dynamic r;
    try {
      r = body is String ? json.decode(body) : body;
    } catch (_) {
      throw InformanceApiException('The server sent something the app cannot read'.tr);
    }
    if (r is! Map) throw InformanceApiException('The server sent something the app cannot read'.tr);
    if (r['success'] != true) {
      final m = asString(r['message'])?.trim() ?? '';
      throw InformanceApiException(m.isEmpty ? 'Failed to load Informance data'.tr : m);
    }
    return r;
  }
}

/// JSON api-ess → model redesign. Hanya yang dikirim server; field yang tidak dikirim dibiarkan kosong.
class InformanceMapper {
  // ---- ukuran ----

  /// `getSyncDataSize_new`: byte per modul ("2" = `[]`, tidak ada data); jumlah foto untuk paket foto.
  static Map<SyncPart, SyncSize> sizes(Map data) {
    int b(String k) {
      final v = asInt(data[k]) ?? 0;
      return v <= 2 ? 0 : v;
    }

    // Ukuran foto actual tidak dikirim, hanya jumlahnya: perkiraan 200 KB per foto.
    const perPhoto = 200 * 1024;
    final idpPhotos = asInt(data['idp_images_count']) ?? 0, talentPhotos = asInt(data['talent_development_images_count']) ?? 0;
    return {
      SyncPart.employees: SyncSize(b('employee')),
      SyncPart.jobHistory: SyncSize(b('job_history')),
      SyncPart.pdr: SyncSize(b('pdr')),
      SyncPart.assessment: SyncSize(b('assessment')),
      SyncPart.experience: SyncSize(b('experience')),
      SyncPart.education: SyncSize(b('education')),
      SyncPart.pa: SyncSize(b('pa_point')),
      SyncPart.idp: SyncSize(b('idp')),
      SyncPart.talent: SyncSize(b('talent_development')),
      SyncPart.employeePhotos: SyncSize(asInt(data['employee_photo']) ?? 0),
      SyncPart.idpImages: SyncSize(idpPhotos * perPhoto, idpPhotos),
      SyncPart.talentImages: SyncSize(talentPhotos * perPhoto, talentPhotos),
    };
  }

  // ---- Face Card ----

  List<InfEmployee> employees({
    required List employees,
    List jobs = const [],
    List education = const [],
    List experience = const [],
    List pa = const [],
    List pdr = const [],
    List assessments = const [],
  }) {
    Map<String, List<Map>> byNik(List rows, [String key = 'nik']) {
      final out = <String, List<Map>>{};
      for (final r in rows.whereType<Map>()) {
        final nik = asString(r[key]);
        if (nik != null) (out[nik] ??= []).add(r);
      }
      return out;
    }

    final jobsOf = byNik(jobs), eduOf = byNik(education), expOf = byNik(experience), paOf = byNik(pa), pdrOf = byNik(pdr, 'nik_staff'), assOf = byNik(assessments);
    return [
      for (final r in employees.whereType<Map>())
        if (asString(r['nik']) != null)
          () {
            final nik = asString(r['nik'])!;
            // sync/employee_new kirim nama / nama_jabatan; GET employee/{nik} (online) kirim nama_lengkap / jabatan.
            final position = _text(r['nama_jabatan']) ?? _text(r['jabatan']), location = _text(r['nama_lokasi']);
            return InfEmployee(
              nik: nik,
              name: _text(r['nama']) ?? _text(r['nama_lengkap']) ?? nik,
              allowAccess: r['allow_access'] != false,
              position: position,
              locationName: location,
              age: _age(asString(r['tgl_lahir'])),
              joined: _month(r['tgl_bergabung']),
              pa: {
                for (final p in paOf[nik] ?? const <Map>[])
                  if (_text(p['year']) != null && _text(p['performance']) != null) _text(p['year'])!: _text(p['performance'])!,
              },
              pdr: [
                for (final p in pdrOf[nik] ?? const <Map>[])
                  InfPdr(year: _text(p['year']) ?? '-', predikat: _text(p['predikat']), strength: _text(p['kelebihan']), weakness: _text(p['kelemahan']), recommendation: _text(p['saran'])),
              ],
              assessments: [for (final a in assOf[nik] ?? const <Map>[]) _assessment(a)],
              jobs: _jobs(jobsOf[nik] ?? const [], position: position, location: location),
              education: [
                for (final h in eduOf[nik] ?? const <Map>[])
                  InfHistory(
                    title: [_text(h['nama_pendidikan']), _text(h['nama_jurusan'])].whereType<String>().join(' · ').ifEmpty(null) ?? '-',
                    place: _text(h['nama_institusi']),
                    from: _text(h['tahun_awal']),
                    to: _text(h['tahun_akhir']),
                  ),
              ],
              experience: [
                for (final h in expOf[nik] ?? const <Map>[])
                  InfHistory(title: _text(h['nama_jabatan']) ?? '-', place: _text(h['nama_perusahaan']), from: _text(h['tahun_awal']), to: _text(h['tahun_akhir'])),
              ],
            );
          }(),
    ];
  }

  /// `jobHistory_new` hanya mengirim periode dan kode (tanpa nama jabatan, perusahaan, lokasi).
  /// Periode berjalan memakai jabatan dan lokasi sekarang dari `employee_new`; periode lama memakai kode tingkat jabatan.
  List<InfHistory> _jobs(List<Map> rows, {String? position, String? location}) {
    final sorted = [...rows]..sort((a, b) => (asString(b['tgl_awal']) ?? '').compareTo(asString(a['tgl_awal']) ?? ''));
    return [
      for (final r in sorted)
        () {
          final to = _month(r['tgl_akhir']);
          final current = to == null;
          return InfHistory(
            title: (current ? position : null) ?? _text(r['kode_tingkat_jabatan']) ?? '-',
            place: current ? location : null,
            status: _text(r['kode_tipe_karyawan']),
            from: _month(r['tgl_awal']),
            to: to,
          );
        }(),
    ];
  }

  /// `assessment_new` mengirim `details[]` (kode grup/detail), belum dipetakan ke 4 nilai di layar: hanya tahun dan ringkasan.
  InfAssessment _assessment(Map a) => InfAssessment(year: _text(a['tahun']), summary: _text(a['summary']));

  // ---- IDP ----

  InformanceDownload idp(List data) {
    final programs = <InfProgram>[], targets = <InfTarget>[], entries = <InfEntry>[];
    for (final h in data.whereType<Map>()) {
      final id = asString(h['id']);
      if (id == null) continue;
      final names = {asString(h['nik_leader']): _text(h['nama_leader']), asString(h['nik_staff']): _text(h['nama_staff'])};
      programs.add(InfProgram(
        id: id,
        kind: ProgramKind.idp,
        title: _text(h['tipe_idp']) ?? _text(h['keterangan_idp']) ?? 'IDP',
        description: _text(h['keterangan_idp']),
        menteeNik: asString(h['nik_staff']) ?? '',
        menteeName: _text(h['nama_staff']) ?? '',
        menteePosition: _text(h['jabatan_staff']),
        mentorNik: asString(h['nik_leader']) ?? '',
        mentorName: _text(h['nama_leader']) ?? '',
        start: _date(h['tgl_mulai']),
        end: _date(h['tgl_selesai']),
      ));
      for (final t in _maps(h['idp_targets'])) {
        final tid = asString(t['id']);
        if (tid == null) continue;
        names[asString(t['nik_pic'])] = _text(t['nama_pic']);
        targets.add(InfTarget(
          id: tid,
          programId: id,
          title: _text(t['target']) ?? '-',
          competency: _text(t['nama_kompetensi']),
          period: _period(t['periode']),
          quantity: [_text(t['quantity']), _text(t['uom'])].whereType<String>().join(' ').ifEmpty(null),
          due: _date(t['due_date']),
          allowMentee: _bool(t['allow_mentee']) ?? true,
          allowMentor: _bool(t['allow_mentor']) ?? false,
          allowPic: _bool(t['allow_pic']) ?? false,
          picNik: _text(t['nik_pic']),
          picName: _text(t['nama_pic']),
        ));
        for (final a in _maps(t['idp_actuals'])) {
          final e = _entry(a, targetId: tid, programId: id, text: a['keterangan_actual'], reviews: a['idp_actual_reviews'], names: names, photos: a['file_actual']);
          if (e != null) entries.add(e);
        }
      }
    }
    return InformanceDownload(programs: programs, targets: targets, entries: entries);
  }

  // ---- Talent Development ----

  /// Hanya yang dikirim server, tanpa contoh dummy (My Task). TD belum punya judul, angkatan, periode, kompetensi
  /// dan jumlah target di server: judul "Talent Development", sisanya kosong.
  InformanceDownload talent(List data) {
    final programs = <InfProgram>[], targets = <InfTarget>[], entries = <InfEntry>[];
    for (final h in data.whereType<Map>()) {
      final id = asString(h['id']);
      if (id == null) continue;
      final names = {asString(h['nik_leader']): _text(h['nama_leader']), asString(h['nik_staff']): _text(h['nama_staff'])};
      final ratings = [
        for (final r in _maps(h['penilaian']))
          InfRating(
            id: asString(r['id']) ?? '',
            authorNik: asString(r['creator_nik']) ?? '',
            authorName: _text(r['creator_name']) ?? '-',
            authorPosition: _text(r['creator_position']),
            date: _dateTime(r['actual_date']),
            stars: (asInt(r['nilai']) ?? 0).clamp(0, 5),
            note: _text(r['deskripsi']),
          ),
      ];
      programs.add(InfProgram(
        id: id,
        kind: ProgramKind.talent,
        title: 'Talent Development',
        description: _text(h['deskripsi']),
        menteeNik: asString(h['nik_staff']) ?? '',
        menteeName: _text(h['nama_staff']) ?? '',
        menteePosition: _text(h['jabatan_staff']),
        mentorNik: asString(h['nik_leader']) ?? '',
        mentorName: _text(h['nama_leader']) ?? '',
        ratings: ratings,
      ));
      for (final t in _maps(h['talent_development_targets'])) {
        final tid = asString(t['id']);
        if (tid == null) continue;
        targets.add(InfTarget(
          id: tid,
          programId: id,
          title: _text(t['target']) ?? '-',
          period: _period(t['periode']),
          due: _date(t['due_date']),
        ));
        for (final a in _maps(t['talent_development_actuals'])) {
          final reviews = a['talent_development_actual_reviews'] ?? a['td_actual_reviews'];
          final e = _entry(a, targetId: tid, programId: id, text: a['deskripsi'], reviews: reviews, names: names, photos: a['talent_development_actual_files']);
          if (e != null) entries.add(e);
        }
      }
    }
    return InformanceDownload(programs: programs, targets: targets, entries: entries);
  }

  // ---- entri & review ----

  /// Review tidak membawa NIK pembuat; tanpa `creator_name` nama ditulis "-" (tanpa contoh dummy).
  InfEntry? _entry(Map a, {required String targetId, required String programId, dynamic text, dynamic reviews, required Map<String?, String?> names, dynamic photos}) {
    final id = asString(a['id']);
    if (id == null) return null;
    final author = asString(a['created_by']) ?? '';
    final date = _dateTime(a['actual_date']);
    return InfEntry(
      id: id,
      targetId: targetId,
      programId: programId,
      authorNik: author,
      authorName: names[author] ?? (author.isEmpty ? '-' : author),
      date: date,
      text: _text(text) ?? '',
      photos: [for (final p in photos is List ? photos : const []) if (p is String && p.isNotEmpty) p],
      comments: [
        for (final r in _maps(reviews))
          InfComment(
            authorNik: '',
            authorName: _text(r['creator_name']) ?? '-',
            quality: _text(r['review']),
            text: _text(r['people_comment']) ?? '',
            time: _dateTime(r['created_at'], or: date),
          ),
      ],
    );
  }

  // ---- Online mode (GET api-ess, dari informance V1) ----
  // Tanpa contoh dummy: online hanya menampilkan yang dikirim server. Foto entri (`path_online`) adalah path file di
  // server, belum bisa ditampilkan, jadi entri online tanpa foto.

  /// IDP: [targets] `idp_target_by_nik` (target + header IDP), [programs] `idp` (IDP yang saya bimbing / PIC-i),
  /// [actuals] `idp_actual_new` (semua entri yang boleh saya lihat).
  InformanceDownload onlineIdp({required List targets, List programs = const [], List actuals = const []}) {
    final byId = <String, InfProgram>{};
    for (final h in [...targets, ...programs].whereType<Map>()) {
      final id = asString(h['idp_id']) ?? asString(h['id']);
      // Baris target membawa header lewat idp_id; baris idp memakai id. Baris idp (lebih lengkap) menimpa.
      if (id == null || (byId.containsKey(id) && h.containsKey('idp_id'))) continue;
      byId[id] = InfProgram(
        id: id,
        kind: ProgramKind.idp,
        title: _text(h['tipe_idp']) ?? _text(h['keterangan_idp']) ?? 'IDP',
        description: _text(h['keterangan_idp']),
        menteeNik: asString(h['nik_staff']) ?? '',
        menteeName: _text(h['nama_staff']) ?? '',
        menteePosition: _text(h['jabatan_staff']),
        mentorNik: asString(h['nik_leader']) ?? '',
        mentorName: _text(h['nama_leader']) ?? '',
        start: _date(h['tgl_mulai']),
        end: _date(h['tgl_selesai']),
      );
    }
    return InformanceDownload(
      programs: byId.values.toList(),
      targets: [
        for (final t in targets.whereType<Map>())
          if (asString(t['id']) != null && asString(t['idp_id']) != null)
            InfTarget(
              id: asString(t['id'])!,
              programId: asString(t['idp_id'])!,
              title: _text(t['target']) ?? '-',
              competency: _text(t['kompetensi']),
              period: _period(t['periode']),
              quantity: [_text(t['quantity']), _text(t['uom'])].whereType<String>().join(' ').ifEmpty(null),
              due: _date(t['due_date']),
              allowMentee: _bool(t['allow_mentee']) ?? true,
              allowMentor: _bool(t['allow_mentor']) ?? false,
              allowPic: _bool(t['allow_pic']) ?? false,
              picNik: _text(t['nik_pic']),
              picName: _text(t['nama_pic']),
            ),
      ],
      entries: [
        for (final a in actuals.whereType<Map>())
          if (_onlineEntry(a, programKey: 'idp_id', targetKey: 'idp_target_id', text: a['keterangan_actual'], reviews: a['idp_actual_reviews']) case final e?) e,
      ],
    );
  }

  /// Talent: [targets] `talent_development_target_by_nik` (punya saya + mentee yang saya pimpin), [programs]
  /// `talent_development` (yang saya pimpin, dengan penilaian), [actuals] `talent_development_actual_new`.
  /// Talent Development belum punya judul dan periode di server.
  InformanceDownload onlineTalent({required List targets, List programs = const [], List actuals = const []}) {
    final byId = <String, InfProgram>{};
    for (final h in [...targets, ...programs].whereType<Map>()) {
      final id = asString(h['talent_development_id']) ?? asString(h['id']);
      if (id == null || (byId.containsKey(id) && h.containsKey('talent_development_id'))) continue;
      byId[id] = InfProgram(
        id: id,
        kind: ProgramKind.talent,
        title: 'Talent Development',
        description: _text(h['deskripsi_td']) ?? (h.containsKey('talent_development_id') ? null : _text(h['deskripsi'])),
        menteeNik: asString(h['nik_staff']) ?? '',
        menteeName: _text(h['nama_staff']) ?? '',
        menteePosition: _text(h['jabatan_staff']),
        mentorNik: asString(h['nik_leader']) ?? '',
        mentorName: _text(h['nama_leader']) ?? '',
        ratings: [for (final r in _maps(h['penilaian'])) onlineRating(r)],
      );
    }
    return InformanceDownload(
      programs: byId.values.toList(),
      targets: [
        for (final t in targets.whereType<Map>())
          if (asString(t['id']) != null && asString(t['talent_development_id'] ?? t['idp_id']) != null)
            InfTarget(
              id: asString(t['id'])!,
              programId: asString(t['talent_development_id'] ?? t['idp_id'])!,
              title: _text(t['target']) ?? '-',
              period: _period(t['periode']),
              due: _date(t['due_date']),
            ),
      ],
      entries: [
        for (final a in actuals.whereType<Map>())
          if (_onlineEntry(a,
                  programKey: 'talent_development_id', targetKey: 'talent_development_target_id', text: a['deskripsi'], reviews: a['talent_development_actual_reviews'])
              case final e?)
            e,
      ],
    );
  }

  /// `penilaian/{id}` atau `penilaian` di talent_development.
  static InfRating onlineRating(Map r) => InfRating(
        id: asString(r['id']) ?? '',
        authorNik: asString(r['creator_nik']) ?? '',
        authorName: _text(r['creator_name']) ?? '-',
        authorPosition: _text(r['creator_position']),
        date: _dateTime(r['actual_date']),
        stars: (asInt(r['nilai']) ?? 0).clamp(0, 5),
        note: _text(r['deskripsi']),
      );

  /// Entri online: pembuat dari `creator_nik` / `creator_name`, review dengan nama pembuatnya.
  static InfEntry? _onlineEntry(Map a, {required String programKey, required String targetKey, dynamic text, dynamic reviews}) {
    final id = asString(a['id']), target = asString(a[targetKey]), program = asString(a[programKey]);
    if (id == null || target == null || program == null) return null;
    final date = _dateTime(a['actual_date']);
    return InfEntry(
      id: id,
      targetId: target,
      programId: program,
      authorNik: asString(a['creator_nik']) ?? '',
      authorName: _text(a['creator_name']) ?? '-',
      date: date,
      text: _text(text) ?? '',
      comments: [
        // Server mengirim review terbaru dulu; di layar urut dari yang lama.
        for (final r in _maps(reviews).toList().reversed)
          InfComment(
            authorNik: '',
            authorName: _text(r['creator_name']) ?? '-',
            quality: _text(r['review']),
            text: _text(r['people_comment']) ?? '',
            time: _dateTime(r['created_at'], or: date),
          ),
      ],
    );
  }

  /// `idpPhoto` / `talentDevelopmentPhoto`: `[{id, image_base64: []}]`.
  static Map<String, List<String>> entryPhotos(List data) => {
        for (final r in data.whereType<Map>())
          if (asString(r['id']) != null) asString(r['id'])!: [for (final p in r['image_base64'] is List ? r['image_base64'] as List : const []) if (p is String && p.isNotEmpty) p],
      };

  // ---- konversi ----

  static Iterable<Map> _maps(dynamic v) => v is List ? v.whereType<Map>() : const [];

  /// Teks tanpa spasi kosong; "" dan null → null.
  static String? _text(dynamic v) {
    final s = asString(v)?.trim();
    return (s == null || s.isEmpty || s == 'null') ? null : s;
  }

  static bool? _bool(dynamic v) => switch (v) {
        bool b => b,
        num n => n != 0,
        String s when s == '1' || s.toLowerCase() == 'true' => true,
        String s when s == '0' || s.toLowerCase() == 'false' => false,
        _ => null,
      };

  /// "2024-09-01" → "2024-09".
  static String? _month(dynamic v) {
    final s = _text(v);
    return s == null || s.length < 7 ? s : s.substring(0, 7);
  }

  /// "2026-06-30 00:00:00" → "2026-06-30".
  static String? _date(dynamic v) {
    final s = _text(v);
    return s == null || s.length < 10 ? s : s.substring(0, 10);
  }

  static DateTime _dateTime(dynamic v, {DateTime? or}) => DateTime.tryParse(_text(v) ?? '') ?? or ?? DateTime.now();

  static int? _age(String? birth) {
    final d = DateTime.tryParse(birth ?? '');
    if (d == null) return null;
    final now = DateTime.now();
    return now.year - d.year - ((now.month < d.month || (now.month == d.month && now.day < d.day)) ? 1 : 0);
  }

  static TargetPeriod _period(dynamic v) {
    final s = (_text(v) ?? '').toLowerCase();
    if (s.contains('daily') || s.contains('harian')) return TargetPeriod.daily;
    if (s.contains('week') || s.contains('minggu')) return TargetPeriod.weekly;
    if (s.contains('month') || s.contains('bulan')) return TargetPeriod.monthly;
    return TargetPeriod.periodic;
  }
}

extension on String {
  String? ifEmpty(String? other) => isEmpty ? other : this;
}
