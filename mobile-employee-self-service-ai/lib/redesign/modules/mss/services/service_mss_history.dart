import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/format.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/helper/session.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/model/model_mss.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

/// Kelompok tile di tab MSS: LEAVE (cuti + izin), TRIP, CLAIM (medical). Canvas MssLeaveHistory/MssTripHistory/MssClaimHistory.
enum MssArea {
  leave('Team leave', 'Leave and permission requests from your team', [ApprovalKind.leave, ApprovalKind.permission]),
  trip('Team trips', 'Business trip requests from your team', [ApprovalKind.trip]),
  claim('Team claims', 'Medical claims from your team', [ApprovalKind.medical]);

  const MssArea(this._title, this._subtitle, this.kinds);
  final String _title;
  String get title => _title.tr;
  final String _subtitle;
  String get subtitle => _subtitle.tr;
  final List<ApprovalKind> kinds;
}

/// Satu langkah di progres permintaan ("Approved by you", "Approved by HR").
class ModelHistoryStep {
  const ModelHistoryStep(this.label, this.at, {this.note, this.done = true});

  final String label;
  final DateTime at;
  final String? note;
  final bool done;
}

/// Permintaan tim yang sudah diputuskan (canvas MssHistoryDetail). Hanya dibaca.
class ModelDecidedRequest {
  const ModelDecidedRequest({
    required this.id,
    required this.area,
    required this.name,
    this.position,
    required this.type,
    required this.headline,
    required this.rows,
    required this.status,
    required this.caption,
    required this.sentAt,
    required this.steps,
    this.attachments = const [],
    this.apiType,
  });

  final String id;
  final MssArea area;
  final String name;
  final String? position;

  /// Baris kedua kartu: "Annual leave", "Round trip · Jakarta → Surabaya", "Rawat jalan · Outpatient".
  final String type;

  /// Angka besar di detail: "2 days", "Rp 320.000", "Jakarta → Surabaya".
  final String headline;
  final List<(String, String)> rows;
  final AppStatus status;

  /// Teks kanan bawah kartu: "You approved Fri 2 Oct", "Reason: …".
  final String caption;
  final DateTime sentAt;
  final List<ModelHistoryStep> steps;
  /// Path lampiran di server (klaim medical bisa lebih dari satu file).
  final List<String> attachments;

  /// Jenis di server (cuti, izin, medical, dinas, ...): id cuti dan izin bisa sama, jadi notifikasi mencocokkan keduanya.
  final String? apiType;
}

/// Riwayat permintaan tim yang sudah diputuskan: GET /get_trn_approval_history ([ApiMssHistoryApi]).
/// Data contoh tetap ada di [DummyMssHistoryApi] (dipakai test dan `--dart-define=MSS_HISTORY_DUMMY=true`).
abstract class MssHistoryApi {
  static MssHistoryApi instance = const bool.fromEnvironment('MSS_HISTORY_DUMMY') ? DummyMssHistoryApi() : ApiMssHistoryApi();

  /// True saat data berasal dari server asli.
  static bool get isReal => instance is! DummyMssHistoryApi;

  /// Terbaru dulu. Gagal memuat → [MssHistoryException].
  Future<List<ModelDecidedRequest>> history(MssArea area);
}

/// Gagal memuat riwayat; [message] siap ditampilkan.
class MssHistoryException implements Exception {
  const MssHistoryException(this.message);
  final String message;

  @override
  String toString() => message;
}

/// GET /get_trn_approval_history?type=&page=&per_page= (spek: dokumen ESS MSS API Spec, bagian 3).
/// Teks kartu ("You approved Fri 2 Oct", "Reason: …", "waiting HR") dibuat di sini dari `status` dan `timeline`.
class ApiMssHistoryApi implements MssHistoryApi {
  /// Satu halaman cukup untuk tab History; halaman berikutnya menyusul kalau perlu.
  static const perPage = 50;

  static final _json = Options(contentType: 'application/json');

