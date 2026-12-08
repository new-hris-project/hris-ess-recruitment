import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/model/model_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/screen/screen_member_status.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/services/service_member.dart';

/// Detail kehadiran satu anggota tim per bulan (canvas MemberAttendance): angka bulan itu dan jam masuk/keluar per hari,
/// dikelompokkan per minggu, terbaru dulu. Akhir pekan dan hari libur tidak ditampilkan.
class ScreenMemberAttendance extends StatefulWidget {
  const ScreenMemberAttendance({super.key, required this.member, required this.day, required this.month});

  final ModelTeamMember member;

  /// Hari yang dipilih di MSS: bulan itu dihitung sampai hari ini.
  final DateTime day;
  final DateTime month;

  @override
  State<ScreenMemberAttendance> createState() => _ScreenMemberAttendanceState();
}

class _ScreenMemberAttendanceState extends State<ScreenMemberAttendance> {
  late DateTime _month = widget.month;
  ModelMemberMonth? _data;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load(_month);
  }

  Future<void> _load(DateTime month) async {
    setState(() {
      _month = month;
      _data = null;
      _error = null;
    });
    try {
      final d = await loadMemberMonth(widget.member, widget.day, month);
      if (mounted && _month == month) setState(() => _data = d);
    } on MemberApiException catch (e) {
      if (mounted && _month == month) setState(() => _error = e.message);
    }
  }

  Future<void> _pickMonth() async {
    final months = memberMonths(widget.day);
    final picked = await EssBottomSheet.show<DateTime>(
      title: 'Month'.tr,
      subtitle: 'Attendance of the last four months'.tr,
      child: Wrap(spacing: 8.sp, runSpacing: 8.sp, children: [
        for (final m in months) EssChip(label: DateFormat('MMMM y').format(m), selected: m == _month, onTap: () => Get.back(result: m)),
      ]),
    );
    if (picked != null && picked != _month) await _load(picked);
  }

  @override
  Widget build(BuildContext context) {
    final m = widget.member;
    final a = _data;
    return EssScaffold(
      onRefresh: () => _load(_month),
      header: EssHeader(
        bright: true,
        actions: [EssHeaderPill(label: DateFormat('MMMM y').format(_month), dropdown: true, onTap: _pickMonth)],
        eyebrow: [m.name, m.position].whereType<String>().where((x) => x.isNotEmpty).join(' · '),
        titleWidget: Text('Attendance detail'.tr, style: AppText.display.copyWith(fontSize: 30.sp)),
        subtitle: a == null ? ' ' : '@value% attended · @attended of @workingDays working days@value2 · shift @shiftStart – @shiftEnd'.trWith({'value': '${(a.rate * 100).round()}', 'attended': '${a.attended}', 'workingDays': '${a.workingDays}', 'value2': a.until != null ? ' so far'.tr : '', 'shiftStart': a.shiftStart, 'shiftEnd': a.shiftEnd}),
      ),
      children: _error != null
          ? [ErrorView(title: "Couldn't load attendance".tr, message: _error!, onRetry: () => _load(_month))]
          : a == null
              ? [const LoadingView(count: 5, itemHeight: 64)]
              : [
                  Container(
                    padding: EdgeInsets.only(bottom: 12.sp),
                    decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appLine))),
                    child: EssFigureRow(figures: [
                      ('On time'.tr, '${a.onTime}', appSuccess),
                      ('Late'.tr, '${a.late}', appWarning),
                      ('Leave/trip'.tr, '${a.leave}', appBlue),
                      ('Absent'.tr, '${a.absent}', appDanger),
                    ]),
                  ),
                  Container(
                    padding: EdgeInsets.symmetric(vertical: 12.sp),
                    decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appLine))),
                    child: EssFigureRow(figures: [
                      ('Avg check-in'.tr, a.avgCheckIn ?? '–', appInk),
                      ('Total late'.tr, '@totalLateMinutes min'.trWith({'totalLateMinutes': '${a.totalLateMinutes}'}), a.totalLateMinutes > 0 ? appWarning : appInk),
                    ]),
                  ),
                  if (a.listed.isEmpty) EmptyView(title: 'No working days yet'.tr),
                  for (final (title, days) in _weeks(a.listed)) ...[
                    Padding(
                      padding: EdgeInsets.only(top: 16.sp, bottom: 2.sp),
                      child: Text(title, style: AppText.title.copyWith(fontWeight: FontWeight.w500)),
                    ),
                    for (final (i, d) in days.indexed) _DayRow(day: d, today: a.until, first: i == 0),
                  ],
                  Padding(
                    padding: EdgeInsets.only(top: 12.sp),
                    child: Text('Weekends and public holidays are not listed. Times come from the check-in device.'.tr, style: AppText.caption.copyWith(height: 1.5)),
                  ),
                  SizedBox(height: 16.sp),
                ],
    );
  }
}

