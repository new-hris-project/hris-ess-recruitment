import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/model/model_notification.dart';

/// Data dari server. Null = gagal diambil (tidak ada sinyal / server menolak): data lama di HP tetap dipakai.
class NotificationSnapshot {
  const NotificationSnapshot({this.inbox, this.tripInbox, this.holidays});

  /// GET /notification: baris inbox, terbaru dulu.
  final List<Map<String, dynamic>>? inbox;

  /// GET /dinas_notification: event business trip untuk user ini, terbaru dulu.
  final List<Map<String, dynamic>>? tripInbox;

  /// GET /get_holiday (trn_hari_libur), untuk layar Holidays dan Home.
  final List<Map<String, dynamic>>? holidays;
}

/// Sumber notifikasi: inbox api-ess (/notification) dan hari libur.
abstract class NotificationSource {
  static NotificationSource instance = ApiNotificationSource();

  Future<NotificationSnapshot> fetch();

  /// PATCH /notification/{id}/read, atau /dinas_notification/read untuk event trip. true = berhasil.
  Future<bool> markRead(String id);

  /// PATCH /notification/read_all dan /dinas_notification/read.
  Future<bool> markAllRead();

  /// DELETE /notification/{id}: hilang dari inbox user ini saja.
  Future<bool> delete(String id);
}

/// Dipanggil di belakang layar: gagal tidak menampilkan toast (beda dengan service modul lain).
class ApiNotificationSource implements NotificationSource {
  static final _json = Options(contentType: 'application/json');

  /// Inbox diambil semuanya (tanpa halaman di layar). Server memberi paling banyak 100 per halaman;
  /// [_maxPages] hanya pengaman kalau ada data lama yang menumpuk.
  static const _perPage = 100;
  static const _maxPages = 5;

  @override
  Future<NotificationSnapshot> fetch() async {
    final r = await Future.wait<Object?>([_inbox(), _body('/get_holiday'), _tripInbox()]);
    final holidays = r[1] is Map ? (r[1] as Map)['data'] : null;
    return NotificationSnapshot(inbox: r[0] as List<Map<String, dynamic>>?, tripInbox: r[2] as List<Map<String, dynamic>>?, holidays: _maps(holidays));
  }

  Future<List<Map<String, dynamic>>?> _inbox() async {
    final out = <Map<String, dynamic>>[];
    for (var page = 1; page <= _maxPages; page++) {
      final body = await _body('/notification', query: {'page': page, 'limit': _perPage});
      final rows = body is Map ? _maps(body['data']) : null;
      if (rows == null) return page == 1 ? null : out;
      out.addAll(rows);
      if (body is! Map || body['next_page_url'] == null || rows.length < _perPage) break;
    }
    return out;
  }

  /// Server memberi 20 event per halaman.
  Future<List<Map<String, dynamic>>?> _tripInbox() async {
    final out = <Map<String, dynamic>>[];
    for (var page = 1; page <= _maxPages; page++) {
      final body = await _body('/dinas_notification', query: {'page': page});
      final rows = body is Map ? _maps(body['data']) : null;
      if (body is! Map || rows == null) return page == 1 ? null : out;
      out.addAll(rows);
      if (page >= ((body['total_page'] as num?)?.toInt() ?? 1)) break;
    }
    return out;
  }

  /// Server menolak id berupa teks, jadi id event trip dikirim sebagai angka.
  static Map<String, dynamic> tripReadBody(int id) => {'ids': [id]};

  @override
  Future<bool> markRead(String id) {
    final trip = ModelNotification.tripEventId(id);
    if (trip != null) return _ok(() => ClientApi().dio.patch('/dinas_notification/read', data: jsonEncode(tripReadBody(trip)), options: _json));
    return _ok(() => ClientApi().dio.patch('/notification/$id/read', options: _json));
  }

  @override
  Future<bool> markAllRead() async {
    final r = await Future.wait([
      _ok(() => ClientApi().dio.patch('/notification/read_all', options: _json)),
      _ok(() => ClientApi().dio.patch('/dinas_notification/read', data: jsonEncode({'all': true}), options: _json)),
    ]);
    return r.every((ok) => ok);
  }

  @override
  Future<bool> delete(String id) => _ok(() => ClientApi().dio.delete('/notification/$id', options: _json));

  static List<Map<String, dynamic>>? _maps(Object? v) => v is List ? [for (final x in v) if (x is Map) x.cast<String, dynamic>()] : null;

  static Object? _decode(Object? data) => data is String ? json.decode(data) : data;

  /// Body JSON dari satu GET dengan success true, atau null kalau gagal.
  Future<Object?> _body(String path, {Map<String, dynamic>? query}) async {
    try {
      final res = await ClientApi().dio.get(path, queryParameters: query, options: _json);
      final body = _decode(res.data);
      if (body is Map && body['success'] == true) return body;
      debugPrint('GET $path failed: ${res.statusCode} ${res.data}');
      return null;
    } catch (e) {
      debugPrint('GET $path failed: $e');
      return null;
    }
  }

  Future<bool> _ok(Future<Response> Function() call) async {
    try {
      final body = _decode((await call()).data);
      return body is Map && body['success'] == true;
    } catch (_) {
      return false;
    }
  }
}
