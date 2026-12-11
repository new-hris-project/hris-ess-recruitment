import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart' hide Response;
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/model/model_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';

/// Endpoint MSS. Disalin dari lib/ess_new/mms/service/service_mss.dart (path dan body sama).
class ServiceMss {
  static final _json = Options(contentType: 'application/json');

  Future<ModelTeamDay?> getTeamDay(DateTime date) async {
    try {
      final responseApi = await ClientApi().dio.get('/team_activity', queryParameters: {'date': DateFormat('yyyy-MM-dd').format(date)}, options: _json);
      final result = json.decode(responseApi.data);
      if (result['success'] == true) return ModelTeamDay.fromJson((result['data'] as Map).cast<String, dynamic>());
      CustomToast.error(result['message']?.toString() ?? 'Failed to load team'.tr);
      return null;
    } on DioException catch (e) {
      ClientApi.handleException(e);
      return null;
    }
  }

  /// (menunggu persetujuan, aktivitas tim terbaru)
  Future<(List<ModelApprovalItem>, List<ModelApprovalItem>)?> getApprovals() async {
    try {
      final responseApi = await ClientApi().dio.get('/get_trn_approval', options: _json);
      final result = json.decode(responseApi.data);
      if (result['success'] == true) {
        final data = (result['data'] as Map).cast<String, dynamic>();
        List<ModelApprovalItem> parse(String k) => (data[k] as List? ?? []).map((v) => ModelApprovalItem.fromJson(v)).toList();
        final approval = parse('approval');
        final activity = parse('recent_activity');
        await _fillRequesters([...approval, ...activity]);
        return ([...approval, ...await _rescheduleApprovals()], activity);
      }
      CustomToast.error(result['message']?.toString() ?? 'Failed to load approvals'.tr);
      return null;
    } on DioException catch (e) {
      ClientApi.handleException(e);
      return null;
    }
  }

  /// Trip Employee: nama pembuatnya hanya ada di detail trip. Kalau gagal dibuka, kartunya tetap tampil tanpa nama itu.
  Future<void> _fillRequesters(List<ModelApprovalItem> items) async {
    final others = items.where((a) => a.byOtherRequester).toList();
    final trips = await Future.wait(others.map((a) => a.tripId).whereType<String>().toSet().map(_tripOrNull));
    final byId = {for (final t in trips.whereType<DinasDetail>()) t.id: t};
    for (final a in others) {
      a.requesterName = byId[a.tripId]?.requesterName;
    }
  }

  /// Reschedule yang menunggu saya. Diam saat gagal, supaya approval lain tetap tampil.
  Future<List<ModelApprovalItem>> _rescheduleApprovals() async {
    try {
      final rows = <Map<String, dynamic>>[];
      var page = 1, last = 1;
      do {
        final responseApi = await ClientApi().dio.get('/dinas_request/reschedule/approvals', queryParameters: {'page': page}, options: _json);
        final result = json.decode(responseApi.data);
        if (result['success'] != true) return const [];
        rows.addAll((result['data'] as List? ?? []).whereType<Map>().map((e) => e.cast<String, dynamic>()));
        last = (result['total_page'] as num?)?.toInt() ?? 1;
      } while (page++ < last);
      final ids = rows.map((r) => r['id_dinas']?.toString()).whereType<String>().toSet().toList();
      final trips = await Future.wait(ids.map(_tripOrNull));
      final byId = {for (final t in trips.whereType<DinasDetail>()) t.id: t};
      return [for (final r in rows) rescheduleItem(r, byId[r['id_dinas']?.toString()])];
    } on DioException {
      return const [];
    }
  }

  /// Approver reschedule bisa berbeda dari approver trip, dan server lalu menolak detailnya. Itu bukan kesalahan.
  Future<DinasDetail?> _tripOrNull(String id) async {
    try {
      final responseApi = await ClientApi().dio.get('/dinas_request/detail', queryParameters: {'id': id}, options: _json);
      final result = json.decode(responseApi.data);
      return result['success'] == true && result['data'] is Map ? DinasDetail.fromJson((result['data'] as Map).cast<String, dynamic>()) : null;
    } on DioException {
      return null;
    }
  }