  @override
  Future<List<ModelDecidedRequest>> history(MssArea area) async {
    final types = {for (final k in area.kinds) ..._apiTypes(k)}.join(',');
    try {
      final res = await ClientApi().dio.get('/get_trn_approval_history', queryParameters: {'type': types, 'page': 1, 'per_page': perPage}, options: _json);
      return parse(res.data, area, me: Session.user?.nik);
    } on DioException catch (e) {
      throw MssHistoryException(ClientApi.errorMessage(e));
    }
  }

  /// Trip: lama (dinas), baru (dinas_request), dan permintaan pembatalannya (dinas_cancellation).
  static List<String> _apiTypes(ApprovalKind k) => switch (k) {
        ApprovalKind.leave => const ['cuti'],
        ApprovalKind.permission => const ['izin'],
        ApprovalKind.trip => const ['dinas', 'dinas_request', 'dinas_cancellation'],
        ApprovalKind.medical => const ['medical'],
        ApprovalKind.attendance => const ['attendance'],
      };

  /// Langkah timeline business trip baru ke nama yang sudah dipakai di sini:
  /// superior_* = keputusan atasan (approved / rejected), om_* = Office Management.
  static String? _stepName(String? s) => switch (s) {
        'superior_approved' || 'cancellation_approved' => 'approved',
        // Atasan sudah setuju di langkah sebelumnya; ini jawaban OM, dengan alasannya di note.
        'cancellation_om_denied' => 'om_denied',
        'superior_rejected' || 'cancellation_rejected' => 'rejected',
        'cancellation_requested' => 'sent',
        'om_approved' => 'approved_om',
        'om_rejected' => 'rejected_om',
        _ => s,
      };

  /// Dipisah supaya bisa diuji tanpa server. [me] = NIK leader yang login (untuk "you").
  static List<ModelDecidedRequest> parse(dynamic body, MssArea area, {String? me}) {
    final dynamic r;
    try {
      r = body is String ? json.decode(body) : body;
    } catch (_) {
      throw MssHistoryException('The server sent something the app cannot read'.tr);
    }
    if (r is! Map) throw MssHistoryException('The server sent something the app cannot read'.tr);
    if (r['success'] != true) {
      final m = asString(r['message'])?.trim() ?? '';
      throw MssHistoryException(m.isEmpty ? 'Failed to load history'.tr : m);
    }
    final list = r['data'] is List ? r['data'] as List : const [];
    final out = [
      for (final j in list.whereType<Map>()) fromJson(j.cast<String, dynamic>(), area, me: me),
    ]..sort((a, b) => b.sentAt.compareTo(a.sentAt));
    return out;
  }

  static AppStatus _status(String? s) => switch ((s ?? '').toLowerCase()) {
        'approved' || 'om_denied' => AppStatus.approved,
        'approved_leader' => AppStatus.approvedLeader,
        'approved_hr' => AppStatus.approvedHr,
        'rejected' => AppStatus.rejected,
        'rejected_hr' => AppStatus.rejectedHr,
        'canceled' || 'cancelled' => AppStatus.canceled,
        _ => AppStatus.pending,
      };

