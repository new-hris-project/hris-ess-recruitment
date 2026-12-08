import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_item_edit.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_reject_booking_form.dart';

/// Peringatan di sheet Cancel trip.
String tripCancelNote(DinasDetail t) {
  return 'This will cancel the trip and all its transport and hotels. Your superior approves first, then Office Management handles it with the agent. Your booking or ticket stays valid until then.'.tr;
}

/// Catatan di detail trip saat OM menjawab tidak bisa dibatalkan, dengan alasan OM bila ada.
String tripNotAvailableNote(DinasDetail t) {
  final reason = t.cancellationNotAvailableReason ?? '';
  return 'Office Management could not cancel this trip with the agent@value. The trip stays open and your booking or ticket stays valid.'.trWith({'value': reason.isEmpty ? '' : ': $reason'});
}

/// Detail satu business trip baru (GET /dinas_request/detail): tampilan, batalkan, tutup trip, buka tiket.
class ControllerTripDinasDetail extends GetxController {
  ControllerTripDinasDetail(this.id);

  final String id;
  final api = ServiceDinas();

  final trip = Rxn<DinasDetail>();

  /// Alasan OM untuk penawaran baru, per id round (penawaran pengganti sesudah ditolak, atau booking ulang).
  final offerReasons = <int, String>{}.obs;
  final loading = true.obs;
  final failed = false.obs;

  /// Ada perubahan (batal / selesai) yang perlu dimuat ulang oleh halaman sebelumnya.
  bool changed = false;

  /// Tab detail: 0 Trip, 1 Itinerary, 2 Transport, 3 Hotel (canvas TripTab*).
  final tab = 0.obs;

  /// Kartu yang dibuka / ditutup pengguna, per tab ("1:t12", "3:h4"). Itinerary mulai tertutup, Transport dan Hotel terbuka.
  final toggled = <String>{}.obs;

  bool isOpen(String key) => (tab.value != 1) != toggled.contains('${tab.value}:$key');

  void toggle(String key) {
    final k = '${tab.value}:$key';
    if (!toggled.remove(k)) toggled.add(k);
  }

  @override
  void onInit() {
    load();
    super.onInit();
  }

  Future<void> load() async {
    loading.value = trip.value == null;
    failed.value = false;
    final (d, reasons) = await (api.detail(id), api.offerReasons(id)).wait;
    offerReasons.assignAll(reasons);
    if (d == null) {
      failed.value = trip.value == null;
    } else {
      trip.value = d;
    }
    loading.value = false;
  }

  Future<void> cancel() async {
    final t = trip.value;
    if (t == null) return;
    final reason = await ReasonDialog.show(
      title: 'Cancel the whole trip?'.tr,
      subtitle: '${t.purpose} · ${t.route}',
      label: 'Reason'.tr,
      hint: 'e.g. Plans changed'.tr,
      keepText: 'Keep trip'.tr,
      confirmText: 'Cancel trip'.tr,
      requiredMessage: 'Cancel reason is required'.tr,
      note: tripCancelNote(t),
    );
    if (reason == null) return;
    LoadingDialog.show(message: 'Sending...'.tr);
    final (done, message) = await api.cancel(t.id, t.revision, reason);
    LoadingDialog.hide();
    if (!done) {
      CustomToast.error(message.isEmpty ? 'Failed to request the cancellation'.tr : message);
      await load();
      return;
    }
    changed = true;
    CustomToast.success('Cancellation sent for approval'.tr);
    await load();
  }

  Future<(bool, String)> _decide(DinasBookingCheck b, {required bool accept, String? reason}) async {
    final (done, _, message) = await api.decideBooking(hotel: b.isHotel, id: b.id, idRound: b.idRound!, offerVersion: b.offerVersion!, accept: accept, reason: reason);
    return (done, message);
  }

  /// Muat ulang juga saat gagal: OM mungkin sudah mengganti penawaran.
  Future<void> _finishDecision(bool done, String message, {required String failure, required String success}) async {
    if (done) {
      changed = true;
      CustomToast.success(success);
    } else {
      CustomToast.error(message.isEmpty ? failure : message);
    }
    await load();
  }

  Future<void> confirmBooking(DinasBookingCheck b) async {
    final ok = await ConfirmDialog.show(title: 'Confirm this booking?'.tr, message: '@name. Office Management issues it next.'.trWith({'name': b.name}), confirmText: 'Confirm'.tr, cancelText: 'Back'.tr, icon: Icons.check_circle_outline_rounded);
    if (!ok) return;
    LoadingDialog.show(message: 'Saving...'.tr);
    final (done, message) = await _decide(b, accept: true);
    LoadingDialog.hide();
    await _finishDecision(done, message, failure: 'Failed to confirm the booking'.tr, success: 'Booking confirmed'.tr);
  }

