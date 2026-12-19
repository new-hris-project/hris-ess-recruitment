import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/widgets/approver_note.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/controller/controller_leave.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/model/model_leave.dart';

/// Form cuti (canvas LeaveForm): jenis, tanggal di kalender, jam (izin per jam), alasan, lampiran.
class ScreenLeaveForm extends StatelessWidget {
  ScreenLeaveForm({super.key});

  // Form selalu mulai bersih, jadi controller baru tiap kali dibuka.
  final controller = Get.put(ControllerLeaveForm(), tag: null, permanent: false);

  String _typeCaption(ModelLeaveType t) {
    if (t.needTime) return 'Pick start and end time instead of days'.tr;
    if (t.needsAttachment) return 'Attachment required'.tr;
    final left = controller.annualLeft, total = controller.annualTotal;
    if (t.usesAnnualBalance) return [if (total != null) 'Max @total days a year'.trWith({'total': '$total'}) else if (t.maxDay != null) _maxDays(t.maxDay!), if (left != null) '@left left'.trWith({'left': '$left'})].join(' · ');
    return t.maxDay == null ? '' : _maxDays(t.maxDay!);
  }

  static String _maxDays(int n) => n == 1 ? 'Max 1 day'.tr : 'Max @maxDay days'.trWith({'maxDay': '$n'});

  /// Sisa saldo setelah pengajuan ini; kalau minus, tulis kelebihannya (bukan "-1 days left").
  static String _leftAfter(int n) {
    if (n < 0) return n == -1 ? '1 day over your balance'.tr : '@count days over your balance'.trWith({'count': '${-n}'});
    return n == 1 ? '1 day left after this'.tr : '@value days left after this'.trWith({'value': '$n'});
  }

  Future<void> _pickType() async {
    final picked = await EssBottomSheet.show<ModelLeaveType>(
      title: 'Select leave type'.tr,
      subtitle: 'Balance and limit come from your leave plafon'.tr,
      scrollable: true,
      child: Column(children: [
        for (final t in controller.types)
          EssActionRow(
            icon: t.needTime ? Icons.schedule_outlined : Icons.event_outlined,
            label: t.name ?? '-',
            caption: _typeCaption(t).isEmpty ? null : _typeCaption(t),
            onTap: () => Get.back(result: t),
          ),
      ]),
    );
    if (picked != null) controller.pickType(picked);
  }

  Future<void> _pickTime(bool start) async {
    final t = await TimePickerSheet.show(
      title: start ? 'Start time'.tr : 'End time'.tr,
      subtitle: 'Hourly permission'.tr,
      initial: start ? controller.startTime.value : (controller.endTime.value ?? controller.startTime.value),
    );
    if (t == null) return;
    if (start) {
      controller.startTime.value = t;
    } else {
      controller.endTime.value = t;
    }
    controller.timeError.value = null;
  }

