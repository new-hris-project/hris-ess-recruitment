import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/form_jump.dart';
import 'package:mobile_employee_self_service/redesign/modules/mobil_pool/model/model_mobil_pool.dart';
import 'package:mobile_employee_self_service/redesign/modules/mobil_pool/services/service_mobil_pool.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';

/// Daftar pengajuan Mobil Pool: dari menu Mobil Pool ([tripId] null), atau milik satu trip (tab Transport detail trip).
class ControllerMobilPool extends GetxController {
  ControllerMobilPool({this.tripId});

  final String? tripId;
  final isLoading = true.obs;
  final error = ''.obs;
  final rows = <MobilPoolRequest>[].obs;

  @override
  void onInit() {
    load();
    super.onInit();
  }

  Future<void> load() async {
    if (rows.isEmpty) isLoading.value = true;
    final (result, message) = await ServiceMobilPool().list(tripId: tripId);
    if (result != null) rows.assignAll(result);
    error.value = result == null ? (message.isEmpty ? "Couldn't load your Mobil Pool requests".tr : message) : '';
    isLoading.value = false;
  }

  Future<void> cancel(MobilPoolRequest r) async {
    final ok = await ConfirmDialog.show(
      title: 'Cancel this Mobil Pool request?'.tr,
      message: r.status == 'approved' ? 'Office Management is told that the car is no longer needed.'.tr : 'Office Management will not process it.'.tr,
      confirmText: 'Cancel request'.tr,
      cancelText: 'Keep it'.tr,
      type: ConfirmType.danger,
      icon: Icons.directions_car_outlined,
    );
    if (!ok) return;
    LoadingDialog.show(message: 'Canceling...'.tr);
    final (success, message) = await ServiceMobilPool().cancel(r.id);
    LoadingDialog.hide();
    if (!success) {
      CustomToast.error(message.isEmpty ? "Couldn't cancel the request".tr : message);
      return;
    }
    CustomToast.success(message.isEmpty ? 'The Mobil Pool request is canceled'.tr : message);
    await load();
  }
}

/// Form pengajuan Mobil Pool. Satu tanggal, jam awal dan akhir, tujuan, jumlah penumpang dan mobil.
class ControllerMobilPoolForm extends GetxController {
  ControllerMobilPoolForm(this.form, {this.tripId}) : location = RxnString(form.defaultLocation);

  final MobilPoolForm form;
  final String? tripId;
  final RxnString location;
  final date = Rxn<DateTime>();
  final start = Rxn<TimeOfDay>();
  final end = Rxn<TimeOfDay>();
  final destination = TextEditingController();
  final passengers = TextEditingController();
  final cars = TextEditingController(text: '1');
  final errors = <String, String>{}.obs;
  final isSubmitting = false.obs;

  @override
  void onClose() {
    destination.dispose();
    passengers.dispose();
    cars.dispose();
    super.onClose();
  }

  MobilPoolLocation? get place => form.locations.firstWhereOrNull((l) => l.code == location.value);

  static String hm(TimeOfDay? t) => t == null ? '' : '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';

  bool validate() {
    errors.clear();
    final now = DateTime.now();
    if (place == null) errors['location'] = 'Choose the location'.tr;
    if (date.value == null) errors['date'] = 'Choose the date'.tr;
    if (start.value == null) errors['start'] = 'Choose the start time'.tr;
    if (end.value == null) errors['end'] = 'Choose the end time'.tr;
    if (start.value != null && end.value != null && hm(end.value).compareTo(hm(start.value)) <= 0) errors['end'] = 'The end time must be after the start time'.tr;
    if (date.value != null && start.value != null) {
      final d = date.value!;
      if (DateTime(d.year, d.month, d.day, start.value!.hour, start.value!.minute).isBefore(now)) errors['start'] = 'The start time has already passed'.tr;
    }
    if (destination.text.trim().isEmpty) errors['destination'] = 'Fill in the destination'.tr;
    final p = int.tryParse(passengers.text.trim());
    if (p == null || p < 1) errors['passengers'] = 'At least 1 passenger'.tr;
    final n = int.tryParse(cars.text.trim());
    final max = place?.cars ?? 1;
    if (n == null || n < 1 || n > max) errors['cars'] = 'From 1 to @max cars'.trWith({'max': '$max'});
    return errors.isEmpty;
  }

  Future<void> submit() async {
    if (isSubmitting.value) return;
    if (!validate()) {
      CustomToast.error('Check the highlighted fields'.tr);
      jumpToError(errors.values);
      return;
    }
    isSubmitting.value = true;
    try {
      LoadingDialog.show(message: 'Sending your request...'.tr);
      final (success, message) = await ServiceMobilPool().send({
        if (tripId != null) 'id_dinas': tripId,
        'kode_lokasi': location.value,
        'tanggal': DateFormat('yyyy-MM-dd', 'en').format(date.value!),
        'jam_mulai': hm(start.value),
        'jam_selesai': hm(end.value),
        'tujuan': destination.text.trim(),
        'jumlah_penumpang': int.parse(passengers.text.trim()),
        'jumlah_mobil': int.parse(cars.text.trim()),
      });
      LoadingDialog.hide();
      if (!success) {
        CustomToast.error(message.isEmpty ? "Couldn't send your request".tr : message);
        return;
      }
      Get.back(result: true);
      CustomToast.success(message.isEmpty ? 'Your Mobil Pool request is sent to Office Management'.tr : message);
    } finally {
      isSubmitting.value = false;
    }
  }
}
