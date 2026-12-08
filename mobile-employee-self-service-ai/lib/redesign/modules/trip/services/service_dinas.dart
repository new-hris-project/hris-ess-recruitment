import 'package:get/get.dart' show Trans;
import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/helper/toast.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';

/// Endpoint `dinas_request/*` (api-employee-self-service, docs/api/dinas.md).
class ServiceDinas {
  static final _json = Options(contentType: 'application/json');

  Future<DinasTypes?> types() async {
    final d = await _get('/dinas_request/types');
    return d is Map<String, dynamic> ? DinasTypes.fromJson(d) : null;
  }

  /// Bandara / stasiun / ... di kota itu persis.
  Future<List<DinasLocation>?> locations(String cityCode, {String? locationType}) async {
    // Server membagi per halaman (bawaan 20, maksimum 100, dengan has_more; handover 2026-11-11). Satu kota hanya punya
    // sedikit lokasi, jadi semua halamannya diambil dan sheet mencari di daftar ini.
    final all = <DinasLocation>[];
    try {
      for (var page = 1; page <= 50; page++) {
        final r = await ClientApi().dio.get('/dinas_request/locations', queryParameters: {'kode_kota': cityCode, 'page': page, 'limit': 100, if (locationType != null) 'kode_location_type': locationType}, options: _json);
        final j = json.decode(r.data);
        if (j['success'] != true || j['data'] is! List) {
          CustomToast.error(j['message']?.toString() ?? 'Failed to load data'.tr);
          return null;
        }
        final rows = j['data'] as List;
        all.addAll([for (final x in rows) DinasLocation.fromJson(x)]);
        if (j['has_more'] != true || rows.isEmpty) break;
      }
    } on DioException catch (e) {
      ClientApi.handleException(e);
      return null;
    }
    return all;
  }

  Future<List<DinasOption>?> operators(String transportType) async {
    final d = await _get('/dinas_request/operators', {'kode_transport_type': transportType});
    return d is List ? [for (final x in d) DinasOption.fromJson(x)] : null;
  }

  /// Hotel partner di kota itu yang cocok dengan level jabatan karyawan trip ([nik]).
  Future<List<DinasOption>?> hotels(String cityCode, {String? nik}) async {
    final d = await _get('/dinas_request/hotels', {'kode_kota': cityCode, if (nik != null) 'nik': nik});
    return d is List ? [for (final x in d) DinasOption.fromJson(x)] : null;
  }

  /// Semua orang yang boleh dipilih, termasuk pengguna sendiri. Null bila gagal, tanpa toast:
  /// sebelum SQL target access dijalankan, opsi Employee cukup tidak muncul.
  Future<List<DinasEmployee>?> employees() async {
    final all = <DinasEmployee>[];
    try {
      for (var page = 1;; page++) {
        final r = await ClientApi().dio.get('/employee_option', queryParameters: {'page': page, 'limit': 100}, options: _json);
        final j = json.decode(r.data);
        final d = j['data'];
        if (j['success'] != true || d is! List) return null;
        all.addAll([for (final x in d) DinasEmployee.fromJson(x)]);
        if (d.isEmpty || page >= (int.tryParse('${j['total_page']}') ?? 1)) return all;
      }
    } on DioException {
      return null;
    }
  }

  Future<List<DinasOption>?> companies() async {
    final d = await _get('/dinas_request/companies');
    return d is List ? [for (final x in d) DinasOption.fromJson(x)] : null;
  }

  /// Trip saya (pemohon atau karyawan), terbaru dulu. null = gagal (toast sudah tampil).
  Future<List<DinasTripItem>?> list({String? status}) async {
    final out = <DinasTripItem>[];
    var page = 1;
    while (true) {
      try {
        final r = await ClientApi().dio.get('/dinas_request', queryParameters: {'limit': 50, 'page': page, if (status != null) 'status': status}, options: _json);
        final j = json.decode(r.data);
        if (j['success'] != true) {
          CustomToast.error(j['message']?.toString() ?? 'Failed to load business trips'.tr);
          return null;
        }
        out.addAll([for (final x in (j['data'] as List? ?? const [])) DinasTripItem.fromJson(x)]);
        final total = (j['total_page'] as num?)?.toInt() ?? 1;
        if (page >= total) return out;
        page++;
      } on DioException catch (e) {
        ClientApi.handleException(e);
        return null;
      }
    }
  }

  /// [silent]: tanpa toast saat gagal (catatan tambahan di layar lain, misalnya approval pembatalan).
  Future<DinasDetail?> detail(String id, {bool silent = false}) async {
    final d = await _get('/dinas_request/detail', {'id': id}, silent);
    return d is Map<String, dynamic> ? DinasDetail.fromJson(d) : null;
  }

