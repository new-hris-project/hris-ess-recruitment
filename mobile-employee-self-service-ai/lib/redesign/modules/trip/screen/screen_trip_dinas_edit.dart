import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_dinas_edit.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip.dart';

/// Buka form ubah trip; controller baru tiap kali. true = tersimpan, daftar / detail perlu dimuat ulang.
Future<bool> openTripDinasEdit(DinasDetail trip) async {
  Get.delete<ControllerTripDinasEdit>(force: true);
  Get.put(ControllerTripDinasEdit(trip));
  final r = await Get.to(() => const ScreenTripDinasEdit());
  return r == true;
}

/// Edit request business trip baru: sama dengan langkah Trip form lama saat edit (tujuan, tanggal, deskripsi).
class ScreenTripDinasEdit extends StatelessWidget {
  const ScreenTripDinasEdit({super.key});

  ControllerTripDinasEdit get c => Get.find<ControllerTripDinasEdit>();

  Future<DateTime?> _date(String title, DateTime? initial, {DateTime? first}) {
    final today = dateOnly(DateTime.now());
    // Trip yang sudah berjalan: tanggal mulainya boleh tetap di masa lalu.
    final original = DateTime.tryParse(c.trip.startDate);
    final earliest = first ?? (original != null && original.isBefore(today) ? original : today);
    return DatePickerSheet.show(title: title, initial: initial, firstDate: earliest, lastDate: DateTime(today.year + 10, 12, 31));
  }

  @override
  Widget build(BuildContext context) {
    final t = c.trip;
    return Obx(
      () => EssScaffold(
        header: EssHeader(
          leading: EssHeaderLeading.close,
          eyebrow: 'Business Trip · #@id'.trWith({'id': t.id}),
          title: 'Edit trip'.tr,
          subtitle: t.route.isEmpty ? null : t.route,
        ),
        bottomBar: EssBottomBar(children: [
          EssButton(label: 'Cancel'.tr, variant: EssButtonVariant.secondary, onPressed: () => Get.back()),
          EssButton(label: 'Save changes'.tr, onPressed: c.saving.value ? null : c.save),
        ]),
        children: [
          if (c.backToApproval)
            EssInfoNote('This trip is already approved. Saving a change sends it to your superior to approve again.'.tr, icon: Icons.info_outline_rounded),
          EssTextField(label: 'Purpose of trip'.tr, required: true, controller: c.purpose, hint: 'e.g. Client meeting, audit'.tr, error: c.purposeError.value),
          TravelDatePair(
            startLabel: 'Start date *'.tr,
            endLabel: t.endDateEstimated ? 'End date (estimated) *'.tr : 'End date *'.tr,
            start: c.start.value,
            end: c.end.value,
            error: c.dateError.value,
            onStart: () async {
              final d = await _date('Start date'.tr, c.start.value);
              if (d != null) c.setStart(d);
            },
            onEnd: () async {
              final d = await _date('End date'.tr, c.end.value ?? c.start.value, first: c.start.value);
              if (d != null) c.setEnd(d);
            },
          ),
          EssTextField(label: 'Description'.tr, controller: c.description, hint: 'Add description about this business trip...'.tr, maxLines: 3),
          EssInfoNote('Destination dates move with the trip dates. Edit transport, hotel and guests from the trip detail. If a booking falls outside the new dates, Office Management fixes it.'.tr),
        ],
      ),
    );
  }
}
