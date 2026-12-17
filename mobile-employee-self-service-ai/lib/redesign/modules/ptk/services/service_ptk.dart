import 'package:get/get.dart' show Trans;
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/helper/session.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_ptk.dart';

/// Gagal memanggil api PTK; [message] siap ditampilkan (pesan server apa adanya).
class PtkException implements Exception {
  const PtkException(this.message, {this.statusCode});

  final String message;
  final int? statusCode;

  /// Server menolak dengan alasan yang perlu dibaca user (403 / 409 / 422).
  bool get isRefusal => statusCode == 403 || statusCode == 409 || statusCode == 422;

  @override
  String toString() => message;
}

/// Daftar mana: PTK saya, atau PTK di bawah saya yang saya approve.
enum PtkScope { mine, approver }

/// Endpoint PTK di api-ess (`/talent_request`, MSSController). Spek: docs/ptk-backend-requirements.md.
class ServicePtk {
  static final _json = Options(contentType: 'application/json');

  /// Server memberi paling banyak 100 per halaman; [_maxPages] hanya pengaman.
  static const _perPage = 100;
  static const _maxPages = 5;

  static String? get _me => Session.user?.nik;

  /// GET /talent_request/access. Null = endpoint belum ada di server (404).
  Future<ModelPtkAccess?> access() async {
    try {
      final body = envelope((await ClientApi().dio.get('/talent_request/access', options: _json)).data);
      final data = body['data'];
      return data is Map ? ModelPtkAccess.fromJson(data) : null;
    } on DioException catch (e) {
      if (e.response?.statusCode == 404) return null;
      throw _error(e);
    }
  }

  /// GET /talent_request?scope=&state=, semua halaman. Server lama mengabaikan `scope` (semua PTK dikirim),
  /// jadi hasilnya juga disaring di sini: mine = dibuat saya, approver = saya ada di daftar approver.
  Future<List<ModelPtk>> list(PtkScope scope, {PtkState? state}) async {
    final out = <ModelPtk>[];
    for (var page = 1; page <= _maxPages; page++) {
      final query = {'scope': scope.name, if (state != null) 'state': state.api, 'page': page, 'limit': _perPage};
      final Map body;
      try {
        body = envelope((await ClientApi().dio.get('/talent_request', queryParameters: query, options: _json)).data);
      } on DioException catch (e) {
        throw _error(e);
      }
      final rows = parseRows(body['data'], me: _me);
      out.addAll(rows);
      if (body['next_page_url'] == null || rows.length < _perPage) break;
    }
    return filter(out, scope, state: state, me: _me);
  }

  /// GET /talent_request/{kode}.
  Future<ModelPtk> show(String code) => _row(() => ClientApi().dio.get('/talent_request/$code', options: _json));

  /// POST /talent_request dengan isian Form PTK ([body] dari ControllerPtkForm). Mengembalikan PTK yang tersimpan.
  Future<ModelPtk> create(Map<String, dynamic> body) => _row(() => ClientApi().dio.post('/talent_request', data: jsonEncode(body), options: _json));

  /// GET /talent_request/prefill: teks awal deskripsi pekerjaan dan kompetensi dari master job description posisi
  /// (mst_posisi_detail). Null kalau server belum punya endpoint-nya atau gagal; form tetap bisa diisi manual.
  Future<PtkPrefill?> prefill(int idSoDetail) async {
    try {
      final body = envelope((await ClientApi().dio.get('/talent_request/prefill', queryParameters: {'id_struktur_organisasi_detail': idSoDetail}, options: _json)).data);
      return body['data'] is Map ? PtkPrefill.fromJson(body['data'] as Map) : null;
    } on DioException catch (_) {
      return null;
    }
  }

  /// GET /talent_request/intern_units: node pemohon tempat magang bisa ditempatkan (biasanya satu).
  Future<List<ModelPtkVacant>> internUnits() async {
    try {
      final body = envelope((await ClientApi().dio.get('/talent_request/intern_units', options: _json)).data);
      return [for (final x in body['data'] is List ? body['data'] as List : const []) if (x is Map) ModelPtkVacant.internUnit(x)].whereType<ModelPtkVacant>().toList();
    } on DioException catch (e) {
      throw _error(e);
    }
  }

