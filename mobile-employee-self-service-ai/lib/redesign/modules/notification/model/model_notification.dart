import 'package:get/get.dart' show Trans;
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';

/// Satu notifikasi dari GET /notification (inbox api-ess, satu baris notification_recipient).
/// Teks (title, subtitle, description) sudah dirakit server, sama dengan isi push FCM.
class ModelNotification {
  ModelNotification({
    required this.id,
    required this.title,
    required this.subtitle,
    required this.time,
    this.description,
    this.context = general,
    this.contextId,
    this.senderName,
    this.readAt,
    this.raw = const {},
  });

  /// payload.type untuk notifikasi yang bukan tentang transaksi (pengumuman).
  static const general = 'general';

  /// context untuk event business trip dari GET /dinas_notification.
  static const trip = 'dinas_request';

  /// Id event trip dan id inbox biasa datang dari tabel berbeda, jadi bisa sama.
  static const _tripPrefix = 'dinas:';

  /// Id di app untuk satu event trip.
  static String tripKey(Object? id) => '$_tripPrefix$id';

  /// Id server dari [tripKey]; null kalau ini bukan event trip.
  static int? tripEventId(String id) => id.startsWith(_tripPrefix) ? int.tryParse(id.substring(_tripPrefix.length)) : null;

  /// id notifikasi: dipakai PATCH /notification/{id}/read dan DELETE /notification/{id}.
  final String id;
  final String title;
  final String subtitle;

  /// "Alasan: ..." saat ditolak/dibatalkan dengan alasan.
  final String? description;
  final DateTime time;

  /// payload.type: cuti, izin, dinas, medical, attendance, transport, akomodasi, ptk, atau general.
  final String context;

  /// payload.id: id transaksinya (null untuk general).
  final String? contextId;
  final String? senderName;
  final DateTime? readAt;

  /// JSON dari server, disimpan apa adanya di HP.
  final Map<String, dynamic> raw;

  bool get read => readAt != null;

  /// Event trip tidak punya DELETE di server: hilang sendiri 7 hari setelah dibaca.
  bool get canDelete => context != trip;

  ModelNotification copyWith({DateTime? readAt}) => ModelNotification(
      id: id,
      title: title,
      subtitle: subtitle,
      time: time,
      description: description,
      context: context,
      contextId: contextId,
      senderName: senderName,
      readAt: readAt ?? this.readAt,
      raw: {...raw, 'is_read': (readAt ?? this.readAt) != null, 'read_at': (readAt ?? this.readAt)?.toIso8601String()});

  /// Null kalau barisnya tidak lengkap (tanpa id atau waktu).
  static ModelNotification? tryParse(Map<String, dynamic> j) {
    final id = asString(j['id']);
    final time = DateTime.tryParse(j['created_at']?.toString() ?? '');
    if (id == null || id.isEmpty || time == null) return null;
    final p = j['payload'] is Map ? (j['payload'] as Map).cast<String, dynamic>() : const <String, dynamic>{};
    String? text(Object? v) => (v?.toString().trim() ?? '').isEmpty ? null : v.toString().trim();
    return ModelNotification(
      id: id,
      title: text(j['title']) ?? '',
      subtitle: text(j['subtitle']) ?? '',
      description: text(j['description']),
      time: time,
      context: (text(p['type']) ?? general).toLowerCase(),
      contextId: text(p['id']),
      senderName: text(j['sender_name']),
      readAt: j['is_read'] == true || j['read_at'] != null ? (DateTime.tryParse(j['read_at']?.toString() ?? '') ?? time) : null,
      raw: j,
    );
  }

  /// Satu baris GET /dinas_notification. change dan next_action adalah teks server; jangan dipakai untuk logika.
  /// Server hanya mengirim read true/false, jadi waktu baca dari HP; tanpa itu dihitung dari waktu event.
  static ModelNotification? tryParseTrip(Map<String, dynamic> j) {
    final id = asInt(j['id']);
    final time = DateTime.tryParse(j['created_at']?.toString() ?? '');
    if (id == null || time == null) return null;
    String? text(Object? v) => (v?.toString().trim() ?? '').isEmpty ? null : v.toString().trim();
    return ModelNotification(
      id: tripKey(id),
      title: text(j['change']) ?? 'Business trip update'.tr,
      subtitle: [text(j['id_dinas']), text(j['route'])].whereType<String>().join(' · '),
      description: text(j['next_action']),
      time: time,
      context: trip,
      contextId: text(j['id_dinas']),
      readAt: j['read'] == true ? (DateTime.tryParse(j['read_at']?.toString() ?? '') ?? time) : null,
      raw: j,
    );
  }
}
