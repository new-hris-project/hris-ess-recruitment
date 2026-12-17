import 'package:mobile_employee_self_service/redesign/helper/form_jump.dart';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:image_picker/image_picker.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptkp/model/model_ptkp.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptkp/services/service_ptkp.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';

/// Riwayat pengajuan PTKP dan PTKP yang berlaku sekarang.
class ControllerPtkp extends GetxController {
  final isLoading = true.obs;
  final error = ''.obs;
  final data = Rxn<PtkpOverview>();

  @override
  void onInit() {
    load();
    super.onInit();
  }

  Future<void> load() async {
    if (data.value == null) isLoading.value = true;
    final (result, message) = await ServicePtkp().overview();
    if (result != null) data.value = result;
    error.value = result == null ? (message.isEmpty ? "Couldn't load your PTKP".tr : message) : '';
    isLoading.value = false;
  }
}

/// Satu foto lampiran (base64) dengan nama filenya.
class PtkpFile {
  const PtkpFile(this.name, this.content);

  final String name;
  final String content;
}

/// Form pengajuan: PTKP baru dan bukti wajib, data keluarga dan catatan opsional.
class ControllerPtkpForm extends GetxController {
  ControllerPtkpForm(this.data) : family = data.family.toList().obs;

  final PtkpOverview data;
  final code = RxnString();
  final files = <PtkpFile>[].obs;

  /// Keluarga dari HRIS (bisa diubah), lalu anggota baru.
  final RxList<PtkpFamily> family;
  final note = TextEditingController();
  final errors = <String, String>{}.obs;
  final isSubmitting = false.obs;

  @override
  void onClose() {
    note.dispose();
    super.onClose();
  }

  bool isNew(PtkpFamily f) => f.id == null;
  bool isChanged(PtkpFamily f) => f.id != null && !data.family.any((o) => o.id == f.id && o.sameAs(f));

  /// Yang dikirim: anggota baru dan yang diubah saja.
  List<PtkpFamily> get familyChanges => [for (final f in family) if (isNew(f) || isChanged(f)) f];

  void pickCode(String value) {
    code.value = value;
    errors.remove('code');
  }

  Future<void> addFile(ImageSource source) async {
    final f = await ImagePicker().pickImage(source: source, imageQuality: 75, maxWidth: 1600);
    if (f == null) return;
    final bytes = await f.readAsBytes();
    if (bytes.length > data.maxFileMb * 1024 * 1024) {
      CustomToast.error('Each attachment can be at most @max MB'.trWith({'max': '${data.maxFileMb}'}));
      return;
    }
    files.add(PtkpFile(f.name, base64Encode(bytes)));
    errors.remove('files');
  }

  bool validate() {
    errors.clear();
    if (code.value == null) errors['code'] = 'Choose the new PTKP status'.tr;
    if (files.isEmpty) errors['files'] = 'Attach the proof of the change'.tr;
    return errors.isEmpty;
  }

  Map<String, dynamic> toJson() => {
        'ptkp_code': code.value,
        // nama dari galeri HP acak (image_picker_984DA9FF…); HR melihat "Bukti PTKP 1.jpg"
        'attachments': [for (var i = 0; i < files.length; i++) {'name': 'Bukti PTKP ${i + 1}.${files[i].name.split('.').last.toLowerCase()}', 'content': files[i].content}],
        if (familyChanges.isNotEmpty) 'family': [for (final f in familyChanges) f.toJson()],
        if (note.text.trim().isNotEmpty) 'note': note.text.trim(),
      };

  Future<void> submit() async {
    if (isSubmitting.value) return;
    if (!validate()) {
      CustomToast.error('Check the highlighted fields'.tr);
      jumpToError(errors.values);
      return;
    }
    isSubmitting.value = true;
    try {
      final changes = familyChanges.length;
      final ok = await ConfirmDialog.show(
        title: 'Send this PTKP change?'.tr,
        message: [
          '${data.current ?? '-'} → ${code.value} (${ptkpMeaning(code.value)}).',
          if (changes > 0) 'Family data changes: @count.'.trWith({'count': '$changes'}),
          'HR checks the proof and decides.'.tr,
        ].join(' '),
        confirmText: 'Submit'.tr,
        cancelText: 'Check again'.tr,
        icon: Icons.family_restroom_rounded,
      );
      if (!ok) return;
      LoadingDialog.show(message: 'Sending your PTKP change...'.tr);
      final (success, message) = await ServicePtkp().send(toJson());
      LoadingDialog.hide();
      if (!success) {
        CustomToast.error(message.isEmpty ? "Couldn't send your PTKP change".tr : message);
        return;
      }
      Get.back();
      if (Get.isRegistered<ControllerPtkp>()) Get.find<ControllerPtkp>().load();
      CustomToast.success(message.isEmpty ? 'Your PTKP change is sent to HR'.tr : message);
    } finally {
      isSubmitting.value = false;
    }
  }
}