  static ModelDecidedRequest fromJson(Map<String, dynamic> j, MssArea area, {String? me}) {
    final a = ModelApprovalItem.fromJson(j);
    final status = _status(asString(j['status']));
    final name = a.nama ?? a.nik ?? '-';
    final first = name.split(' ').first;
    final sent = Format.parse(a.requestDate) ?? DateTime.now();
    // Hanya medical dan kehadiran yang masih perlu approval HR setelah atasan; cuti/izin/dinas selesai di "approved".
    final waitsHr = a.type == 'medical' || a.type == 'attendance';
    // Business trip baru: "approved_leader" = atasan sudah setuju, menunggu Office Management.
    final waitsOm = a.isDinasRequest;

    // Timeline: langkah "sent" yang terkirim dobel dari server cukup ditampilkan sekali.
    final seen = <String>{};
    final timeline = [
      for (final t in (j['timeline'] as List? ?? const []).whereType<Map>())
        if (seen.add('${t['step']}|${t['at']}')) {...t.cast<String, dynamic>(), 'step': _stepName(asString(t['step']))},
    ];
    String who(Map<String, dynamic> t) {
      final nik = asString(t['by_nik']);
      if (me != null && nik == me) return 'you'.tr;
      if (nik != null && nik == a.nik) return first;
      final n = asString(t['by_name'])?.trim();
      return (n == null || n.isEmpty || n == 'Unknown') ? 'someone'.tr : n;
    }

    final steps = <ModelHistoryStep>[
      for (final t in timeline)
        ModelHistoryStep(
          switch (asString(t['step'])) {
            'sent' => 'Sent by @value'.trWith({'value': who(t)}),
            'approved' => 'Approved by @value'.trWith({'value': who(t)}),
            'approved_final' => 'Final approval by @value'.trWith({'value': who(t)}),
            'rejected' => 'Rejected by @value'.trWith({'value': who(t)}),
            'approved_hr' => 'Approved by HR'.tr,
            'rejected_hr' => 'Rejected by HR'.tr,
            'approved_om' => 'Approved by Office Management'.tr,
            'rejected_om' => 'Rejected by Office Management'.tr,
            'om_denied' => 'Office Management could not cancel'.tr,
            'canceled' => 'Canceled by @value'.trWith({'value': who(t)}),
            final other => other ?? '-',
          },
          Format.parse(asString(t['at'])) ?? sent,
          note: asString(t['note'])?.trim().isEmpty ?? true ? null : asString(t['note'])!.trim(),
        ),
      if (status == AppStatus.approved && waitsHr) ModelHistoryStep('Waiting for HR'.tr, DateTime.now(), done: false),
      if (status == AppStatus.approvedLeader) ModelHistoryStep(waitsOm ? 'Waiting for Office Management'.tr : 'Waiting for unpaid leave approval'.tr, DateTime.now(), done: false),
    ];

    final decided = timeline.lastWhere((t) => asString(t['step']) != 'sent', orElse: () => const {});
    final note = asString(decided['note'])?.trim();
    final when = Format.parse(asString(decided['at']));
    final day = when == null ? '' : ' ${DateFormat('EEE d MMM').format(when)}';
    final caption = switch (status) {
      AppStatus.rejected || AppStatus.rejectedHr when (note ?? '').isNotEmpty => 'Reason: @note'.trWith({'note': '$note'}),
      AppStatus.canceled => ['Canceled by @value'.trWith({'value': who(decided)}), if ((note ?? '').isNotEmpty) note!.toLowerCase()].join(' · '),
      AppStatus.approved when waitsHr => 'Approved by @value@day · waiting HR'.trWith({'value': who(_step(timeline, 'approved')), 'day': day}),
      AppStatus.approved => 'Approved by @value@day'.trWith({'value': who(_step(timeline, 'approved_final').isEmpty ? _step(timeline, 'approved') : _step(timeline, 'approved_final')), 'day': day}),
      AppStatus.approvedLeader => 'Approved by @value@day · @value2'.trWith({'value': who(_step(timeline, 'approved')), 'day': day, 'value2': waitsOm ? 'waiting Office Management'.tr : 'waiting unpaid leave approval'.tr}),
      AppStatus.approvedHr => 'Approved by @value@value2'.trWith({'value': who(_step(timeline, 'approved')), 'value2': _dayOf(_step(timeline, 'approved'))}),
      AppStatus.rejected => 'Rejected by @value@day'.trWith({'value': who(decided), 'day': day}),
      AppStatus.rejectedHr => 'Rejected by HR@day'.trWith({'day': day}),
      _ => status.label,
    };

    final (type, headline, rows) = _describe(a);
    return ModelDecidedRequest(
      id: a.id ?? '',
      area: area,
      name: name,
      position: asString(j['jabatan']) == 'Unknown' ? null : asString(j['jabatan']),
      type: type,
      headline: headline,
      rows: rows,
      status: status,
      // Dicocokkan dengan teks yang sudah diterjemahkan ("Disetujui oleh Anda"), bukan kalimat Inggris
      caption: caption
          .replaceFirst(RegExp('^${RegExp.escape('Approved by you'.tr)}(?=\$|[ ·])'), 'You approved'.tr)
          .replaceFirst(RegExp('^${RegExp.escape('Rejected by you'.tr)}(?=\$|[ ·])'), 'You rejected'.tr),
      sentAt: sent,
      steps: steps,
      attachments: a.image,
      apiType: a.type,
    );
  }

