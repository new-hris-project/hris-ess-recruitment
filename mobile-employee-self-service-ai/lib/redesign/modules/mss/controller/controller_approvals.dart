import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:async';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/controller/controller_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/model/model_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/widgets/approval_widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/widgets/mss_widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/controller/controller_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/controller/controller_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/services/service_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/services/service_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Kelompok di halaman Approvals (canvas handoff approvals-approve-all): satu kartu per jenis, urutan sesuai desain.
enum ApprovalGroup {
  leave('Leave', Icons.event_outlined, appBlue),
  ptk('PTK', Icons.badge_outlined, appTeal),
  candidate('Candidate', Icons.person_search_outlined, appTeal),
  permission('Permission', Icons.schedule_outlined, appWarning),
  trip('Trip', Icons.flight_takeoff_rounded, appPurple),
  medical('Medical', Icons.medical_services_outlined, appDanger),
  attendance('Attendance', Icons.fingerprint_rounded, appGreen);

  const ApprovalGroup(this._label, this.icon, this.color);
  final String _label;
  String get label => _label.tr;
  final IconData icon;
  final Color color;

  static ApprovalGroup of(ApprovalKind k) => switch (k) {
        ApprovalKind.leave => leave,
        ApprovalKind.permission => permission,
        ApprovalKind.trip => trip,
        ApprovalKind.medical => medical,
        ApprovalKind.attendance => attendance,
      };
}

/// Satu baris di halaman Approvals: permintaan MSS (cuti, izin, dinas, medical, koreksi kehadiran), PTK, atau kandidat.
class PendingApproval {
  PendingApproval.mss(ModelApprovalItem this.mss)
      : ptk = null,
        candidate = null,
        group = ApprovalGroup.of(mss.kind);
  PendingApproval.ptk(ModelPtk this.ptk)
      : mss = null,
        candidate = null,
        group = ApprovalGroup.ptk;
  PendingApproval.candidate(ModelScreeningReview this.candidate)
      : mss = null,
        ptk = null,
        group = ApprovalGroup.candidate;

  final ApprovalGroup group;
  final ModelApprovalItem? mss;
  final ModelPtk? ptk;
  final ModelScreeningReview? candidate;

  String get name => mss?.nama ?? ptk?.createdByName ?? candidate?.candidateName ?? '-';

  /// Label kecil di samping nama: tahap atau jenis permintaan yang artinya beda dari approve biasa.
  String? get badge {
    final a = mss;
    if (a == null) return null;
    if (a.finalStage) return 'Unpaid leave'.tr;
    if (a.cancelStage || a.isDinasCancellation) return 'Cancellation'.tr;
    if (a.isDinasReschedule) return 'Reschedule';
    return null;
  }

  String get summary {
    final a = mss, p = ptk, r = candidate;
    if (a != null) {
      final type = MssApprovalCompact.typeOf(a);
      final rest = ControllerMss.summaryOf(a).replaceFirst(RegExp('^${RegExp.escape(a.activityName ?? '')} · '), '');
      return [if (a.kind == ApprovalKind.leave || a.kind == ApprovalKind.permission) type, rest].where((s) => s.isNotEmpty).join(' · ');
    }
    if (p != null) return [p.title, p.categoryLabel, p.location?.name].whereType<String>().where((s) => s.isNotEmpty).join(' · ');
    return [r!.position, r.ptkCode, r.levelLabel].whereType<String>().where((s) => s.isNotEmpty).join(' · ');
  }

  DateTime? get sentAt => mss != null ? Format.parse(mss!.requestDate) : (ptk?.createdAt ?? candidate?.sentAt);

  /// False bila API hanya mengirim tanggal kirim (tanpa jam): jangan tampilkan "00:00".
  bool get sentHasTime => mss == null || Format.hasTime(mss!.requestDate);

  /// Approve tanpa dialog (dipakai Approve all). null = berhasil, selain itu alasan gagal dari server.
  Future<String?> approveSilently() async {
    try {
      if (mss != null) {
        final (ok, message) = await ServiceMss().approve(mss!);
        return ok ? null : (message.isEmpty ? 'Failed to approve'.tr : message);
      }
      if (ptk != null) {
        await ServicePtk().approve(ptk!.code);
        return null;
      }
      await ServiceScreeningReview().approve(candidate!.id);
      return null;
    } on PtkException catch (e) {
      return e.message;
    } catch (_) {
      return 'Something went wrong'.tr;
    }
  }
}

class ApprovalFailure {
  const ApprovalFailure(this.item, this.reason);
  final PendingApproval item;
  final String reason;
}