  /// Alasan OM untuk penawaran yang sedang berlaku, per id round (GET /dinas_request/booking/history).
  /// Penawaran pengganti (offer_version > 1) memakai event `offer` versi itu; booking ulang sesudah dibatalkan memakai
  /// event `rebooked` di round sebelumnya. Diam saat gagal: detail trip tetap tampil tanpa alasan.
  Future<Map<int, String>> offerReasons(String id) async {
    final rounds = <Map>[];
    try {
      for (var page = 1, last = 1; page <= last; page++) {
        final r = await ClientApi().dio.get('/dinas_request/booking/history', queryParameters: {'id_dinas': id, 'page': page}, options: _json);
        final j = json.decode(r.data);
        final d = j['data'];
        if (j['success'] != true || d is! Map) break;
        rounds.addAll((d['data'] as List? ?? const []).whereType<Map>());
        last = asInt(d['last_page']) ?? 1;
      }
    } on DioException {
      return const {};
    }
    String? reasonOf(Map round, String type, {int? version}) {
      final events = (round['events'] as List? ?? const []).whereType<Map>().where((e) => e['tipe'] == type && (version == null || asInt(e['offer_version']) == version));
      return events.isEmpty ? null : asString(events.last['alasan'])?.trim();
    }

    final out = <int, String>{};
    for (final round in rounds) {
      final roundId = asInt(round['id']);
      if (roundId == null || round['canceled_at'] != null) continue;
      final version = asInt(round['offer_version']) ?? 1, no = asInt(round['round_no']) ?? 1;
      String? reason = version > 1 ? reasonOf(round, 'offer', version: version) : null;
      if ((reason ?? '').isEmpty && no > 1) {
        bool sameRow(Map other) => other['id_transport'] != null ? other['id_transport'] == round['id_transport'] : other['id_hotel'] != null && other['id_hotel'] == round['id_hotel'];
        final before = rounds.where((x) => sameRow(x) && asInt(x['round_no']) == no - 1);
        if (before.isNotEmpty) reason = reasonOf(before.first, 'rebooked');
      }
      if ((reason ?? '').isNotEmpty) out[roundId] = reason!;
    }
    return out;
  }

  /// POST /dinas_request. Sukses: (detail trip, ''), gagal: (null, pesan dari server).
  Future<(DinasDetail?, String)> create(Map<String, dynamic> body) async {
    try {
      final r = await ClientApi().dio.post('/dinas_request', data: jsonEncode(body), options: _json);
      final j = json.decode(r.data);
      if (j['success'] == true) return (DinasDetail.fromJson(j['data']), j['message']?.toString() ?? '');
      return (null, j['message']?.toString() ?? 'Failed to send the request'.tr);
    } on DioException catch (e) {
      return (null, ClientApi.errorMessage(e));
    }
  }

  /// PUT /dinas_request/header: tujuan, tanggal, deskripsi. Sesudah disetujui atasan, server mengulang approval (revisi + 1).
  Future<(bool, String)> updateHeader(String id, Map<String, dynamic> fields) async {
    try {
      final r = await ClientApi().dio.put('/dinas_request/header', data: jsonEncode({'id': id, ...fields}), options: _json);
      final j = json.decode(r.data);
      return (j['success'] == true, j['message']?.toString() ?? '');
    } on DioException catch (e) {
      return (false, ClientApi.errorMessage(e));
    }
  }

  /// Kota dan tanggal satu tujuan. Kembali ke approval.
  Future<(bool, DinasDetail?, String)> updateDestination(Map<String, dynamic> body) => _send('PUT', '/dinas_request/destination', body);

  /// Tujuan baru sebelum `before_id`. Kembali ke approval.
  Future<(bool, DinasDetail?, String)> insertDestination(Map<String, dynamic> body) => _send('POST', '/dinas_request/destination', body);

  /// POST /dinas_request/destination: tujuan baru di akhir trip, boleh sekaligus dengan transport-nya.
  Future<(bool, String)> addDestination(Map<String, dynamic> body) async {
    try {
      final r = await ClientApi().dio.post('/dinas_request/destination', data: jsonEncode(body), options: _json);
      final j = json.decode(r.data);
      return (j['success'] == true, j['message']?.toString() ?? '');
    } on DioException catch (e) {
      return (false, ClientApi.errorMessage(e));
    }
  }

  // ---------- Ubah trip: (berhasil, detail terbaru, pesan). Transport dan hotel langsung ke OM, sisanya kembali ke approval. ----------
  Future<(bool, DinasDetail?, String)> addGuest(Map<String, dynamic> body) => _send('POST', '/dinas_request/guest', body);
  Future<(bool, DinasDetail?, String)> updatePassenger(Map<String, dynamic> body) => _send('PUT', '/dinas_request/passenger', body);
  Future<(bool, DinasDetail?, String)> deleteGuest(int id) => _send('DELETE', '/dinas_request/guest', {'id': id});
  Future<(bool, DinasDetail?, String)> deleteDestination(int id, String reason) => _send('DELETE', '/dinas_request/destination', {'id': id, 'reason': reason});
  Future<(bool, DinasDetail?, String)> addTransport(Map<String, dynamic> body) => _send('POST', '/dinas_request/transport', body);
  Future<(bool, DinasDetail?, String)> updateTransport(Map<String, dynamic> body) => _send('PUT', '/dinas_request/transport', body);
  Future<(bool, DinasDetail?, String)> deleteTransport(int id, String reason) => _send('DELETE', '/dinas_request/transport', {'id': id, 'reason': reason});
  Future<(bool, DinasDetail?, String)> addHotel(Map<String, dynamic> body) => _send('POST', '/dinas_request/hotel', body);
  Future<(bool, DinasDetail?, String)> updateHotel(Map<String, dynamic> body) => _send('PUT', '/dinas_request/hotel', body);
  Future<(bool, DinasDetail?, String)> deleteHotel(int id, String reason) => _send('DELETE', '/dinas_request/hotel', {'id': id, 'reason': reason});

