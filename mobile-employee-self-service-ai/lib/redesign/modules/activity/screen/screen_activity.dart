import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/activity/controller/controller_activity.dart';
import 'package:mobile_employee_self_service/redesign/modules/attendance/screen/screen_attendance.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Kalender aktivitas (canvas Calendar): kalender di header navy, daftar aktivitas hari terpilih di bawah.
/// Titik biru: hari dengan aktivitas atau pengajuan (GET /monthly_activity); angka merah: hari libur.
class ScreenActivity extends StatelessWidget {
  ScreenActivity({super.key});

  final controller = findOrPutController(() => ControllerActivity());

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final day = controller.selected.value;
      final holiday = controller.selectedHoliday;
      // Koreksi kehadiran hanya untuk hari sebelum hari ini
      final isPast = day.isBefore(dateOnly(DateTime.now()));
      return EssScaffold(
        onRefresh: () => Future.wait([controller.select(day), controller.loadMonth(controller.month.value)]),
        header: EssHeader(
          // Canvas Calendar: bulan di baris atas, tanpa judul besar.
          topCenter: EssMonthNav(month: controller.month.value, onMonthChanged: (m) => controller.month.value = m),
          bottom: Column(children: [
            EssMonthCalendar(
              onDark: true,
              showNav: false,
              month: controller.month.value,
              onMonthChanged: (m) => controller.month.value = m,
              selected: [day],
              onDayTap: controller.select,
              holidays: controller.holidayDates,
              dots: {for (final d in controller.marked.keys) d: appToastInfo},
            ),
            SizedBox(height: 6.sp),
            Row(children: [
              Container(width: 6.sp, height: 6.sp, decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: appOnDarkMuted))),
              SizedBox(width: 5.sp),
              Text('Holiday'.tr, style: AppText.caption.copyWith(fontSize: 11.sp, color: appOnDarkFaint)),
              SizedBox(width: 14.sp),
              Container(width: 10.sp, height: 10.sp, decoration: BoxDecoration(borderRadius: BorderRadius.circular(3.sp), border: Border.all(color: appOnDarkFaint))),
              SizedBox(width: 5.sp),
              Text('Today'.tr, style: AppText.caption.copyWith(fontSize: 11.sp, color: appOnDarkFaint)),
              SizedBox(width: 14.sp),
              Container(width: 6.sp, height: 6.sp, decoration: const BoxDecoration(shape: BoxShape.circle, color: appToastInfo)),
              SizedBox(width: 5.sp),
              Text('Activity / request'.tr, style: AppText.caption.copyWith(fontSize: 11.sp, color: appOnDarkFaint)),
            ]),
          ]),
        ),
        children: [
          Row(children: [
            Expanded(child: Text(DateFormat('EEEE, d MMM').format(day), style: AppText.title.copyWith(fontWeight: FontWeight.w500))),
            if (holiday != null) EssBadge(label: holiday.description ?? 'Holiday'.tr, color: appDanger, background: appDangerSoft),
          ]),
          SizedBox(height: 8.sp),
          if (controller.isLoading.value)
            const LoadingView(count: 2, itemHeight: 64)
          else if (controller.failed.value)
            ErrorView(title: "Couldn't load this day".tr, onRetry: () => controller.select(day))
          else if (controller.items.isEmpty)
            EmptyView(title: 'No activity on this day'.tr, message: holiday != null ? 'It is a holiday.'.tr : null, icon: Icons.event_busy_outlined)
          else
            for (final a in controller.items)
              Builder(builder: (_) {
                final (title, icon, color, bg) = a.look;
                final status = a.appStatus;
                return Container(
                  padding: EdgeInsets.symmetric(vertical: 12.sp),
                  decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
                  child: Row(children: [
                    Container(
                      width: 36.sp,
                      height: 36.sp,
                      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(10.sp)),
                      child: Icon(icon, size: 18.sp, color: color),
                    ),
                    SizedBox(width: 12.sp),
                    Expanded(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text(title.tr, style: AppText.bodyStrong),
                        if ((a.deskripsi ?? '').isNotEmpty) Text(a.deskripsi!, style: AppText.caption),
                        if ((a.shift ?? '').isNotEmpty) Text('Shift @shift'.trWith({'shift': '${a.shift}'}), style: AppText.caption),
                      ]),
                    ),
                    if (status != AppStatus.unknown) StatusBadge(status) else if ((a.status ?? '').isNotEmpty) Text(a.status!.tr, style: AppText.caption),
                  ]),
                );
              }),
          if (isPast) ...[
            SizedBox(height: 4.sp),
            InkWell(
              onTap: () => Get.to(() => ScreenAttendanceForm(date: day)),
              child: Padding(
                padding: EdgeInsets.symmetric(vertical: 8.sp),
                child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Icon(Icons.info_outline_rounded, size: 16.sp, color: appTextMuted),
                  SizedBox(width: 10.sp),
                  Expanded(
                    child: Text.rich(TextSpan(text: 'Wrong time? '.tr, style: AppText.label.copyWith(color: appInkSoft), children: [
                      TextSpan(text: 'Apply attendance correction'.tr, style: AppText.label.copyWith(color: appBlueBright)),
                      TextSpan(text: ' for this day.'.tr),
                    ])),
                  ),
                ]),
              ),
            ),
          ],
        ],
      );
    });
  }
}
