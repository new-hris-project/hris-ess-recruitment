import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/face_card/model/model_face_card.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance_api.dart';

/// My Task saat Online mode: langsung dari api-ess, tidak dari data di HP. Endpoint sama dengan
/// Informance `APIController.get*` (dipindah ke api-ess):
/// IDP `GET idp_target_by_nik`, `idp`, `idp_actual_new`; Talent `GET talent_development_target_by_nik`,
/// `talent_development`, `talent_development_actual_new`.
class InformanceOnlineApi {
  static InformanceOnlineApi instance = InformanceOnlineApi();

  final mapper = InformanceMapper();

  /// Entri per halaman `*_actual_new`; diambil sampai `next_page_url` kosong.
  static const pageSize = 200;
  static const maxPages = 20;

  /// Program, target dan entri jenis [kind] yang boleh dilihat user [nik].
  Future<InformanceDownload> load(ProgramKind kind, String nik) async {
    // Future.wait meneruskan pesan error pertama apa adanya (record .wait membungkusnya jadi ParallelWaitError).
    if (kind == ProgramKind.idp) {
      final r = await Future.wait([
        getList('/idp_target_by_nik', {'nik': nik}),
        getList('/idp', const {}),
        getPages('/idp_actual_new'),
      ]);
      return mapper.onlineIdp(targets: r[0], programs: r[1], actuals: r[2]);
    }
    final r = await Future.wait([
      getList('/talent_development_target_by_nik', {'nik': nik}),
      getList('/talent_development', const {}),
      getPages('/talent_development_actual_new'),
    ]);
    final (mine, led, actuals) = (r[0], r[1], r[2]);
    // Target mentee yang saya pimpin: satu panggilan per mentee (Informance getTalDevTargetByNIK).
    final staff = {
      for (final p in led.whereType<Map>())
        if (asString(p['nik_staff']) case final s? when s.isNotEmpty && s != nik) s,
    };
    final theirs = await Future.wait([for (final s in staff) getList('/talent_development_target_by_nik', {'nik': s})]);
    // Server sudah menyertakan target mentee untuk leader, jadi panggilan per mentee bisa mengulang baris yang sama:
    // satu target hanya sekali (per id), kalau tidak kartu mentee menghitung target dobel.
    final seen = <String>{};
    final targets = [
      for (final t in [...mine, for (final t in theirs) ...t])
        if (t is! Map || asString(t['id']) == null || seen.add(asString(t['id'])!)) t,
    ];
    return mapper.onlineTalent(targets: targets, programs: led, actuals: actuals);
  }

  // ---- Face Card: Facecard HRIS lewat api-ess `GET face_card` (bukan database informance; pengguna 10-12-2026) ----

  /// Daftar Face Card: `GET face_card?part=employees`, semua yang boleh dilihat (HRIS: menu Facecard = semua,
  /// selain itu diri sendiri dan bawahan). Diri sendiri dibuang di InformanceStore.searchEmployees.
  Future<List<InfEmployee>> employees() async => mapper.employees(employees: await getList('/face_card', {'part': 'employees'}));

  /// Face Card satu orang: `GET face_card/{nik}` (employee, job_history, education, experience, pa, pdr).
  /// Null kalau server tidak mengenal orang ini.
  Future<InfEmployee?> employee(String nik) async => cardOf(nik, (await get('/face_card/$nik', const {}))['data']);

  /// Face Card dari jawaban `face_card/{nik}`; dipisah supaya bisa diuji tanpa server.
  InfEmployee? cardOf(String nik, dynamic data) {
    if (data is! Map || data['employee'] is! Map) return null;
    List listOf(dynamic v) => v is List ? v : const [];
    final people = mapper.employees(
      employees: [
        {...data['employee'] as Map, 'nik': nik}
      ],
      jobs: listOf(data['job_history']),
      experience: listOf(data['experience']),
      education: listOf(data['education']),
      pdr: listOf(data['pdr']),
      pa: listOf(data['pa']),
    );
    return people.isEmpty ? null : people.first;
  }

  // ---- Foto entri (Online mode): `photo_urls` dari `*_actual_new` ----

  final _photos = <String, Future<String?>>{};

  /// Satu foto entri sebagai base64, disimpan di memori selama aplikasi terbuka. Alamat dari server dipakai mulai
  /// `idp_actual_photo/...` / `talent_development_actual_photo/...` dengan base URL aplikasi, sehingga APP_URL server
  /// yang keliru tidak berpengaruh. Null = gagal (tidak disimpan, dicoba lagi saat dibuka lagi).
  Future<String?> photo(String url) => _photos[url] ??= _fetchPhoto(url).then((v) {
        if (v == null) _photos.remove(url);
        return v;
      });

  static String photoPath(String url) {
    for (final key in const ['/idp_actual_photo/', '/talent_development_actual_photo/']) {
      final i = url.indexOf(key);
      if (i >= 0) return url.substring(i);
    }
    return url;
  }

  Future<String?> _fetchPhoto(String url) async {
    try {
      final res = await ClientApi().dio.get<List<int>>(photoPath(url), options: Options(responseType: ResponseType.bytes));
      final bytes = res.data;
      return bytes == null || bytes.isEmpty ? null : base64Encode(bytes);
    } on DioException {
      return null;
    }
  }

  /// Lupakan foto di memori (ganti user / Online mode dimatikan).
  void clearPhotos() => _photos.clear();

  /// `data` dari satu GET (amplop `{success, message, data}`).
  Future<List> getList(String path, Map<String, dynamic> query) async {
    final data = (await get(path, query))['data'];
    return data is List ? data : const [];
  }

  /// Semua halaman endpoint ber-`page` (`next_page_url` null di halaman terakhir).
  Future<List> getPages(String path) async {
    final out = [];
    for (var page = 1; page <= maxPages; page++) {
      final body = await get(path, {'page': page, 'limit': pageSize});
      final data = body['data'];
      if (data is List) out.addAll(data);
      if (body['next_page_url'] == null || data is! List || data.isEmpty) break;
    }
    return out;
  }

  /// Satu POST JSON; seluruh amplop dikembalikan.
  Future<Map> post(String path, Map<String, dynamic> body) async {
    try {
      final res = await ClientApi().dio.post(path, data: body, options: Options(contentType: 'application/json'));
      return ApiInformanceApi.envelope(res.data);
    } on DioException catch (e) {
      throw InformanceApiException(ClientApi.errorMessage(e));
    }
  }

  /// Satu GET; seluruh amplop dikembalikan. Gagal → [InformanceApiException] dengan pesan siap tampil.
  Future<Map> get(String path, Map<String, dynamic> query) async {
    try {
      final res = await ClientApi().dio.get(path, queryParameters: query, options: Options(contentType: 'application/json'));
      return ApiInformanceApi.envelope(res.data);
    } on DioException catch (e) {
      throw InformanceApiException(ClientApi.errorMessage(e));
    }
  }
}
