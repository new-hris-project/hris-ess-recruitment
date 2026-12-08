import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:async';

import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/services/service_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/services/service_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Kandidat yang CV-nya dikirim HR ke saya sebagai pembuat PTK atau approver-nya (lolos screening HR).
/// Dipakai badge tile PTK, Pending approvals di tab MSS, blok "Candidates waiting for you" di daftar PTK dan
/// status kandidat di detail PTK.
class ControllerScreeningReview extends GetxController {
  static ControllerScreeningReview get to => findOrPutController(() => ControllerScreeningReview());

  final _api = ServiceScreeningReview();

  final pending = <ModelScreeningReview>[].obs;
  final decided = <ModelScreeningReview>[].obs;

  /// Yang masih menunggu keputusan saya. Approval 1 yang sudah approve tetap ada di [pending] (menunggu approval 2),
  /// tetapi tidak dihitung di badge dan tidak masuk antrian Approvals.
  List<ModelScreeningReview> get toDecide => pending.where((r) => r.canDecide).toList();

  int get pendingCount => toDecide.length;

  /// Pernah dikirimi CV (tile PTK tetap tampil walau user tidak lagi punya akses PTK).
  bool get hasAny => pending.isNotEmpty || decided.isNotEmpty;

  @override
  void onInit() {
    load();
    super.onInit();
  }

  /// Muat ulang kedua daftar. Gagal = daftar lama tetap (badge dan kartu menyusul saat refresh).
  Future<void> load() async {
    try {
      final r = await Future.wait([_api.list(), _api.list(decided: true)]);
      pending.assignAll(r[0].rows);
      decided.assignAll(r[1].rows);
    } catch (_) {}
  }

  /// Persetujuan terbaru untuk kandidat ini (yang masih menunggu lebih dulu), atau null.
  ModelScreeningReview? ofCandidate(String code) =>
      pending.firstWhereOrNull((r) => r.candidateCode == code) ?? decided.firstWhereOrNull((r) => r.candidateCode == code);

  /// Berapa kandidat PTK ini yang menunggu keputusan saya.
  int waitingFor(String ptkCode) => toDecide.where((r) => r.ptkCode == ptkCode).length;
}

/// Isi konfirmasi Approve: keputusan pertama dari salah satu user final (UAT 2026-12-01, tanpa level approval).
String screeningApproveMessage(ModelScreeningReview r) =>
    'Your approval is final: the candidate moves on to the next step. HR and the other users are told you approved. You can\'t undo this.'.tr;

/// Toast setelah approve: [isFinal] = `data.status` bukan pending lagi.
String screeningApprovedToast(bool isFinal) => isFinal ? 'Candidate approved'.tr : 'Your approval was recorded. Waiting for approval 2.'.tr;

/// Detail satu persetujuan kandidat (canvas CandidateDetail / CandidateDecided). Satu controller per id (tag).
class ControllerScreeningReviewDetail extends GetxController {
  ControllerScreeningReviewDetail(this.id);

  final int id;
  final _api = ServiceScreeningReview();

  final item = Rxn<ModelScreeningReviewDetail>();
  final isLoading = false.obs;
  final error = RxnString();

  @override
  void onInit() {
    load();
    super.onInit();
  }

  /// Muat ulang setelah frame ini (dipanggil saat layar dibangun, Rx tidak boleh berubah di tengah build).
  void reload() => Future.microtask(load);

  Future<void> load() async {
    isLoading.value = item.value == null;
    error.value = null;
    try {
      item.value = await _api.show(id);
    } on PtkException catch (e) {
      error.value = e.message;
    } catch (_) {
      error.value = "Couldn't load this candidate. Try again.".tr;
    }
    isLoading.value = false;
  }

  Future<void> openCv() async {
    final d = item.value;
    if (d == null) return;
    LoadingDialog.show(message: 'Opening CV...'.tr);
    try {
      final bytes = await _api.cv(id);
      LoadingDialog.hide();
      FileService.previewPdf(bytes, fileName: 'CV ${d.item.candidateName}.pdf', label: 'CV · @candidateName'.trWith({'candidateName': d.item.candidateName}));
    } on PtkException catch (e) {
      LoadingDialog.hide();
      CustomToast.error(e.message);
    } catch (_) {
      LoadingDialog.hide();
      CustomToast.error("Couldn't open the CV. Try again.".tr);
    }
  }

  /// Approve dengan konfirmasi. True = tersimpan (layar ditutup oleh pemanggil).
  Future<bool> approve() async {
    final d = item.value;
    if (d == null) return false;
    final ok = await ConfirmDialog.show(
      title: 'Approve @candidateName?'.trWith({'candidateName': d.item.candidateName}),
      message: screeningApproveMessage(d.item),
      confirmText: 'Approve'.tr,
      cancelText: 'Not now'.tr,
      type: ConfirmType.success,
    );
    if (!ok) return false;
    return _decide(() async => screeningApprovedToast(await _api.approve(id)), 'Approving...'.tr);
  }

  /// Reject dengan alasan wajib (minimal 5 karakter). True = tersimpan.
  Future<bool> reject() async {
    final d = item.value;
    if (d == null) return false;
    final reason = await ReasonDialog.reject(
      title: 'Reject @candidateName?'.trWith({'candidateName': d.item.candidateName}),
      subtitle: 'The recruitment of this candidate ends here.'.tr,
      note: 'HR and the other PTK users see your reason. The candidate does not.'.tr,
    );
    if (reason == null) return false;
    if (reason.trim().length < 5) {
      CustomToast.error('Write a reason of at least 5 characters'.tr);
      return false;
    }
    return _decide(() async {
      await _api.reject(id, reason.trim());
      return 'Candidate rejected'.tr;
    }, 'Rejecting...'.tr);
  }

  /// [call] mengembalikan teks toast sukses.
  Future<bool> _decide(Future<String> Function() call, String busy) async {
    LoadingDialog.show(message: busy);
    try {
      final done = await call();
      LoadingDialog.hide();
      CustomToast.success(done);
      unawaited(ControllerScreeningReview.to.load());
      return true;
    } on ScreeningReviewException catch (e) {
      LoadingDialog.hide();
      if (e.noLongerOpen || e.isRefusal) {
        // Orang lain lebih dulu memutuskan (atau dibatalkan): tampilkan siapa, lalu detail jadi read only
        await ConfirmDialog.info(title: "Can't do this".tr, message: e.message, type: ConfirmType.warning);
        unawaited(load());
        unawaited(ControllerScreeningReview.to.load());
      } else {
        CustomToast.error(e.message);
      }
      return false;
    } catch (_) {
      LoadingDialog.hide();
      CustomToast.error('Something went wrong. Try again.'.tr);
      return false;
    }
  }
}