  Future<void> rejectBooking(DinasBookingCheck b) async {
    final reason = await showRejectBooking(name: b.name, hotel: b.isHotel);
    if (reason == null) return;
    LoadingDialog.show(message: 'Saving...'.tr);
    final (done, message) = await _decide(b, accept: false, reason: reason);
    LoadingDialog.hide();
    await _finishDecision(done, message, failure: 'Failed to reject the booking'.tr, success: 'Booking rejected. Office Management will book it again.'.tr);
  }

  /// Satu per satu; berhenti pada kegagalan pertama, yang sudah diterima tetap tersimpan.
  Future<void> confirmAll() async {
    final items = trip.value?.bookingsToCheck ?? const <DinasBookingCheck>[];
    if (items.isEmpty) return;
    final ok = await ConfirmDialog.show(title: 'Confirm all bookings?'.tr, message: '@itemsCount bookings go to Office Management to be issued.'.trWith({'itemsCount': '${items.length}'}), confirmText: 'Confirm all'.tr, cancelText: 'Back'.tr, icon: Icons.check_circle_outline_rounded);
    if (!ok) return;
    LoadingDialog.show(message: 'Saving...'.tr);
    var saved = 0;
    var error = '';
    var failed = false;
    for (final b in items) {
      final (done, message) = await _decide(b, accept: true);
      if (!done) {
        failed = true;
        error = message;
        break;
      }
      saved++;
    }
    LoadingDialog.hide();
    if (saved > 0) changed = true;
    await _finishDecision(!failed, error, failure: 'Confirmed @saved of @itemsCount. Please try the rest again.'.trWith({'saved': '$saved', 'itemsCount': '${items.length}'}), success: 'All bookings confirmed'.tr);
  }

  /// Tutup trip dengan tanggal pulang sebenarnya (dari tanggal berangkat sampai hari ini).
  Future<void> finish() async {
    final t = trip.value;
    if (t == null) return;
    final today = dateOnly(DateTime.now());
    final start = DateTime.tryParse(t.startDate);
    if (start == null) return;
    final end = DateTime.tryParse(t.endDate);
    final initial = end != null && end.isBefore(today) ? end : today;
    final day = await DatePickerSheet.show(title: 'Actual return date'.tr, initial: initial, firstDate: start, lastDate: today);
    if (day == null) return;
    final ok = await ConfirmDialog.show(
      title: 'Finish this business trip?'.tr,
      message: 'You came back on @value. Days after that no longer count as business trip.'.trWith({'value': DateFormat('d MMM y').format(day)}),
      confirmText: 'Finish trip'.tr,
      cancelText: 'Back'.tr,
      icon: Icons.flag_outlined,
    );
    if (!ok) return;
    LoadingDialog.show(message: 'Finishing...'.tr);
    final (done, message) = await api.finish(t.id, DateFormat('yyyy-MM-dd').format(day));
    LoadingDialog.hide();
    if (!done) {
      CustomToast.error(message.isEmpty ? 'Failed to finish the trip'.tr : message);
      return;
    }
    changed = true;
    CustomToast.success('Trip finished'.tr);
    await load();
  }

  /// Satu perubahan pada trip: tunggu server, beri tahu hasilnya, muat ulang.
  Future<void> run(Future<(bool, DinasDetail?, String)> Function() action, {String failure = 'Failed to save the change', String? success}) async {
    final before = trip.value;
    if (before == null) return;
    LoadingDialog.show(message: 'Saving...'.tr);
    final (done, after, message) = await action();
    LoadingDialog.hide();
    if (!done) {
      CustomToast.error(message.isEmpty ? failure : message);
      return;
    }
    CustomToast.success(success ?? tripSavedMessage(before, after));
    changed = true;
    await load();
  }

  /// [confirmText]: transport / hotel yang belum dibooking memakai "Cancel this transport?" (canvas TripV2RemoveItem).
  Future<void> removeItem(String name, Future<(bool, DinasDetail?, String)> Function(String reason) action, {String? title, String? confirmText}) async {
    final reason = confirmText == null
        ? await ReasonDialog.cancel(title: 'Remove @name?'.trWith({'name': name}), subtitle: trip.value?.purpose)
        : await ReasonDialog.show(
            title: title ?? 'Remove @name?'.trWith({'name': name}),
            subtitle: trip.value?.purpose,
            label: 'Reason'.tr,
            hint: 'e.g. Plans changed'.tr,
            keepText: 'Keep'.tr,
            confirmText: confirmText,
            requiredMessage: 'Reason is required'.tr,
          );
    if (reason == null) return;
    await run(() => action(reason), failure: 'Failed to remove it'.tr);
  }

