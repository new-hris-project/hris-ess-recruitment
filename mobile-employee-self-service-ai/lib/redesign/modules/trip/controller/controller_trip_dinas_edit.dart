import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_dinas.dart';

/// Tanggal tujuan yang harus ikut bergeser agar tetap di dalam tanggal trip baru; dikirim bersama header supaya diperiksa sekaligus.
/// Tujuan pertama mengikuti tanggal mulai, tanggal pulang mengikuti tanggal akhir, sisanya hanya ditarik masuk ke rentang baru.
List<Map<String, dynamic>> tripLegDateUpdates(DinasDetail trip, String start, String end) {
  String inside(String d) => d.compareTo(start) < 0 ? start : (d.compareTo(end) > 0 ? end : d);
  String day(String? d) => (d ?? '').length >= 10 ? d!.substring(0, 10) : '';
  final legs = trip.activeLegs;
  return [
    for (var i = 0; i < legs.length; i++)
      () {
        final depart = day(legs[i].departureDate), back = day(legs[i].returnDate);
        final newDepart = i == 0 && depart == trip.startDate ? start : inside(depart);
        var newBack = back.isEmpty ? '' : (back == trip.endDate ? end : inside(back));
        if (newBack.isNotEmpty && newBack.compareTo(newDepart) < 0) newBack = newDepart;
        return {'id': legs[i].id, if (newDepart != depart) 'departure_date': newDepart, if (newBack != back) 'return_date': newBack};
      }(),
  ].where((u) => u.length > 1).toList();
}

/// Ubah business trip baru oleh pemohon (PUT /dinas_request/header): tujuan, tanggal, deskripsi.
/// Sama dengan "Edit request" aplikasi lama. Transport, hotel dan penumpang tidak diubah di sini.
class ControllerTripDinasEdit extends GetxController {
  ControllerTripDinasEdit(this.trip);

  final DinasDetail trip;
  final api = ServiceDinas();

  late final purpose = TextEditingController(text: trip.purpose);
  late final description = TextEditingController(text: trip.description ?? '');
  late final start = Rxn<DateTime>(DateTime.tryParse(trip.startDate));
  late final end = Rxn<DateTime>(DateTime.tryParse(trip.endDate));
  final purposeError = RxnString();
  final dateError = RxnString();
  final saving = false.obs;

  /// Atasan sudah menyetujui revisi ini: server menaikkan revisi dan mengulang approval (atasan, lalu OM).
  bool get backToApproval => (trip.approvedAt ?? '').isNotEmpty && !trip.autoApproved;

  static final _date = DateFormat('yyyy-MM-dd');

  void setStart(DateTime d) {
    start.value = d;
    if (end.value != null && end.value!.isBefore(d)) end.value = d;
    dateError.value = null;
  }

  void setEnd(DateTime d) {
    end.value = d;
    dateError.value = null;
  }

  /// Hanya kolom yang berubah, supaya server tidak memeriksa ulang yang tidak disentuh.
  Map<String, dynamic> get _changes {
    final p = purpose.text.trim();
    final desc = description.text.trim();
    final s = _date.format(start.value!), e = _date.format(end.value!);
    final legs = s != trip.startDate || e != trip.endDate ? tripLegDateUpdates(trip, s, e) : const <Map<String, dynamic>>[];
    return {
      if (p != trip.purpose) 'purpose': p,
      if (desc != (trip.description ?? '').trim()) 'deskripsi': desc.isEmpty ? null : desc,
      if (s != trip.startDate) 'start_date': s,
      if (e != trip.endDate) 'end_date': e,
      if (legs.isNotEmpty) 'destinations': legs,
    };
  }

  Future<void> save() async {
    purposeError.value = purpose.text.trim().isEmpty ? 'Purpose is required'.tr : null;
    dateError.value = start.value == null || end.value == null ? 'Pick the start and end date'.tr : null;
    if (purposeError.value != null || dateError.value != null) return;

    final changes = _changes;
    if (changes.isEmpty) {
      Get.back(result: false);
      return;
    }
    if (backToApproval) {
      final ok = await ConfirmDialog.show(
        title: 'Send this trip for approval again?'.tr,
        message: 'This trip is already approved. After this change your superior approves it again. Bookings already made stay, and you accept them again.'.tr,
        confirmText: 'Save changes'.tr,
        cancelText: 'Back'.tr,
        icon: Icons.edit_note_rounded,
      );
      if (!ok) return;
    }
    saving.value = true;
    LoadingDialog.show(message: 'Saving changes...'.tr);
    final (done, message) = await api.updateHeader(trip.id, changes);
    LoadingDialog.hide();
    saving.value = false;
    if (!done) {
      CustomToast.error(message.isEmpty ? 'Failed to save the changes'.tr : message);
      return;
    }
    Get.back(result: true);
    CustomToast.success(backToApproval ? 'Trip changed and sent for approval again'.tr : 'Trip changed'.tr);
  }

  @override
  void onClose() {
    purpose.dispose();
    description.dispose();
    super.onClose();
  }
}