  /// Refund tiket issued memakai permintaan pembatalan ke penyedia; OM menyelesaikan dan mengisi nilainya.
  Future<(bool, DinasDetail?, String)> requestRefund({required bool hotel, required int id, required int idRound, required String reason}) =>
      _send('POST', '/dinas_request/${hotel ? 'hotel' : 'transport'}/cancellation', {'id': id, 'id_round': idRound, 'reason': reason});

  /// Reschedule tiket issued: atasan menyetujui, lalu OM. Lihat docs/handover/2026-11-04-business-trip-ess-backend-needs.md.
  Future<(bool, DinasDetail?, String)> requestReschedule({required bool hotel, required Map<String, dynamic> body}) => _send('POST', '/dinas_request/${hotel ? 'hotel' : 'transport'}/reschedule', body);

  /// Tarik perubahan pada baris Booked. Penawaran lama lalu harus diterima lagi.
  Future<(bool, DinasDetail?, String)> withdrawChange({required bool hotel, required int id, required int idRound, required int offerVersion, required String reason}) =>
      _send('PATCH', '/dinas_request/${hotel ? 'hotel' : 'transport'}/change/withdraw', {'id': id, 'id_round': idRound, 'offer_version': offerVersion, 'reason': reason});

  /// Terima atau tolak booking dari OM. Alasan wajib saat menolak.
  Future<(bool, DinasDetail?, String)> decideBooking({required bool hotel, required int id, required int idRound, required int offerVersion, required bool accept, String? reason}) =>
      _send('PATCH', '/dinas_request/${hotel ? 'hotel' : 'transport'}/confirm', {'id': id, 'id_round': idRound, 'offer_version': offerVersion, 'decision': accept ? 'accept' : 'reject', if (reason != null) 'reason': reason});

  Future<(bool, DinasDetail?, String)> _send(String method, String path, Map<String, dynamic> body) async {
    try {
      final r = await ClientApi().dio.request(path, data: jsonEncode(body), options: Options(method: method, contentType: 'application/json'));
      final j = json.decode(r.data);
      final data = j['data'];
      return (j['success'] == true, data is Map<String, dynamic> && data['id'] != null && data['destinations'] != null ? DinasDetail.fromJson(data) : null, j['message']?.toString() ?? '');
    } on DioException catch (e) {
      return (false, null, ClientApi.errorMessage(e));
    }
  }

  /// Mengirim permintaan pembatalan, bukan langsung membatalkan.
  Future<(bool, String)> cancel(String id, int revision, String reason) => _patch('/dinas_request/cancel', {'id': id, 'revision': revision, 'reason': reason});

  Future<(bool, String)> finish(String id, String actualReturnDate) => _patch('/dinas_request/finish', {'id': id, 'actual_return_date': actualReturnDate});

  /// Tiket / booking milik trip ini. Memeriksa pemilik di server, jadi dipakai menggantikan /getFile.
  Future<(Uint8List, String)?> file(String id, String filePath) async {
    final d = await _get('/dinas_request/file', {'id': id, 'file_path': filePath});
    if (d is! Map<String, dynamic> || d['file'] == null) return null;
    return (base64Decode(d['file'].toString()), d['file_name']?.toString() ?? filePath.split('/').last);
  }

  /// `data` dari respons sukses; null = gagal (toast sudah tampil).
  Future<dynamic> _get(String path, [Map<String, dynamic>? query, bool silent = false]) async {
    try {
      final r = await ClientApi().dio.get(path, queryParameters: query, options: _json);
      final j = json.decode(r.data);
      if (j['success'] == true) return j['data'];
      if (!silent) CustomToast.error(j['message']?.toString() ?? 'Failed to load data'.tr);
      return null;
    } on DioException catch (e) {
      if (!silent) ClientApi.handleException(e);
      return null;
    }
  }

  Future<(bool, String)> _patch(String path, Map<String, dynamic> body) async {
    try {
      final r = await ClientApi().dio.patch(path, data: jsonEncode(body), options: _json);
      final j = json.decode(r.data);
      return (j['success'] == true, j['message']?.toString() ?? '');
    } on DioException catch (e) {
      return (false, ClientApi.errorMessage(e));
    }
  }
}