  static Map<String, dynamic> _step(List<Map<String, dynamic>> t, String step) => t.lastWhere((x) => asString(x['step']) == step, orElse: () => const {});

  static String _dayOf(Map<String, dynamic> t) {
    final d = Format.parse(asString(t['at']));
    return d == null ? '' : ' ${DateFormat('EEE d MMM').format(d)}';
  }

  /// (baris kedua kartu, angka besar di detail, baris detail) per jenis permintaan.
  static (String, String, List<(String, String)>) _describe(ModelApprovalItem a) {
    final dates = Format.dateRange(a.startDate, a.endDate);
    final reason = (a.deskripsi ?? '').trim();
    switch (a.kind) {
      case ApprovalKind.trip:
        final route = a.route ?? '-';
        if (a.isDinasCancellation) {
          return (
            'Cancellation · @route'.trWith({'route': route}),
            route,
            [('Cancel'.tr, 'Whole trip'.tr), ('Dates'.tr, dates), if ((a.requestReason ?? '').isNotEmpty) ('Reason'.tr, a.requestReason!)],
          );
        }
        return (
          [a.activityName, route].whereType<String>().where((s) => s.isNotEmpty).join(' · '),
          route,
          [('Dates'.tr, dates), if ((a.purpose ?? '').isNotEmpty) ('Purpose'.tr, a.purpose!), if (reason.isNotEmpty) ('Notes'.tr, reason)],
        );
      case ApprovalKind.medical:
        final amount = Format.rupiah(a.claimAmount);
        return (
          a.claimType ?? a.activityName ?? 'Medical Claim'.tr,
          amount,
          [
            if ((a.namaKeluarga ?? '').isNotEmpty) ('For'.tr, a.namaKeluarga!),
            if ((a.diagnosa ?? '').isNotEmpty) ('Diagnosis'.tr, a.diagnosa!),
            if (medicalStayOf(a) case final stay?) ('Stay'.tr, stay),
            ('Amount'.tr, amount),
          ],
        );
      default:
        final s = Format.parse(a.startDate), e = Format.parse(a.endDate);
        final hourly = (a.startTime ?? '').isNotEmpty && (a.endTime ?? '').isNotEmpty;
        final days = s == null ? null : (e ?? s).difference(s).inDays + 1;
        final duration = hourly
            ? '${a.startTime!.substring(0, 5)} – ${a.endTime!.substring(0, 5)}'
            : days == null
                ? '-'
                : (days == 1 ? '1 day'.tr : '@days days'.trWith({'days': '$days'}));
        return (
          a.activityName ?? a.kind.label,
          duration,
          [('Dates'.tr, hourly ? '$dates · $duration' : dates), if (!hourly) ('Duration'.tr, duration), if (reason.isNotEmpty) ('Reason'.tr, reason)],
        );
    }
  }
}