  /// Satu kotak Upload membuka pilihan Take photo / Gallery (canvas ImageSource).
  Future<void> _addImage() async {
    final s = await ImageSourceSheet.show(title: 'Upload attachment'.tr, subtitle: 'Doctor letter or other supporting photo'.tr);
    if (s != null) await controller.addImage(s);
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final t = controller.type.value;
      final count = controller.dates.length;
      final hourly = t?.needTime ?? false;
      final left = controller.annualLeft;
      final headline = hourly && controller.startTime.value != null && controller.endTime.value != null
          ? '${formatTime24(controller.startTime.value)} – ${formatTime24(controller.endTime.value)}'
          : '$count ${count == 1 ? 'day'.tr : 'days'.tr}';
      final sub = [
        if (count > 0) Format.dateRange(DateFormat('yyyy-MM-dd').format(controller.dates.first), DateFormat('yyyy-MM-dd').format(controller.dates.last)),
        if (t?.usesAnnualBalance == true && left != null) _leftAfter(left - count),
      ].join(' · ');
      final monthHolidays = controller.holidays.where((h) => h.date != null && h.date!.year == controller.month.value.year && h.date!.month == controller.month.value.month).toList();

      return EssScaffold(
        header: EssHeader(
          leading: EssHeaderLeading.close,
          bright: true,
          eyebrow: 'Leave request'.tr,
          titleWidget: Text(headline, style: AppText.hero),
          subtitle: sub.isEmpty ? 'Pick a leave type and the days you will be away.'.tr : sub,
        ),
        bottomBar: EssBottomBar(children: [EssButton(label: 'Submit leave'.tr, onPressed: controller.isLoading.value ? null : controller.submit)]),
        children: [
          if (controller.isLoading.value)
            const LoadingView(count: 4, itemHeight: 60)
          else ...[
            if (controller.superiorMissing) EssInfoNote(ControllerLeaveForm.superiorMissingText, icon: Icons.support_agent_outlined, top: 0, bottom: 6.sp),
            EssPickerRow(
              label: 'Leave type'.tr,
              required: true,
              value: t?.name,
              caption: t == null ? null : _typeCaption(t),
              placeholder: 'Select leave type'.tr,
              error: controller.typeError.value,
              onTap: _pickType,
            ),
            EssFormSection('Dates'.tr, required: true, caption: 'Tap the days you will be away.'.tr),
            SizedBox(height: 12.sp),
            Container(
              padding: EdgeInsets.all(12.sp),
              decoration: BoxDecoration(borderRadius: BorderRadius.circular(radiusCard), border: Border.all(color: controller.dateError.value != null ? appDanger : appLine)),
              child: Column(children: [
                EssMonthCalendar(
                  month: controller.month.value,
                  onMonthChanged: (m) => controller.month.value = m,
                  selected: controller.dates.toList(),
                  onDayTap: controller.toggleDay,
                  holidays: controller.holidayDates,
                  isEnabled: controller.isDateAllowed,
                  firstMonth: controller.firstDate,
                  lastMonth: controller.lastDate,
                ),
                // Canvas: keterangan hari libur di kiri, Clear di kanan, di dalam kotak kalender.
                Padding(
                  padding: EdgeInsets.only(top: 6.sp),
                  child: Row(children: [
                    Expanded(
                      child: Wrap(spacing: 12.sp, runSpacing: 4.sp, children: [
                        for (final h in monthHolidays)
                          Row(mainAxisSize: MainAxisSize.min, children: [
                            Container(width: 6.sp, height: 6.sp, decoration: const BoxDecoration(color: appDanger, shape: BoxShape.circle)),
                            SizedBox(width: 6.sp),
                            Text('${h.description ?? 'Holiday'} · ${DateFormat('d MMM').format(h.date!)}', style: AppText.caption),
                          ]),
                      ]),
                    ),
                    if (count > 0)
                      InkWell(
                        onTap: controller.clearDates,
                        child: Padding(padding: EdgeInsets.symmetric(vertical: 4.sp), child: Text('Clear'.tr, style: AppText.label.copyWith(color: appBlue))),
                      ),
                  ]),
                ),
              ]),
            ),
            if (controller.dateError.value != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(controller.dateError.value!, style: AppText.caption.copyWith(color: appDanger))),
            if (hourly) ...[
              SizedBox(height: 8.sp),
              Container(
                decoration: BoxDecoration(border: Border(bottom: BorderSide(color: controller.timeError.value != null ? appDanger : appLine))),
                child: Row(children: [
                  Expanded(child: _TimeTile(label: 'Start time *'.tr, value: controller.startTime.value, onTap: () => _pickTime(true))),
                  SizedBox(width: 12.sp),
                  Expanded(child: _TimeTile(label: 'End time *'.tr, value: controller.endTime.value, onTap: () => _pickTime(false))),
                ]),
              ),
              if (controller.timeError.value != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(controller.timeError.value!, style: AppText.caption.copyWith(color: appDanger))),
            ] else
              EssPickerRow(label: 'Duration'.tr, value: count == 0 ? null : (count == 1 ? '1 day'.tr : '@days days'.trWith({'days': '$count'})), placeholder: 'Pick dates above'.tr), // tanpa onTap: tanpa panah
            EssTextField(
              label: 'Reason'.tr,
              required: true,
              hint: 'Explain your reason...'.tr,
              controller: controller.reason,
              maxLines: 3,
              maxLength: ControllerLeaveForm.reasonMax,
              error: controller.reasonError.value,
            ),
            EssFormSection('Attachments'.tr, required: t?.needsAttachment == true, note: t?.needsAttachment == true ? null : 'optional'.tr),
            SizedBox(height: 10.sp),
            EssPhotoGrid(
              images: controller.images.toList(),
              onAdd: _addImage,
              onRemove: controller.removeImage,
              onOpen: (i) => FileService.openBase64(controller.images, index: i),
            ),
            if (controller.attachmentError.value != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(controller.attachmentError.value!, style: AppText.caption.copyWith(color: appDanger))),
            if (!controller.superiorMissing) ApproverNote(unpaid: controller.hasUnpaidDays, suffix: 'They are notified as soon as you submit.'.tr),
          ],
        ],
      );
    });
  }
}

class _TimeTile extends StatelessWidget {
  const _TimeTile({required this.label, required this.value, required this.onTap});

  final String label;
  final TimeOfDay? value;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: EdgeInsets.symmetric(vertical: 14.sp),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(label, style: AppText.label),
          SizedBox(height: 4.sp),
          Text(value == null ? '--:--' : formatTime24(value), style: AppText.input.copyWith(fontWeight: FontWeight.w500, color: value == null ? appTextFaint : appInk)),
        ]),
      ),
    );
  }
}
