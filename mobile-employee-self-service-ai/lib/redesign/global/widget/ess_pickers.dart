import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_bottom_sheet.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_button.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_calendar.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_rows.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_wheel.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

/// Picker tanggal satu hari (canvas DatePicker): sheet dengan kalender, Cancel / Done.
class DatePickerSheet {
  DatePickerSheet._();

  static Future<DateTime?> show({
    required String title,
    String? subtitle,
    DateTime? initial,
    DateTime? firstDate,
    DateTime? lastDate,
    List<DateTime> holidays = const [],
  }) {
    return EssBottomSheet.show<DateTime>(
      title: title,
      subtitle: subtitle,
      showClose: false,
      scrollable: true,
      child: _DatePickerBody(initial: initial, firstDate: firstDate, lastDate: lastDate, holidays: holidays),
    );
  }
}

class _DatePickerBody extends StatefulWidget {
  const _DatePickerBody({this.initial, this.firstDate, this.lastDate, required this.holidays});

  final DateTime? initial;
  final DateTime? firstDate;
  final DateTime? lastDate;
  final List<DateTime> holidays;

  @override
  State<_DatePickerBody> createState() => _DatePickerBodyState();
}

class _DatePickerBodyState extends State<_DatePickerBody> {
  late DateTime? _picked = widget.initial;
  late DateTime _month = widget.initial ?? _todayInRange();

  /// Belum ada tanggal: buka di bulan hari ini, digeser ke dalam rentang first/last bila di luar.
  DateTime _todayInRange() {
    final today = dateOnly(DateTime.now());
    if (widget.firstDate != null && today.isBefore(dateOnly(widget.firstDate!))) return widget.firstDate!;
    if (widget.lastDate != null && today.isAfter(dateOnly(widget.lastDate!))) return widget.lastDate!;
    return today;
  }

  bool _enabled(DateTime d) {
    final day = dateOnly(d);
    if (widget.firstDate != null && day.isBefore(dateOnly(widget.firstDate!))) return false;
    if (widget.lastDate != null && day.isAfter(dateOnly(widget.lastDate!))) return false;
    return true;
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EssMonthCalendar(
          month: _month,
          onMonthChanged: (m) => setState(() => _month = m),
          selected: _picked == null ? const [] : [_picked!],
          onDayTap: (d) => setState(() => _picked = d),
          holidays: widget.holidays,
          isEnabled: _enabled,
          firstMonth: widget.firstDate,
          lastMonth: widget.lastDate,
        ),
        SizedBox(height: 6.sp),
        Text(
          _picked == null ? 'Pick a day'.tr : DateFormat('EEE d MMM y').format(_picked!),
          textAlign: TextAlign.center,
          style: AppText.label.copyWith(color: appInk),
        ),
        SizedBox(height: 12.sp),
        Row(children: [
          Expanded(child: EssButton(label: 'Cancel'.tr, variant: EssButtonVariant.secondary, size: EssButtonSize.medium, onPressed: () => Get.back())),
          SizedBox(width: 8.sp),
          Expanded(child: EssButton(label: 'Done'.tr, size: EssButtonSize.medium, onPressed: _picked == null ? null : () => Get.back(result: _picked))),
        ]),
      ],
    );
  }
}

/// Picker jam (canvas TimePicker): dua roda jam dan menit, Cancel / Done.
class TimePickerSheet {
  TimePickerSheet._();

  static Future<TimeOfDay?> show({required String title, String? subtitle, TimeOfDay? initial}) {
    return EssBottomSheet.show<TimeOfDay>(
      title: title,
      subtitle: subtitle,
      showClose: false,
      child: _TimePickerBody(initial: initial ?? const TimeOfDay(hour: 8, minute: 0)),
    );
  }
}

class _TimePickerBody extends StatefulWidget {
  const _TimePickerBody({required this.initial});

  final TimeOfDay initial;

  @override
  State<_TimePickerBody> createState() => _TimePickerBodyState();
}

class _TimePickerBodyState extends State<_TimePickerBody> {
  late int _hour = widget.initial.hour;
  late int _minute = widget.initial.minute;

  static List<String> _twoDigits(int n) => [for (var i = 0; i < n; i++) i.toString().padLeft(2, '0')];

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Stack(
          alignment: Alignment.center,
          children: [
            EssWheel.band(),
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                EssWheel(items: _twoDigits(24), value: _hour, looping: true, label: 'Hour'.tr, onChanged: (v) => setState(() => _hour = v)),
                Text(':', style: AppText.title.copyWith(fontSize: 22.sp, fontWeight: FontWeight.w500)),
                EssWheel(items: _twoDigits(60), value: _minute, looping: true, label: 'Minute'.tr, onChanged: (v) => setState(() => _minute = v)),
              ],
            ),
          ],
        ),
        SizedBox(height: 12.sp),
        Row(children: [
          Expanded(child: EssButton(label: 'Cancel'.tr, variant: EssButtonVariant.secondary, size: EssButtonSize.medium, onPressed: () => Get.back())),
          SizedBox(width: 8.sp),
          Expanded(child: EssButton(label: 'Done'.tr, size: EssButtonSize.medium, onPressed: () => Get.back(result: TimeOfDay(hour: _hour, minute: _minute)))),
        ]),
      ],
    );
  }
}

/// Pilih sumber foto (canvas ImageSource): Take photo / Gallery, tanpa panah dan garis. Dibuka dari kotak Upload.
class ImageSourceSheet {
  ImageSourceSheet._();

  static Future<ImageSource?> show({String title = 'Add attachment', String? subtitle}) {
    return EssBottomSheet.show<ImageSource>(
      title: title.tr,
      subtitle: subtitle,
      child: Column(children: [
        EssActionRow(
          icon: Icons.photo_camera_outlined,
          label: 'Take photo'.tr,
          showChevron: false,
          showDivider: false,
          onTap: () => Get.back(result: ImageSource.camera),
        ),
        EssActionRow(
          icon: Icons.photo_library_outlined,
          label: 'Gallery'.tr,
          showChevron: false,
          showDivider: false,
          onTap: () => Get.back(result: ImageSource.gallery),
        ),
      ]),
    );
  }
}

/// "08:05" dari TimeOfDay (format yang dikirim ke API).
String formatTime24(TimeOfDay? t) => t == null ? '' : '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';

/// TimeOfDay dari "08:05" / "08:05:00".
TimeOfDay? parseTime(String? s) {
  if (s == null) return null;
  final p = s.split(':');
  if (p.length < 2) return null;
  final h = int.tryParse(p[0]), m = int.tryParse(p[1]);
  return h == null || m == null ? null : TimeOfDay(hour: h, minute: m);
}
