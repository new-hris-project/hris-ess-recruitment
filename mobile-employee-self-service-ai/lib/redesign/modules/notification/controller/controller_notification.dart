import 'dart:async';

import 'package:get/get.dart';
import 'package:hive_flutter/hive_flutter.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/model/model_leave.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/model/model_notification.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/services/service_notification.dart';

/// Penyimpanan di HP (kunci–nilai). Hive di aplikasi, memori di test. Sama polanya dengan InformanceKeyValue.
abstract class NotificationKeyValue {
  dynamic get(String key);
  Future<void> put(String key, dynamic value);
  Future<void> clear();
}

class HiveNotificationKeyValue implements NotificationKeyValue {
  static const boxName = 'notifications';
  Box get _box => Hive.box(boxName);

  static Future<void> open() async {
    if (!Hive.isBoxOpen(boxName)) await Hive.openBox(boxName);
  }

  @override
  dynamic get(String key) => _box.get(key);
  @override
  Future<void> put(String key, dynamic value) => _box.put(key, value);
  @override
  Future<void> clear() => _box.clear();
}

class MemoryNotificationKeyValue implements NotificationKeyValue {
  final _m = <String, dynamic>{};
  @override
  dynamic get(String key) => _m[key];
  @override
  Future<void> put(String key, dynamic value) async => _m[key] = value;
  @override
  Future<void> clear() async => _m.clear();
}


/// Notifikasi dari inbox api-ess (GET /notification) dan event business trip (GET /dinas_notification),
/// satu daftar tanpa grup, terbaru dulu.
/// Disimpan di Hive supaya layar langsung tampil tanpa loading dan tetap ada tanpa sinyal.
/// Baca dan hapus langsung berlaku di HP; yang gagal terkirim (tanpa sinyal) dikirim ulang saat sinkron berikutnya.
/// Hari libur (GET /get_holiday) juga disimpan di sini untuk layar Holidays dan Home.
class ControllerNotification extends GetxController {
  ControllerNotification({NotificationKeyValue? kv, NotificationSource? source, DateTime Function()? clock})
      : kv = kv ?? HiveNotificationKeyValue(),
        _source = source,
        _clock = clock ?? DateTime.now;

  static ControllerNotification get to =>
      Get.isRegistered<ControllerNotification>() ? Get.find<ControllerNotification>() : Get.put(ControllerNotification(), permanent: true);

  /// Yang sudah dibaca tetap tampil sekian hari, lalu hilang dari layar.
  static const keepRead = Duration(days: 7);

  /// Lama toast "Notification deleted · Undo": DELETE baru dikirim setelah ini.
  static const undoWindow = Duration(seconds: 4);

  final NotificationKeyValue kv;
  final NotificationSource? _source;
  final DateTime Function() _clock;
  NotificationSource get source => _source ?? NotificationSource.instance;

  /// Notifikasi yang tampil, terbaru dulu (yang dihapus dan yang dibaca lebih dari 7 hari tidak ikut).
  final items = <ModelNotification>[].obs;

  /// Hari libur terakhir yang diunduh (untuk layar Holidays dan Home), urut tanggal.
  final holidays = <ModelHoliday>[].obs;
  final lastSync = Rxn<DateTime>();
  final syncing = false.obs;

  /// Hapus yang masih menunggu Undo: id → timer pengirim DELETE.
  final _deleting = <String, Timer>{};

  int get unread => items.where((n) => !n.read).length;

  @override
  void onInit() {
    _load();
    super.onInit();
  }

  @override
  void onClose() {
    for (final t in _deleting.values) {
      t.cancel();
    }
    super.onClose();
  }

  // ---- penyimpanan ----
  // owner: NIK pemilik data · inbox: baris GET /notification · trip_inbox: baris GET /dinas_notification ·
  // pending_read / pending_delete: id yang belum terkirim ·
  // holidays: data libur mentah · last_sync.

  List<Map<String, dynamic>> get _inbox => [for (final e in kv.get('inbox') as List? ?? const []) if (e is Map) e.cast<String, dynamic>()];

  List<Map<String, dynamic>> get _tripInbox => [for (final e in kv.get('trip_inbox') as List? ?? const []) if (e is Map) e.cast<String, dynamic>()];

  Set<String> _ids(String key) => {for (final e in kv.get(key) as List? ?? const []) '$e'};

  Future<void> _putIds(String key, Set<String> ids) => kv.put(key, ids.toList());

  void _load() {
    holidays.value = _parseHolidays(kv.get('holidays') as List?);
    final t = kv.get('last_sync');
    lastSync.value = t is String ? DateTime.tryParse(t) : null;
    _publish();
  }

  /// Bentuk daftar dari inbox di HP, tanpa yang dihapus atau dibaca lebih dari 7 hari.
  void _publish() {
    final now = _clock();
    final deleted = {..._ids('pending_delete'), ..._deleting.keys};
    items.value = [
      for (final n in [..._inbox.map(ModelNotification.tryParse), ..._tripInbox.map(ModelNotification.tryParseTrip)])
        if (n != null && !deleted.contains(n.id) && (n.readAt == null || now.difference(n.readAt!) < keepRead)) n,
    ]..sort((a, b) => b.time.compareTo(a.time));
  }