  /// Satu baris inbox reschedule, dilengkapi nama dari detail trip bila bisa dibuka.
  static ModelApprovalItem rescheduleItem(Map<String, dynamic> r, DinasDetail? t) {
    final id = (r['item_id'] as num?)?.toInt();
    String? name;
    for (final leg in t?.activeLegs ?? const <DinasLeg>[]) {
      for (final x in leg.transports) {
        if (r['item_type'] == 'transport' && x.id == id) name = '${x.operator ?? x.type} · ${x.from} → ${x.to}';
      }
      for (final h in leg.hotels) {
        if (r['item_type'] == 'hotel' && h.id == id) name = h.name;
      }
    }
    final legs = t?.activeLegs ?? const <DinasLeg>[];
    return ModelApprovalItem.fromReschedule(
      r,
      nama: t?.requesterName ?? t?.employeeName,
      tripId: t?.id,
      item: name,
      from: legs.isEmpty ? const [] : [legs.first.from],
      to: [for (final l in legs) l.to],
    );
  }

  /// Business trip baru punya endpoint sendiri (trn_approved menolaknya dengan "Type not found").
  Future<(bool, String)> approve(ModelApprovalItem a) => a.isDinasReschedule
      ? _send(() => ClientApi().dio.patch('/dinas_request/reschedule/decision', data: jsonEncode(rescheduleBody(a, approve: true)), options: _json))
      : a.isDinasCancellation
      ? _send(() => ClientApi().dio.patch('/dinas_request/cancellation/approve', data: jsonEncode(cancellationBody(a)), options: _json))
      : a.isDinasRequest
      ? _send(() => ClientApi().dio.patch('/dinas_request/approve', data: jsonEncode({'id': a.id}), options: _json))
      : _send(() => ClientApi().dio.patch('/trn_approved', data: jsonEncode({'id': a.id, 'kode_activity': a.activityId, 'type': a.type ?? ''}), options: _json));

  Future<(bool, String)> reject(ModelApprovalItem a, String reason) => a.isDinasReschedule
      ? _send(() => ClientApi().dio.patch('/dinas_request/reschedule/decision', data: jsonEncode(rescheduleBody(a, approve: false, reason: reason)), options: _json))
      : a.isDinasCancellation
      ? _send(() => ClientApi().dio.patch('/dinas_request/cancellation/reject', data: jsonEncode(cancellationBody(a, reason)), options: _json))
      : a.isDinasRequest
      ? _send(() => ClientApi().dio.patch('/dinas_request/reject', data: jsonEncode({'id': a.id, 'reason': reason}), options: _json))
      : _send(() =>
          ClientApi().dio.patch('/trn_rejected', data: jsonEncode({'id': a.id, 'kode_activity': a.activityId ?? '', 'type': a.type ?? '', 'reason': reason}), options: _json));

  /// `id` = id permintaan reschedule, `id_round` = booking yang di-reschedule.
  static Map<String, dynamic> rescheduleBody(ModelApprovalItem a, {required bool approve, String? reason}) => {
        'id': int.tryParse(a.id ?? '') ?? a.id,
        'id_round': a.idRound,
        'approve': approve ? 1 : 0,
        if (reason != null) 'reason': reason,
      };

  /// `id` = id permintaan pembatalan, `revision` = revisi trip pada baris inbox.
  static Map<String, dynamic> cancellationBody(ModelApprovalItem a, [String? reason]) => {
        'id': int.tryParse(a.id ?? '') ?? a.id,
        'revision': a.revision,
        if (reason != null) 'reason': reason,
      };

  Future<(bool, String)> _send(Future<Response> Function() call) async {
    try {
      final responseApi = await call();
      final result = jsonDecode(responseApi.data);
      return (result['success'] == true, result['message']?.toString() ?? '');
    } on DioException catch (e) {
      return (false, ClientApi.errorMessage(e));
    }
  }
}

/// Yang terjadi bila atasan menyetujui pembatalan trip.
const tripCancellationApproved = 'the trip is canceled, and Office Management handles anything booked with the agent.';

