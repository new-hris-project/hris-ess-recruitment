import 'package:get/get.dart' show Trans;
import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/helper/toast.dart';
import 'package:open_file/open_file.dart';
import 'package:path_provider/path_provider.dart';

enum SopKind { hr, nonHr }

/// Satu dokumen SOP dari api-ess. Daftar publik: `{nama_sop, file, kode}`; daftar manager (/sop_manage):
/// `{kode, nama, file_url, aktif}`.
class ModelSop {
  const ModelSop({required this.title, required this.fileUrl, this.kode, this.active = true});

  final String title;

  /// URL lengkap file SOP (biasanya PDF).
  final String fileUrl;

  /// Kode SOP, dipakai untuk edit / hapus. Maks 10 karakter.
  final String? kode;

  /// false = sudah dihapus (aktif = 0). Hanya muncul di daftar manager.
  final bool active;

  factory ModelSop.fromJson(Map<String, dynamic> json) => ModelSop(
        title: asString(json['nama_sop'] ?? json['nama']) ?? '-',
        fileUrl: asString(json['file'] ?? json['file_url']) ?? '',
        kode: asString(json['kode']),
        active: asString(json['aktif']) != '0',
      );
}

/// Daftar SOP aktif plus aksi tulis yang boleh dipakai user ini (`create`, `edit`, `delete`; kosong = tidak boleh).
class SopList {
  const SopList(this.items, this.actions);

  final List<ModelSop> items;
  final List<String> actions;
}

/// Hasil tulis (tambah / ubah / hapus). [status] dan [fieldErrors] diisi saat gagal; keputusan dari kode HTTP, bukan teks.
class SopResult {
  const SopResult({required this.ok, this.message = '', this.status, this.fieldErrors = const {}});

  final bool ok;
  final String message;
  final int? status;

  /// Kesalahan per kolom dari 400 (`kode`, `nama`, `file_url`, `aktif`).
  final Map<String, String> fieldErrors;
}

class ServiceSop {
  static final _json = Options(contentType: 'application/json');

  /// GET /sop_hr (SOP HR) atau GET /sop (SOP Non HR): SOP yang aktif dan `sop_actions`. null = gagal (toast sudah tampil).
  Future<SopList?> list(SopKind kind) async {
    try {
      final responseApi = await ClientApi().dio.get(kind == SopKind.hr ? '/sop_hr' : '/sop', options: _json);
      final result = json.decode(responseApi.data);
      if (result['success'] == true) {
        return SopList(
          _rows(result['data']),
          [for (final a in (result['sop_actions'] as List? ?? const [])) '$a'],
        );
      }
      CustomToast.error(result['message']?.toString() ?? 'Failed to load SOP'.tr);
      return null;
    } on DioException catch (e) {
      ClientApi.handleException(e);
      return null;
    }
  }

  /// GET /sop_manage: semua SOP termasuk yang dihapus. Perlu key edit. null = gagal (tanpa toast: daftar biasa tetap tampil).
  Future<List<ModelSop>?> listAll() async {
    try {
      final responseApi = await ClientApi().dio.get('/sop_manage', options: _json);
      final result = json.decode(responseApi.data);
      return result['success'] == true ? _rows(result['data']) : null;
    } on DioException {
      return null;
    }
  }

  /// POST /sop {kode, nama, file_url}.
  Future<SopResult> create({required String kode, required String nama, required String fileUrl}) =>
      _write(() => ClientApi().dio.post('/sop', data: jsonEncode({'kode': kode, 'nama': nama, 'file_url': fileUrl}), options: _json));

  /// PUT /sop/{kode}: hanya kolom yang dikirim yang berubah. aktif = 1 mengembalikan SOP yang dihapus.
  Future<SopResult> update(String kode, {String? nama, String? fileUrl, bool? active}) => _write(() => ClientApi().dio.put(
        '/sop/$kode',
        data: jsonEncode({if (nama != null) 'nama': nama, if (fileUrl != null) 'file_url': fileUrl, if (active != null) 'aktif': active ? 1 : 0}),
        options: _json,
      ));

  /// DELETE /sop/{kode}: aktif menjadi 0, barisnya tetap ada.
  Future<SopResult> delete(String kode) => _write(() => ClientApi().dio.delete('/sop/$kode', options: _json));

  List<ModelSop> _rows(dynamic data) => [for (final e in (data as List? ?? const [])) ModelSop.fromJson(Map<String, dynamic>.from(e))];

  Future<SopResult> _write(Future<Response> Function() call) async {
    try {
      final res = await call();
      final result = json.decode(res.data);
      return SopResult(ok: result['success'] == true, message: result['message']?.toString() ?? '');
    } on DioException catch (e) {
      final fields = <String, String>{};
      try {
        final body = e.response?.data;
        final data = (body is String ? json.decode(body) : body)['data'];
        if (data is Map) {
          data.forEach((k, v) {
            final msg = v is List ? v.map((x) => '$x').join(' ') : '$v';
            if (msg.isNotEmpty) fields['$k'] = msg;
          });
        }
      } catch (_) {}
      return SopResult(ok: false, message: ClientApi.errorMessage(e), status: e.response?.statusCode, fieldErrors: fields);
    }
  }

  /// Unduh file SOP ke folder sementara lalu buka di aplikasi PDF HP. Mengembalikan false kalau gagal.
  Future<bool> open(ModelSop sop) async {
    final uri = Uri.tryParse(sop.fileUrl);
    if (uri == null || !uri.hasScheme) return false;
    try {
      final dir = await getTemporaryDirectory();
      var name = uri.pathSegments.isEmpty ? 'sop' : uri.pathSegments.last;
      if (!name.contains('.')) name = '$name.pdf';
      final path = '${dir.path}/$name';
      await Dio().download(sop.fileUrl, path);
      if (!await File(path).exists()) return false;
      final result = await OpenFile.open(path);
      return result.type == ResultType.done;
    } catch (_) {
      return false;
    }
  }
}