  /// Booking yang belum issued memakai permintaan yang sama, hanya tanpa refund.
  Future<void> requestRefund({required bool hotel, required int id, required int? idRound, required String name, bool issued = true}) async {
    if (idRound == null) return;
    if (!issued) {
      final reason = await ReasonDialog.show(
        title: 'Cancel this booking?'.tr,
        subtitle: name,
        label: 'Reason'.tr,
        hint: 'e.g. The trip is no longer needed'.tr,
        keepText: 'Back'.tr,
        confirmText: 'Request cancellation'.tr,
        requiredMessage: 'Reason is required'.tr,
      );
      if (reason == null) return;
      await run(() => api.requestRefund(hotel: hotel, id: id, idRound: idRound, reason: reason), failure: 'Failed to request the cancellation'.tr, success: 'Cancellation requested. Office Management will process it.'.tr);
      return;
    }
    final reason = await ReasonDialog.show(
      title: 'Request a refund?'.tr,
      subtitle: name,
      label: 'Reason for the refund'.tr,
      hint: 'e.g. The trip is no longer needed'.tr,
      keepText: 'Back'.tr,
      confirmText: 'Request refund'.tr,
      requiredMessage: 'Refund reason is required'.tr,
    );
    if (reason == null) return;
    await run(() => api.requestRefund(hotel: hotel, id: id, idRound: idRound, reason: reason), failure: 'Failed to request the refund'.tr, success: 'Refund requested. Office Management will process it.'.tr);
  }

  /// Mengubah rute kembali ke approval, jadi bila sudah disetujui minta konfirmasi dulu.
  Future<void> saveDestination(Future<(bool, DinasDetail?, String)> Function() action) async {
    final t = trip.value;
    if (t == null) return;
    final again = t.editNeedsApproval;
    if (again) {
      final ok = await ConfirmDialog.show(
        title: 'Send this trip for approval again?'.tr,
        message: 'This trip is already approved. After this change your superior approves it again. Any booking on this route stays, and you accept it again.'.tr,
        confirmText: 'Save changes'.tr,
        cancelText: 'Back'.tr,
        icon: Icons.edit_note_rounded,
      );
      if (!ok) return;
    }
    await run(action, failure: 'Failed to save the destination'.tr, success: again ? 'Saved and sent for approval again'.tr : 'Saved'.tr);
  }

  Future<void> withdrawChange({required bool hotel, required int id, required int? idRound, required int? offerVersion, required String name}) async {
    if (idRound == null || offerVersion == null) return;
    final reason = await ReasonDialog.show(
      title: 'Withdraw this change?'.tr,
      subtitle: name,
      label: 'Reason'.tr,
      hint: 'e.g. The original booking is fine'.tr,
      keepText: 'Keep change'.tr,
      confirmText: 'Withdraw'.tr,
      requiredMessage: 'Reason is required'.tr,
    );
    if (reason == null) return;
    await run(() => api.withdrawChange(hotel: hotel, id: id, idRound: idRound, offerVersion: offerVersion, reason: reason), failure: 'Failed to withdraw the change'.tr, success: 'Change withdrawn. Please check the original booking again.'.tr);
  }

  /// Tiket / booking: gambar dibuka di layar preview, PDF di aplikasi PDF HP. Server memeriksa pemilik trip.
  Future<void> openFile(String filePath) async {
    LoadingDialog.show(message: 'Getting file...'.tr);
    final f = await api.file(id, filePath);
    LoadingDialog.hide();
    if (f == null) {
      // Server sudah menampilkan alasannya; jangan timpa dengan pesan umum.
      if (!Get.isSnackbarOpen) CustomToast.error('File not found'.tr);
      return;
    }
    final (bytes, name) = f;
    final ext = name.split('.').last.toLowerCase();
    if (['jpg', 'jpeg', 'png', 'webp'].contains(ext)) {
      Get.to(() => ScreenAttachmentPreview(bytes: bytes, fileName: name, label: name));
    } else if (ext == 'pdf') {
      await FileService.saveAndOpenPdf(bytes, name);
    } else {
      CustomToast.error('This file type is not supported'.tr);
    }
  }
}