/// Halaman Approvals: gabungan approval MSS, PTK yang menunggu saya, dan kandidat yang CV-nya dikirim ke saya,
/// dikelompokkan per jenis. Approve all menyetujui semuanya satu per satu, lalu menampilkan yang gagal.
class ControllerApprovals extends GetxController {
  static ControllerApprovals get to => findOrPutController(() => ControllerApprovals());

  ControllerMss get _mss => findOrPutController(() => ControllerMss());
  ControllerPtk get _ptk => ControllerPtk.to;
  ControllerScreeningReview get _reviews => ControllerScreeningReview.to;

  /// Filter chip: null = semua.
  final filter = Rxn<ApprovalGroup>();

  /// Approve all sedang berjalan: berapa yang sudah diproses dan yang sedang diproses.
  final done = 0.obs;
  final current = Rxn<PendingApproval>();

  bool get loading => _mss.loadingApprovals.value && _mss.approvals.isEmpty;
  bool get failed => _mss.failed.value;

  List<PendingApproval> get items => [
        ..._mss.approvals.map(PendingApproval.mss),
        ..._ptk.waitingMine.map(PendingApproval.ptk),
        ..._reviews.toDecide.map(PendingApproval.candidate),
      ];

  /// Kelompok yang punya isi, urut sesuai [ApprovalGroup].
  Map<ApprovalGroup, List<PendingApproval>> get groups {
    final all = items;
    return {
      for (final g in ApprovalGroup.values)
        if (all.any((i) => i.group == g)) g: all.where((i) => i.group == g).toList(),
    };
  }

  Future<void> reload() => Future.wait([_mss.loadApprovals(), _ptk.loadWaitingMe(), _reviews.load()]);

  @override
  void onInit() {
    unawaited(reload());
    super.onInit();
  }

  // ---------- satu per satu (dialog sama dengan tab MSS) ----------

  Future<void> approve(PendingApproval i) async {
    if (i.mss != null) {
      await _mss.approve(i.mss!);
    } else if (i.ptk != null) {
      await _ptk.approve(i.ptk!);
    } else {
      await _decideCandidate(i.candidate!, approve: true);
    }
  }

  Future<void> reject(PendingApproval i) async {
    if (i.mss != null) {
      await _mss.reject(i.mss!);
    } else if (i.ptk != null) {
      await _ptk.cancel(i.ptk!);
    } else {
      await _decideCandidate(i.candidate!, approve: false);
    }
  }

  /// Kandidat dari baris: approve dengan konfirmasi, reject dengan alasan wajib (minimal 5 karakter), sama dengan halaman review.
  Future<void> _decideCandidate(ModelScreeningReview r, {required bool approve}) async {
    String? reason;
    if (approve) {
      final ok = await ConfirmDialog.show(
        title: 'Approve @candidateName?'.trWith({'candidateName': r.candidateName}),
        message: screeningApproveMessage(r),
        confirmText: 'Approve'.tr,
        cancelText: 'Not now'.tr,
        type: ConfirmType.success,
      );
      if (!ok) return;
    } else {
      reason = await ReasonDialog.reject(
        title: 'Reject @candidateName?'.trWith({'candidateName': r.candidateName}),
        subtitle: 'The recruitment of this candidate ends here.'.tr,
        note: 'HR and the other PTK users see your reason. The candidate does not.'.tr,
      );
      if (reason == null) return;
      if (reason.trim().length < 5) {
        CustomToast.error('Write a reason of at least 5 characters'.tr);
        return;
      }
    }
    LoadingDialog.show(message: approve ? 'Approving...'.tr : 'Rejecting...'.tr);
    try {
      final String done;
      if (approve) {
        done = screeningApprovedToast(await ServiceScreeningReview().approve(r.id));
      } else {
        await ServiceScreeningReview().reject(r.id, reason!.trim());
        done = 'Candidate rejected'.tr;
      }
      LoadingDialog.hide();
      CustomToast.success(done);
    } on PtkException catch (e) {
      LoadingDialog.hide();
      CustomToast.error(e.message);
    } catch (_) {
      LoadingDialog.hide();
      CustomToast.error('Something went wrong. Try again.'.tr);
    }
    await _reviews.load();
  }

  // ---------- Approve all ----------