/// Yang terjadi pada keputusan reschedule. Penolakan hanya berlaku untuk item ini (mengikuti backend).
const tripRescheduleApproved = 'Office Management checks with the agent next.';
const tripRescheduleRejected = 'The current ticket stays valid, and this item cannot be rescheduled again.';

/// Tab MSS dan halaman turunannya (canvas Mss, ApprovalList, Approval, TeamDirectory, SummaryDetail, TeamActivity).
class ControllerMss extends GetxController {
  final date = DateTime.now().obs;
  final team = Rxn<ModelTeamDay>();
  final approvals = <ModelApprovalItem>[].obs;
  final activity = <ModelApprovalItem>[].obs;
  final loadingTeam = true.obs;
  final loadingApprovals = true.obs;
  final failed = false.obs;
  int _teamRequest = 0;

  @override
  void onInit() {
    refreshAll();
    super.onInit();
  }

  Future<void> refreshAll() async => Future.wait([loadTeam(), loadApprovals()]);

  Future<void> loadTeam() async {
    final id = ++_teamRequest;
    loadingTeam.value = true;
    final r = await ServiceMss().getTeamDay(date.value);
    if (id != _teamRequest) return;
    if (r != null) team.value = r;
    loadingTeam.value = false;
  }

  Future<void> loadApprovals() async {
    if (approvals.isEmpty) loadingApprovals.value = true;
    final r = await ServiceMss().getApprovals();
    if (r != null) {
      approvals.value = r.$1;
      activity.value = [...r.$2]..sort((a, b) => (Format.parse(b.sentAt) ?? DateTime(0)).compareTo(Format.parse(a.sentAt) ?? DateTime(0)));
    }
    failed.value = r == null && approvals.isEmpty && activity.isEmpty;
    loadingApprovals.value = false;
  }

  void pickDate(DateTime d) {
    date.value = d;
    loadTeam();
  }

  int count(ApprovalKind k) => approvals.where((a) => a.kind == k).length;

  static String summaryOf(ModelApprovalItem a) {
    switch (a.kind) {
      case ApprovalKind.leave:
      case ApprovalKind.permission:
        return [a.activityName?.trim(), Format.dateRange(a.startDate, a.endDate), if (a.startTime != null) '${Format.hm(a.startTime)} – ${Format.hm(a.endTime)}'].whereType<String>().where((s) => s.isNotEmpty).join(' · ');
      case ApprovalKind.trip:
        if (a.isDinasReschedule) return [a.rescheduleItem, a.rescheduleTo].whereType<String>().where((s) => s.isNotEmpty).join(' · ');
        return [a.route, Format.dateRange(a.startDate, a.endDate)].whereType<String>().where((s) => s.isNotEmpty).join(' · ');
      case ApprovalKind.medical:
        return [a.claimType, if (a.claimAmount != null) Format.rupiah(a.claimAmount)].whereType<String>().join(' · ');
      case ApprovalKind.attendance:
        return [Format.dayMonth(a.startDate), if (a.startTime != null) 'in @startTime'.trWith({'startTime': Format.hm(a.startTime)}), if (a.endTime != null) 'out @endTime'.trWith({'endTime': Format.hm(a.endTime)})].where((s) => s.isNotEmpty).join(' · ');
    }
  }