/// Kelompok per minggu (Senin–Minggu) dari daftar hari terbaru dulu: ("Week 2 · 5 – 7 Oct", hari-harinya).
List<(String, List<ModelMemberDay>)> _weeks(List<ModelMemberDay> days) {
  final groups = <int, List<ModelMemberDay>>{};
  for (final d in days) {
    final firstMonday = DateTime(d.date.year, d.date.month, 1).weekday - 1;
    groups.putIfAbsent((d.date.day - 1 + firstMonday) ~/ 7 + 1, () => []).add(d);
  }
  return [
    for (final e in groups.entries)
      (
        'Week @key · @day – @value'.trWith({'key': '${e.key}', 'day': '${e.value.last.date.day}', 'value': DateFormat('d MMM').format(e.value.first.date)}),
        e.value,
      ),
  ];
}

/// Satu hari (canvas MemberAttendance): hari, jam In / Out, lokasi dan keterangan, badge status.
class _DayRow extends StatelessWidget {
  const _DayRow({required this.day, required this.today, required this.first});

  final ModelMemberDay day;
  final DateTime? today;
  final bool first;

  @override
  Widget build(BuildContext context) {
    final s = day.status;
    final present = s == MemberDayStatus.onTime || s == MemberDayStatus.late;
    final isToday = today != null && DateUtils.isSameDay(day.date, today);
    final note = switch (s) {
      MemberDayStatus.leave => 'On leave or business trip'.tr,
      MemberDayStatus.absent => 'No check-in'.tr,
      _ => [
          if (day.location != null) day.location!,
          if (day.lateMinutes > 0) '@lateMinutes min late'.trWith({'lateMinutes': '${day.lateMinutes}'}),
          if (isToday && day.checkOut == null) 'still checked in'.tr else if (day.worked != null) day.worked!,
        ].join(' · '),
    };
    Widget time(String label, String? v, Color color) => Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(label, style: AppText.caption),
            Text(v ?? '–', style: AppText.bodyStrong.copyWith(fontSize: 15.sp, fontWeight: FontWeight.w600, color: color)),
          ]),
        );
    return Container(
      padding: EdgeInsets.symmetric(vertical: 12.sp),
      decoration: BoxDecoration(border: first ? null : const Border(top: BorderSide(color: appSurfaceMuted))),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        SizedBox(
          width: 40.sp,
          child: Column(children: [
            Text(DateFormat('EEE').format(day.date), style: AppText.caption),
            Text('${day.date.day}', style: AppText.title),
          ]),
        ),
        SizedBox(width: 12.sp),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            if (present)
              Row(children: [
                time('In'.tr, day.checkIn, s == MemberDayStatus.late ? appWarning : appInk),
                SizedBox(width: 8.sp),
                time('Out'.tr, day.checkOut, appInk),
              ]),
            if (present) SizedBox(height: 4.sp),
            Row(children: [
              if (present) ...[Icon(Icons.location_on_outlined, size: 12.sp, color: appTextMuted), SizedBox(width: 4.sp)],
              Expanded(child: Text(note, style: AppText.caption)),
            ]),
          ]),
        ),
        SizedBox(width: 8.sp),
        EssBadge(label: s.label, color: s.color, background: s.background),
      ]),
    );
  }
}