/// Data contoh dari canvas (Dewi Safitri, Joko Susilo, …).
class DummyMssHistoryApi implements MssHistoryApi {
  @override
  Future<List<ModelDecidedRequest>> history(MssArea area) async {
    // Tanggal tetap seperti canvas (Okt/Sep 2026), supaya tanggal di kartu dan keterangan selalu cocok.
    DateTime d(int month, int day, [int h = 9, int m = 0]) => DateTime(2026, month, day, h, m);

    List<ModelHistoryStep> steps(String who, DateTime sent, AppStatus s, {String? reason, String? hrNote}) => [
          ModelHistoryStep('Sent by @value'.trWith({'value': who.split(' ').first}), sent),
          if (s == AppStatus.canceled)
            ModelHistoryStep('Canceled by @value'.trWith({'value': who.split(' ').first}), sent.add(const Duration(days: 1)), note: reason)
          else if (s == AppStatus.rejected)
            ModelHistoryStep('Rejected by you'.tr, sent.add(const Duration(hours: 3)), note: reason)
          else ...[
            ModelHistoryStep('Approved by you'.tr, sent.add(const Duration(hours: 2, minutes: 25))),
            if (s == AppStatus.approvedHr) ModelHistoryStep('Approved by HR'.tr, sent.add(const Duration(hours: 6)), note: hrNote),
            if (s == AppStatus.rejectedHr) ModelHistoryStep('Rejected by HR'.tr, sent.add(const Duration(hours: 6)), note: reason),
            if (s == AppStatus.approved) ModelHistoryStep('Waiting for HR'.tr, sent.add(const Duration(hours: 2, minutes: 25)), done: false),
          ],
        ];

    ModelDecidedRequest r(String id, String name, String pos, String type, String headline, List<(String, String)> rows, AppStatus s, String caption, DateTime sent,
            {String? reason, String? hrNote, bool file = false}) =>
        ModelDecidedRequest(
          id: id,
          area: area,
          name: name,
          position: pos,
          type: type,
          headline: headline,
          rows: rows,
          status: s,
          caption: caption,
          sentAt: sent,
          steps: steps(name, sent, s, reason: reason, hrNote: hrNote),
          attachments: file ? const ['receipt.jpg'] : const [],
        );

    switch (area) {
      case MssArea.leave:
        return [
          r('l1', 'Dewi Safitri'.tr, 'Staff Finance'.tr, 'Annual leave'.tr, '2 days'.tr, [('Dates'.tr, 'Mon 5 – Tue 6 Oct'.tr), ('Duration'.tr, '2 days'.tr), ('Reason'.tr, 'Family event in Medan'.tr)], AppStatus.approvedHr,
              'You approved Fri 2 Oct'.tr, d(10, 2, 9, 15),
              hrNote: 'leave balance updated'.tr, file: true),
          r('l2', 'Joko Susilo'.tr, 'Field Supervisor'.tr, 'Sick leave'.tr, '1 day'.tr, [('Dates'.tr, 'Thu 1 Oct'.tr), ('Duration'.tr, '1 day'.tr)], AppStatus.approved, 'You approved Thu 1 Oct · waiting HR'.tr, d(10, 1, 7, 30)),
          r('l3', 'Rudi Hartono'.tr, 'Foreman'.tr, 'Permission · hourly'.tr, '3 hours'.tr, [('Dates'.tr, 'Fri 2 Oct · 13:00 – 16:00'.tr), ('Duration'.tr, '3 hours'.tr)], AppStatus.rejected,
              'Reason: team short that afternoon'.tr, d(10, 2, 10),
              reason: 'Team short that afternoon'.tr),
          r('l4', 'Andi Pratama'.tr, 'Field Supervisor'.tr, 'Annual leave'.tr, '3 days'.tr, [('Dates'.tr, 'Mon 21 – Wed 23 Sep'.tr), ('Duration'.tr, '3 days'.tr)], AppStatus.canceled, 'Canceled by Andi'.tr, d(9, 18)),
          r('l5', 'Hendra Wijaya'.tr, 'Assistant Manager'.tr, 'Annual leave'.tr, '1 day'.tr, [('Dates'.tr, 'Mon 14 Sep'.tr), ('Duration'.tr, '1 day'.tr)], AppStatus.rejectedHr, 'Reason: no balance left'.tr, d(9, 10),
              reason: 'No balance left'.tr),
        ];
      case MssArea.trip:
        return [
          r('t1', 'Dewi Safitri'.tr, 'Staff Finance'.tr, 'Round trip · Jakarta → Surabaya'.tr, 'Jakarta → Surabaya'.tr,
              [('Dates'.tr, 'Tue 6 – Thu 8 Oct'.tr), ('Purpose'.tr, 'Payroll system training'.tr), ('Includes'.tr, 'Transport · Hotel'.tr)], AppStatus.approvedHr, 'You approved Thu 1 Oct'.tr, d(10, 1)),
          r('t2', 'Andi Pratama'.tr, 'Field Supervisor'.tr, 'Single trip · Jakarta → Bandung'.tr, 'Jakarta → Bandung'.tr, [('Dates'.tr, 'Thu 8 Oct'.tr), ('Purpose'.tr, 'Vendor meeting'.tr)], AppStatus.approved,
              'You approved Mon 5 Oct · waiting HR'.tr, d(10, 5)),
          r('t3', 'Joko Susilo'.tr, 'Field Supervisor'.tr, 'Round trip · Medan → Pekanbaru'.tr, 'Medan → Pekanbaru'.tr, [('Dates'.tr, 'Tue 22 – Thu 24 Sep'.tr), ('Purpose'.tr, 'Estate visit'.tr)], AppStatus.rejected,
              'Reason: do it by video call'.tr, d(9, 18),
              reason: 'Do it by video call'.tr),
          r('t4', 'Rudi Hartono'.tr, 'Foreman'.tr, 'Multi trip · Jakarta → Surabaya → Bali'.tr, 'Jakarta → Bali'.tr, [('Dates'.tr, '15 – 18 Sep'.tr), ('Purpose'.tr, 'Regional HR forum'.tr)], AppStatus.canceled,
              'Canceled by Rudi · event postponed'.tr, d(9, 10),
              reason: 'Event postponed'.tr),
        ];
      case MssArea.claim:
        return [
          r('c1', 'Dewi Safitri'.tr, 'Staff Finance'.tr, 'Rawat jalan · Outpatient'.tr, 'Rp 320.000'.tr, [('For'.tr, 'Self · receipt 28 Sep'.tr), ('Diagnosis'.tr, 'Migraine'.tr), ('Amount'.tr, 'Rp 320.000'.tr)], AppStatus.approvedHr,
              'You approved Thu 1 Oct'.tr, d(10, 1),
              file: true),
          r('c2', 'Rudi Hartono'.tr, 'Foreman'.tr, 'Rawat inap · Inpatient'.tr, 'Rp 4.200.000'.tr, [('For'.tr, 'Spouse · 18 Sep'.tr), ('Diagnosis'.tr, 'Dengue fever'.tr), ('Amount'.tr, 'Rp 4.200.000'.tr)], AppStatus.approved,
              'You approved Fri 2 Oct · waiting HR'.tr, d(10, 2),
              file: true),
          r('c3', 'Joko Susilo'.tr, 'Field Supervisor'.tr, 'Kacamata · Glasses'.tr, 'Rp 750.000'.tr, [('For'.tr, 'Self · 10 Sep'.tr), ('Amount'.tr, 'Rp 750.000'.tr)], AppStatus.rejectedHr, 'Reason: over yearly limit'.tr, d(9, 12),
              reason: 'Over yearly limit'.tr),
          r('c4', 'Hendra Wijaya'.tr, 'Assistant Manager'.tr, 'Rawat jalan · Outpatient'.tr, 'Rp 210.000'.tr, [('For'.tr, 'Child · 3 Sep'.tr), ('Amount'.tr, 'Rp 210.000'.tr)], AppStatus.rejected, 'Reason: receipt not readable'.tr, d(9, 5),
              reason: 'Receipt not readable'.tr),
        ];
    }
  }
}