  /// Konfirmasi lalu setujui (aplikasi lama: "Are you sure you want to approve this request?").
  Future<bool> approve(ModelApprovalItem a) async {
    final ok = await ConfirmDialog.show(
      title: a.isDinasReschedule ? 'Approve this reschedule?'.tr : (a.cancelStage || a.isDinasCancellation ? 'Approve this cancellation?'.tr : 'Approve this request?'.tr),
      message: a.isDinasReschedule
          ? '@value · @value2. @tripRescheduleApproved'.trWith({'value': a.nama ?? '-', 'value2': summaryOf(a), 'tripRescheduleApproved': tripRescheduleApproved.tr})
          : a.isDinasCancellation
          ? '@value · @value2. If you approve, @tripCancellationApproved'.trWith({'value': a.nama ?? '-', 'value2': summaryOf(a), 'tripCancellationApproved': tripCancellationApproved.tr})
          : a.cancelStage
          ? '@value · @value2. The @value3 is canceled and their leave balance returns.'.trWith({'value': a.nama ?? '-', 'value2': summaryOf(a), 'value3': a.kind.label.toLowerCase()})
          : '${a.nama ?? '-'} · ${a.kind.label} · ${summaryOf(a)}. ${a.isDinasRequest ? 'Office Management handles any booking next.' : 'They are notified and HR sees it next.'}',
      confirmText: 'Approve'.tr,
      cancelText: 'Not now'.tr,
      type: ConfirmType.success,
    );
    if (!ok) return false;
    final okText = a.isDinasCancellation ? 'Cancellation approved'.tr : (a.isDinasReschedule ? 'Reschedule approved'.tr : 'Request approved'.tr);
    return _run('Approving request...'.tr, () => ServiceMss().approve(a), okText, 'Failed to approve request'.tr, reloadOnFailure: a.isDinasCancellation || a.isDinasReschedule, ownText: _isNewTrip(a));
  }

  /// Alasan wajib (RejectReasonDialog lama) lalu konfirmasi, lalu tolak.
  Future<bool> reject(ModelApprovalItem a) async {
    final reason = await ReasonDialog.reject(subtitle: '${a.nama ?? '-'} · ${a.kind.label} · ${summaryOf(a)}');
    if (reason == null) return false;
    final ok = await ConfirmDialog.show(
      title: a.isDinasReschedule ? 'Reject this reschedule?'.tr : (a.cancelStage || a.isDinasCancellation ? 'Reject this cancellation?'.tr : 'Reject this request?'.tr),
      message: a.isDinasReschedule
          ? '@tripRescheduleRejected Reason: @reason'.trWith({'tripRescheduleRejected': tripRescheduleRejected.tr, 'reason': reason})
          : a.isDinasCancellation
          ? 'The trip stays as it is. Reason: @reason'.trWith({'reason': reason})
          : a.cancelStage
          ? 'The @value stays approved. Reason: @reason'.trWith({'value': a.kind.label.toLowerCase(), 'reason': reason})
          // Backend: reject trip baru final, juga pada putaran approval ulang.
          : a.isDinasRequest
              ? 'The whole trip is rejected and cannot be reopened. Reason: @reason'.trWith({'reason': reason})
              : 'Reason: @reason'.trWith({'reason': reason}),
      confirmText: 'Reject'.tr,
      cancelText: 'Back'.tr,
      type: ConfirmType.danger,
      icon: Icons.block_rounded,
    );
    if (!ok) return false;
    final okText = a.isDinasCancellation ? 'Cancellation rejected'.tr : (a.isDinasReschedule ? 'Reschedule rejected'.tr : 'Request rejected'.tr);
    return _run('Rejecting request...'.tr, () => ServiceMss().reject(a, reason), okText, 'Failed to reject request'.tr, reloadOnFailure: a.isDinasCancellation || a.isDinasReschedule, ownText: _isNewTrip(a));
  }

  /// Business trip baru: pesan sukses server berbahasa Inggris dan teknis ("Dinas cancellation decision recorded"), jadi pakai teks app.
  static bool _isNewTrip(ModelApprovalItem a) => a.isDinasRequest || a.isDinasCancellation || a.isDinasReschedule;

  /// [reloadOnFailure]: trip bisa berubah sejak inbox dimuat, dan server menolak revisi lama.
  /// [ownText]: tampilkan [okText] walau server mengirim pesan sukses.
  Future<bool> _run(String loading, Future<(bool, String)> Function() call, String okText, String failText, {bool reloadOnFailure = false, bool ownText = false}) async {
    LoadingDialog.show(message: loading);
    final (success, message) = await call();
    LoadingDialog.hide();
    if (!success) {
      CustomToast.error(message.isEmpty ? failText : message);
      if (reloadOnFailure) await loadApprovals();
      return false;
    }
    CustomToast.success(ownText || message.isEmpty ? okText : message);
    await loadApprovals();
    return true;
  }
}
