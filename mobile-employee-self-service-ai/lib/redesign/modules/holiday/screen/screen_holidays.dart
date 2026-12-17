import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/model/model_leave.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/controller/controller_notification.dart';

/// Hari terdekat yang belum lewat (hari ini ikut), atau null.
ModelHoliday? nextHoliday(List<ModelHoliday> list, {DateTime? now}) {
  final n = now ?? DateTime.now();
  final today = DateTime(n.year, n.month, n.day);
  return list.firstWhereOrNull((h) => !h.date!.isBefore(today));
}

/// "in 79 days", "tomorrow", "today".
String daysUntil(DateTime d, {DateTime? now}) {
  final n = now ?? DateTime.now();
  final days = DateTime(d.year, d.month, d.day).difference(DateTime(n.year, n.month, n.day)).inDays;
  return switch (days) { 0 => 'today'.tr, 1 => 'tomorrow'.tr, _ => 'in @days days'.trWith({'days': '$days'}) };
}

/// Hari libur (canvas Holidays): libur berikutnya, yang akan datang, dan yang sudah lewat tahun ini.
/// Data GET /get_holiday (trn_hari_libur, diisi HR), disimpan di HP lewat ControllerNotification jadi tetap tampil tanpa sinyal.
class ScreenHolidays extends StatefulWidget {
  const ScreenHolidays({super.key});

  @override
  State<ScreenHolidays> createState() => _ScreenHolidaysState();
}

class _ScreenHolidaysState extends State<ScreenHolidays> {
  @override
  void initState() {
    super.initState();
    ControllerNotification.to.sync();
  }

  @override
  Widget build(BuildContext context) {
    final s = ControllerNotification.to;
    return Obx(() {
      final now = DateTime.now();
      final today = DateTime(now.year, now.month, now.day);
      final all = s.holidays.toList();
      final next = nextHoliday(all, now: now);
      final coming = all.where((h) => !h.date!.isBefore(today) && h != next).toList();
      final earlier = all.where((h) => h.date!.isBefore(today) && h.date!.year == now.year).toList().reversed.toList();
      final thisYear = all.where((h) => h.date!.year == now.year).length;
      return EssScaffold(
        onRefresh: s.sync,
        header: EssHeader(
          eyebrow: 'Time management'.tr,
          title: 'Holidays'.tr,
          subtitle: thisYear == 0 ? 'Set by HR'.tr : '@thisYear holidays in @year · set by HR'.trWith({'thisYear': '$thisYear', 'year': '${now.year}'}),
        ),
        children: [
          if (all.isEmpty)
            EmptyView(
              title: s.lastSync.value == null ? 'Holidays are on the way'.tr : 'No holidays yet'.tr,
              message: s.lastSync.value == null ? 'Connect to the internet once to load the holiday list.'.tr : 'HR has not added holidays for this year.'.tr,
              icon: Icons.event_available_outlined,
            )
          else ...[
            if (next != null)
              EssCard(
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  Text('NEXT HOLIDAY'.tr, style: AppText.caption.copyWith(letterSpacing: 0.7, fontWeight: FontWeight.w600)),
                  SizedBox(height: 10.sp),
                  Row(children: [
                    _DateBox(next.date!),
                    SizedBox(width: 12.sp),
                    Expanded(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text(next.description ?? 'Holiday'.tr, style: AppText.bodyStrong.copyWith(fontSize: 15.sp)),
                        Text(DateFormat('EEE d MMM').format(next.date!), style: AppText.caption),
                      ]),
                    ),
                    EssBadge(label: daysUntil(next.date!, now: now)),
                  ]),
                ]),
              ),
            if (coming.isNotEmpty) ...[
              _Label('Coming up'.tr),
              for (final h in coming)
                Container(
                  padding: EdgeInsets.symmetric(vertical: 10.sp),
                  decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
                  child: Row(children: [
                    _DateBox(h.date!),
                    SizedBox(width: 12.sp),
                    Expanded(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text(h.description ?? 'Holiday'.tr, style: AppText.bodyStrong),
                        Text('${DateFormat('EEE d MMM').format(h.date!)} · ${daysUntil(h.date!, now: now)}', style: AppText.caption),
                      ]),
                    ),
                  ]),
                ),
            ],
            if (earlier.isNotEmpty) ...[
              _Label('Earlier in @year'.trWith({'year': '${now.year}'})),
              for (final h in earlier)
                Container(
                  padding: EdgeInsets.symmetric(vertical: 8.sp),
                  decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
                  child: Row(children: [
                    SizedBox(width: 76.sp, child: Text(DateFormat('EEE d MMM').format(h.date!), style: AppText.caption)),
                    Expanded(child: Text(h.description ?? 'Holiday'.tr, style: AppText.body.copyWith(color: appTextMuted))),
                  ]),
                ),
            ],
            SizedBox(height: 14.sp),
            Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Padding(padding: EdgeInsets.only(top: 2.sp), child: Icon(Icons.info_outline_rounded, size: 14.sp, color: appTextMuted)),
              SizedBox(width: 8.sp),
              Expanded(child: Text('From the HR holiday list. You get a notification the day before each holiday.'.tr, style: AppText.caption)),
            ]),
            SizedBox(height: 16.sp),
          ],
        ],
      );
    });
  }
}

class _Label extends StatelessWidget {
  const _Label(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.only(top: 18.sp, bottom: 2.sp),
        child: Text(text.toUpperCase(), style: AppText.caption.copyWith(letterSpacing: 0.7, fontWeight: FontWeight.w600)),
      );
}

/// Kotak tanggal "25 / DEC" (canvas Holidays).
class _DateBox extends StatelessWidget {
  const _DateBox(this.date);

  final DateTime date;

  @override
  Widget build(BuildContext context) => Container(
        width: 44.sp,
        height: 44.sp,
        decoration: BoxDecoration(color: appBlueSoft, borderRadius: BorderRadius.circular(10.sp)),
        child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
          Text('${date.day}', style: AppText.bodyStrong.copyWith(fontSize: 15.sp, fontWeight: FontWeight.w600, color: appBlue, height: 1.1)),
          Text(DateFormat('MMM').format(date).toUpperCase(), style: AppText.caption.copyWith(fontSize: 10.5.sp, letterSpacing: 0.6, color: appBlue, height: 1.1)),
        ]),
      );
}