  /// Ringkasan per jenis untuk konfirmasi Approve all; jenis yang artinya beda (pembatalan, reschedule, potong gaji) dipisah.
  List<(String, String)> summary(List<PendingApproval> all) {
    int n(bool Function(PendingApproval) f) => all.where(f).length;
    String names(bool Function(PendingApproval) f) {
      final list = all.where(f).map((i) => i.name).toList();
      return list.length <= 2 ? list.join(', ') : '${list.take(2).join(', ')} +${list.length - 2}';
    }

    final rows = <(String, String)>[];
    void add(String label, bool Function(PendingApproval) f, [String? note]) {
      final c = n(f);
      if (c > 0) rows.add((label, [c == 1 ? '1 request'.tr : '@c requests'.trWith({'c': '$c'}), if (note != null) note].join(' · ')));
    }

    bool leaveLike(PendingApproval i) => i.group == ApprovalGroup.leave || i.group == ApprovalGroup.permission;
    add('Leave'.tr, (i) => i.group == ApprovalGroup.leave && !i.mss!.finalStage && !i.mss!.cancelStage);
    add('Unpaid leave, final'.tr, (i) => i.mss?.finalStage ?? false, 'days are cut from salary'.tr);
    add('Permission'.tr, (i) => i.group == ApprovalGroup.permission && !i.mss!.cancelStage);
    add('Leave / permission cancellation'.tr, (i) => leaveLike(i) && i.mss!.cancelStage, 'balance returns'.tr);
    add('PTK', (i) => i.group == ApprovalGroup.ptk);
    final cand = n((i) => i.group == ApprovalGroup.candidate);
    if (cand > 0) rows.add(('Candidate', '@value moves to the next step, CV not opened'.trWith({'value': names((i) => i.group == ApprovalGroup.candidate)})));
    add('Business trip'.tr, (i) => i.mss?.isDinasRequest ?? false, 'Office Management books next'.tr);
    add('Trip reschedule'.tr, (i) => i.mss?.isDinasReschedule ?? false);
    add('Trip cancellation'.tr, (i) => i.mss?.isDinasCancellation ?? false);
    final medical = all.where((i) => i.group == ApprovalGroup.medical).toList();
    if (medical.isNotEmpty) {
      final total = medical.fold<num>(0, (s, i) => s + (i.mss!.claimAmount ?? 0));
      rows.add(('Medical'.tr, '@value · @value2'.trWith({'value': medical.length == 1 ? '1 request'.tr : '@medicalCount requests'.trWith({'medicalCount': '${medical.length}'}), 'value2': Format.rupiah(total)})));
    }
    add('Attendance correction'.tr, (i) => i.group == ApprovalGroup.attendance);
    // Trip lain yang tidak masuk tiga jenis di atas (data lama): tetap dihitung
    add('Other trip'.tr, (i) => i.group == ApprovalGroup.trip && !i.mss!.isDinasRequest && !i.mss!.isDinasReschedule && !i.mss!.isDinasCancellation);
    return rows;
  }

  Future<void> approveAll() async {
    final all = items;
    if (all.isEmpty) return;
    final ok = await ConfirmDialog.show(
      title: 'Approve all @allCount requests?'.trWith({'allCount': '${all.length}'}),
      message: 'Each request is approved as if you tapped Approve on it. Your team is notified.'.tr,
      confirmText: 'Approve all'.tr,
      cancelText: 'Not now'.tr,
      type: ConfirmType.success,
      content: ApproveAllSummary(rows: summary(all)),
    );
    if (!ok) return;

    done.value = 0;
    current.value = all.first;
    unawaited(Get.dialog(ApproveAllProgress(total: all.length), barrierDismissible: false, barrierColor: appScrim, useSafeArea: false));
    final failures = <ApprovalFailure>[];
    for (final i in all) {
      current.value = i;
      final error = await i.approveSilently();
      if (error != null) failures.add(ApprovalFailure(i, error));
      done.value++;
    }
    if (Get.isDialogOpen ?? false) Get.back();
    current.value = null;
    await reload();

    final approved = all.length - failures.length;
    await ConfirmDialog.info(
      title: failures.isEmpty ? 'All @allCount requests approved'.trWith({'allCount': '${all.length}'}) : '@approved approved, @failuresCount not approved'.trWith({'approved': '$approved', 'failuresCount': '${failures.length}'}),
      message: failures.isEmpty
          ? 'Your team is notified.'.tr
          : '${approved == 0 ? 'Nothing was approved.' : 'Your team is notified of the approved requests.'} '
              'The ones below stay in your Approvals list. Open them to approve or reject one by one.'.tr,
      buttonText: 'Done'.tr,
      type: failures.isEmpty ? ConfirmType.success : ConfirmType.warning,
      content: failures.isEmpty ? null : ApproveAllFailures(failures: failures),
    );
  }
}