  /// Tandai [ids] dibaca di HP (inbox dan antrian kirim ulang).
  Future<void> _readLocal(Set<String> ids) async {
    final at = _clock().toIso8601String();
    await kv.put('inbox', [
      for (final j in _inbox) ids.contains('${j['id']}') && j['read_at'] == null && j['is_read'] != true ? {...j, 'is_read': true, 'read_at': at} : j,
    ]);
    await kv.put('trip_inbox', [
      for (final j in _tripInbox) ids.contains(ModelNotification.tripKey(j['id'])) && j['read'] != true ? {...j, 'read': true, 'read_at': at} : j,
    ]);
    await _putIds('pending_read', {..._ids('pending_read'), ...ids});
    _publish();
  }

  Future<void> _sent(String key, Iterable<String> ids) => _putIds(key, _ids(key)..removeAll(ids));

  // ---- pemilik data ----

  String? get owner => kv.get('owner') as String?;

  /// Saat login: user lain → data notifikasi user sebelumnya dihapus.
  Future<void> bindUser(String nik) async {
    if (owner != null && owner != nik) await kv.clear();
    await kv.put('owner', nik);
    _load();
  }

  // ---- aksi user (langsung berlaku di HP, server menyusul) ----

  Future<void> markRead(ModelNotification n) async {
    if (n.read) return;
    await _readLocal({n.id});
    if (await source.markRead(n.id)) await _sent('pending_read', [n.id]);
  }

  /// Tandai semua dibaca. Mengembalikan jumlah yang berubah.
  Future<int> markAllRead() async {
    final ids = {for (final n in items) if (!n.read) n.id};
    if (ids.isEmpty) return 0;
    await _readLocal(ids);
    if (await source.markAllRead()) await _sent('pending_read', ids);
    return ids.length;
  }

  /// Hilang dari layar sekarang; DELETE dikirim setelah [undoWindow] kalau tidak di-Undo.
  void delete(ModelNotification n) {
    _deleting.remove(n.id)?.cancel();
    _deleting[n.id] = Timer(undoWindow, () => _sendDelete(n.id));
    _publish();
  }

  void undoDelete(ModelNotification n) {
    _deleting.remove(n.id)?.cancel();
    _publish();
  }

  Future<void> _sendDelete(String id) async {
    _deleting.remove(id);
    await _putIds('pending_delete', {..._ids('pending_delete'), id});
    if (await source.delete(id)) {
      await _sent('pending_delete', [id]);
      await kv.put('inbox', [for (final j in _inbox) if ('${j['id']}' != id) j]);
    }
    _publish();
  }

  // ---- sinkron dengan API (di belakang layar) ----

  /// Batas satu sinkron: request yang tersangkut tidak boleh menahan pull to refresh berikutnya.
  static const syncTimeout = Duration(seconds: 20);

  Future<void>? _running;
  bool _again = false;

  /// Ambil data terbaru. Bagian yang gagal (tanpa sinyal) tetap memakai data lama di HP.
  /// Dipanggil saat sinkron lain masih berjalan (pull to refresh, push masuk): ditunggu, lalu diambil sekali lagi,
  /// supaya data yang baru masuk ikut terambil.
  Future<void> sync() {
    if (_running != null) {
      _again = true;
      return _running!;
    }
    return _running = _syncLoop();
  }

  Future<void> _syncLoop() async {
    syncing.value = true;
    try {
      do {
        _again = false;
        try {
          await _retryPending().timeout(syncTimeout);
          await _apply(await source.fetch().timeout(syncTimeout));
        } on TimeoutException {
          // Tanpa sinyal yang jelas: data lama di HP tetap dipakai.
        }
      } while (_again);
    } finally {
      _running = null;
      syncing.value = false;
    }
  }

  /// Kirim ulang baca/hapus yang dulu gagal (tanpa sinyal).
  Future<void> _retryPending() async {
    for (final id in _ids('pending_delete')) {
      if (await source.delete(id)) await _sent('pending_delete', [id]);
    }
    for (final id in _ids('pending_read')) {
      if (await source.markRead(id)) await _sent('pending_read', [id]);
    }
  }

  Future<void> _apply(NotificationSnapshot snap) async {
    final now = _clock();
    if (snap.holidays != null) {
      await kv.put('holidays', snap.holidays);
      holidays.value = _parseHolidays(snap.holidays);
    }
    if (snap.inbox != null) {
      // Yang dibaca di HP tapi belum sampai di server tetap dianggap dibaca.
      final pending = _ids('pending_read');
      final local = {for (final j in _inbox) '${j['id']}': j['read_at']};
      await kv.put('inbox', [
        for (final j in snap.inbox!)
          if (pending.contains('${j['id']}') && j['read_at'] == null) {...j, 'is_read': true, 'read_at': local['${j['id']}'] ?? now.toIso8601String()} else j,
      ]);
    }
    if (snap.tripInbox != null) {
      // Server tidak mengirim waktu baca: waktu dari HP dipertahankan, supaya hitungan 7 hari tetap jalan.
      final pending = _ids('pending_read');
      final local = {for (final j in _tripInbox) '${j['id']}': j['read_at']};
      await kv.put('trip_inbox', [
        for (final j in snap.tripInbox!)
          {...j, 'read_at': local['${j['id']}'], if (pending.contains(ModelNotification.tripKey(j['id']))) 'read': true},
      ]);
    }
    lastSync.value = now;
    await kv.put('last_sync', now.toIso8601String());
    _publish();
  }

  // ---- Holidays ----

  static List<ModelHoliday> _parseHolidays(List? rows) => [
        for (final r in rows ?? const [])
          if (r is Map)
            if (ModelHoliday.fromJson(r.cast<String, dynamic>()) case final h when h.date != null) h,
      ]..sort((a, b) => a.date!.compareTo(b.date!));
}