  /// GET /talent_request/intern_positions: posisi di bawah unit [unitId] di struktur, pilihan posisi magang.
  Future<List<ModelPtkInternPosition>> internPositions(int unitId) async {
    try {
      final body = envelope((await ClientApi().dio.get('/talent_request/intern_positions', queryParameters: {'id_struktur_organisasi_detail': unitId}, options: _json)).data);
      return [for (final x in body['data'] is List ? body['data'] as List : const []) if (x is Map) ModelPtkInternPosition.fromJson(x)].whereType<ModelPtkInternPosition>().toList();
    } on DioException catch (e) {
      throw _error(e);
    }
  }

  /// GET /talent_request/form_options. Null kalau gagal (form menampilkan error dan tombol coba lagi).
  Future<PtkFormOptions?> formOptions() async {
    try {
      final body = envelope((await ClientApi().dio.get('/talent_request/form_options', options: _json)).data);
      return body['data'] is Map ? PtkFormOptions.fromJson(body['data'] as Map) : null;
    } on DioException catch (_) {
      return null;
    }
  }

  /// PUT /talent_request/{kode}/approve.
  Future<ModelPtk> approve(String code) => _row(() => ClientApi().dio.put('/talent_request/$code/approve', options: _json));

  /// PUT /talent_request/{kode}/cancel. Atasan: tanpa alasan; yang memverifikasi: [reason] wajib (`catatan`).
  Future<ModelPtk> cancel(String code, {String? reason}) =>
      _row(() => ClientApi().dio.put('/talent_request/$code/cancel', data: reason == null ? null : jsonEncode({'catatan': reason}), options: _json));

  /// GET /talent_request/vacant_positions?search=, semua halaman. Null = endpoint belum ada di server (404).
  Future<List<ModelPtkVacant>?> vacantPositions({String? search}) async {
    final out = <ModelPtkVacant>[];
    for (var page = 1; page <= _maxPages; page++) {
      final query = {if ((search ?? '').trim().isNotEmpty) 'search': search!.trim(), 'page': page, 'limit': _perPage};
      final Map body;
      try {
        body = envelope((await ClientApi().dio.get('/talent_request/vacant_positions', queryParameters: query, options: _json)).data);
      } on DioException catch (e) {
        if (e.response?.statusCode == 404 && page == 1) return null;
        throw _error(e);
      }
      final data = body['data'];
      final rows = [for (final x in data is List ? data : const []) if (x is Map) ModelPtkVacant.fromJson(x)].whereType<ModelPtkVacant>().toList();
      out.addAll(rows);
      if (body['next_page_url'] == null || rows.length < _perPage) break;
    }
    return out;
  }

  Future<ModelPtk> _row(Future<Response> Function() call) async {
    try {
      final data = envelope((await call()).data)['data'];
      if (data is! Map) throw PtkException('The server sent something the app cannot read'.tr);
      return ModelPtk.fromJson(data, me: _me);
    } on DioException catch (e) {
      throw _error(e);
    }
  }

  static PtkException _error(DioException e) => PtkException(ClientApi.errorMessage(e), statusCode: e.response?.statusCode);

  // ---- dipisah supaya bisa diuji tanpa server ----

  /// Amplop `{success, message, data, …}`; success false → [PtkException] dengan pesan server.
  static Map envelope(dynamic body) {
    final dynamic r;
    try {
      r = body is String ? json.decode(body) : body;
    } catch (_) {
      throw PtkException('The server sent something the app cannot read'.tr);
    }
    if (r is! Map) throw PtkException('The server sent something the app cannot read'.tr);
    if (r['success'] != true) {
      final m = asString(r['message'])?.trim() ?? '';
      throw PtkException(m.isEmpty ? 'Something went wrong. Try again.'.tr : m);
    }
    return r;
  }

  static List<ModelPtk> parseRows(dynamic data, {String? me}) =>
      [for (final x in data is List ? data : const []) if (x is Map) ModelPtk.fromJson(x, me: me)].where((p) => p.code.isNotEmpty).toList();

  /// Saringan di HP untuk server yang belum memakai `scope` / `state`. Tanpa NIK login: tidak disaring per orang.
  static List<ModelPtk> filter(List<ModelPtk> rows, PtkScope scope, {PtkState? state, String? me}) {
    final seen = <String>{};
    return rows.where((p) {
      if (!seen.add(p.code)) return false;
      if (state != null && p.state != state) return false;
      if (me == null || me.isEmpty) return true;
      return scope == PtkScope.mine ? p.isMine : p.iAmApprover || p.canVerify || p.myRole == PtkRole.verifier;
    }).toList();
  }
}
