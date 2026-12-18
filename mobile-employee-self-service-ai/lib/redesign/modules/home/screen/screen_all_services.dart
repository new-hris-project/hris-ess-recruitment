import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/config/app_routes.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/holiday/screen/screen_holidays.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/controller/controller_home.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/controller/controller_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/mobil_pool/screen/screen_mobil_pool.dart';
import 'package:mobile_employee_self_service/redesign/modules/my_info/screen/screen_my_info.dart';
import 'package:mobile_employee_self_service/redesign/modules/navigation/screen/screen_main.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/controller/controller_notification.dart';
import 'package:mobile_employee_self_service/redesign/modules/offboarding/screen/screen_offboarding.dart';
import 'package:mobile_employee_self_service/redesign/modules/payslip/screen/screen_payslip.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptkp/screen/screen_ptkp.dart';
import 'package:mobile_employee_self_service/redesign/modules/sop/screen/screen_sop.dart';
import 'package:mobile_employee_self_service/redesign/modules/sop/services/service_sop.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Semua layanan (canvas Menu), dibuka dari tile MORE di Home: pencarian + ikon per kelompok.
/// My KPI (satu-satunya fitur "In development") dibuang dulu (pengguna 10-12-2026: KPI masih dikembangkan).
class ScreenAllServices extends StatefulWidget {
  const ScreenAllServices({super.key});

  @override
  State<ScreenAllServices> createState() => _ScreenAllServicesState();
}

class _ScreenAllServicesState extends State<ScreenAllServices> {
  String _query = '';

  List<_Group> _groups() {
    final leaveLeft = findOrPutController(() => ControllerHome()).dashboard.value?.leave?.available;
    final holiday = nextHoliday(ControllerNotification.to.holidays);
    void myTask(ProgramKind kind) {
      findOrPutController(() => ControllerMyTask()).setKind(kind);
      findOrPutController(() => ControllerMain()).open(ControllerMain.myTask);
      Get.back();
    }
    return [
      _Group('Time management'.tr, [
        _Item(Icons.calendar_month_outlined, 'Activity'.tr, appBlue, appBlueSoft, () => Get.toNamed(AppRoutes.activity)),
        _Item(Icons.fingerprint_rounded, 'Attendance Correction'.tr, appGreen, appGreenSoft, () => Get.toNamed(AppRoutes.attendance)),
        _Item(Icons.event_available_outlined, 'Holidays'.tr, appTeal, appTealSoft, () => Get.to(() => const ScreenHolidays()),
            caption: holiday == null ? null : 'Next: @value'.trWith({'value': DateFormat('d MMM').format(holiday.date!)})),
      ]),
      _Group('Request & submissions'.tr, [
        _Item(Icons.event_outlined, 'Leave'.tr, appBlue, appBlueSoft, () => Get.toNamed(AppRoutes.leave), caption: leaveLeft == null ? null : '@leaveLeft days left'.trWith({'leaveLeft': '$leaveLeft'})),
        _Item(Icons.flight_takeoff_rounded, 'Business Trip'.tr, appPurple, appPurpleSoft, () => Get.toNamed(AppRoutes.trip)),
        // Transport dan Hotel sekarang bagian dari Business trip (keputusan tim 2026-10-31). Disimpan, tidak dihapus.
        // _Item(Icons.directions_bus_outlined, 'Transport', appSky, appSkySoft, () => Get.toNamed(AppRoutes.transport)),
        // _Item(Icons.hotel_outlined, 'Hotel', appOrange, appOrangeSoft, () => Get.toNamed(AppRoutes.hotel)),
        // mobil pool tanpa perjalanan dinas: tanpa approval atasan, diproses OM di HRIS (18-12-2026)
        _Item(Icons.directions_car_outlined, 'Mobil Pool'.tr, appSky, appSkySoft, () => Get.to(() => ScreenMobilPool())),
        _Item(Icons.medical_services_outlined, 'Medical Claim'.tr, appDanger, appDangerSoft, () => Get.toNamed(AppRoutes.medical)),
        // perubahan PTKP: langsung ke HR (HRIS Personal Data Change), tanpa atasan
        _Item(Icons.family_restroom_rounded, 'PTKP change'.tr, appTeal, appTealSoft, () => Get.to(() => ScreenPtkp())),
      ]),
      _Group('Employee docs'.tr, [
        _Item(Icons.receipt_long_outlined, 'Payslip'.tr, appBlue, appBlueSoft, () => Get.to(() => ScreenPayslip())),
        // exit clearance dan exit interview dari HRIS: karyawan yang keluar, PIC, atasan langsung, PIC HRD
        _Item(Icons.assignment_turned_in_outlined, 'Exit clearance'.tr, appBlue, appBlueSoft, () => Get.to(() => const ScreenOffboarding())),
        _Item(Icons.apartment_rounded, 'Company Profile'.tr, appBlue, appBlueSoft, () => Get.toNamed(AppRoutes.company)),
        _Item(Icons.menu_book_outlined, 'SOP HR'.tr, appBlue, appBlueSoft, () => openSop(SopKind.hr)),
        _Item(Icons.library_books_outlined, 'SOP Non HR', appBlue, appBlueSoft, () => openSop(SopKind.nonHr)),
      ]),
      _Group('Development & my info'.tr, note: 'From Informance'.tr, [
        _Item(Icons.trending_up_rounded, 'IDP', appBlue, appBlueSoft, () => myTask(ProgramKind.idp)),
        _Item(Icons.workspace_premium_outlined, 'Talent Dev.'.tr, appBlue, appBlueSoft, () => myTask(ProgramKind.talent)),
        _Item(Icons.badge_outlined, 'My Info'.tr, appBlue, appBlueSoft, () => Get.to(() => const ScreenMyInfo())),
      ]),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final q = _query.trim().toLowerCase();
    final groups = [
      for (final g in _groups())
        if (q.isEmpty || g.items.any((i) => i.label.toLowerCase().contains(q)))
          _Group(g.title, note: g.note, [for (final i in g.items) if (q.isEmpty || i.label.toLowerCase().contains(q)) i]),
    ];

    return EssScaffold(
      header: EssHeader(
        title: 'All services'.tr,
        bottom: Container(
          height: 42.sp,
          padding: EdgeInsets.symmetric(horizontal: 14.sp),
          decoration: BoxDecoration(
            color: appOnDarkCard,
            borderRadius: BorderRadius.circular(radiusPill),
            border: Border.all(color: appOnDarkCardLine),
          ),
          child: Row(children: [
            Icon(Icons.search_rounded, size: 16.sp, color: appOnDarkFaint),
            SizedBox(width: 8.sp),
            Expanded(
              child: TextField(
                onChanged: (v) => setState(() => _query = v),
                style: AppText.body.copyWith(color: appOnDark),
                cursorColor: appOnDark,
                decoration: InputDecoration(
                  hintText: 'Search a service'.tr,
                  hintStyle: AppText.body.copyWith(color: appOnDarkFaint),
                  border: InputBorder.none,
                  isDense: true,
                  contentPadding: EdgeInsets.zero,
                ),
              ),
            ),
          ]),
        ),
      ),
      children: [
        if (groups.isEmpty) EmptyView(title: 'No service found'.tr, message: 'Nothing matches "@_query".'.trWith({'_query': _query}), icon: Icons.search_off_rounded),
        for (final g in groups) _GroupView(group: g),
      ],
    );
  }
}

class _Item {
  const _Item(this.icon, this.label, this.color, this.background, this.onTap, {this.caption});

  final IconData icon;
  final String label;
  final Color color;
  final Color background;
  final VoidCallback onTap;
  final String? caption;
}

class _Group {
  const _Group(this.title, this.items, {this.note});

  final String title;
  final List<_Item> items;
  final String? note;
}

class _GroupView extends StatelessWidget {
  const _GroupView({required this.group});

  final _Group group;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: EdgeInsets.only(top: 18.sp),
          child: Row(children: [
            Expanded(child: Text(group.title.toUpperCase(), style: AppText.caption.copyWith(letterSpacing: 0.7, fontWeight: FontWeight.w600))),
            if (group.note != null) Text(group.note!, style: AppText.caption),
          ]),
        ),
        Padding(
          padding: EdgeInsets.only(top: 12.sp, bottom: 6.sp),
          child: LayoutBuilder(builder: (context, c) {
            final w = (c.maxWidth - 3 * 8.sp) / 4;
            return Wrap(
              spacing: 8.sp,
              runSpacing: 16.sp,
              children: [for (final i in group.items) SizedBox(width: w, child: _ItemView(item: i))],
            );
          }),
        ),
      ],
    );
  }
}

class _ItemView extends StatelessWidget {
  const _ItemView({required this.item});

  final _Item item;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: item.onTap,
      borderRadius: BorderRadius.circular(16.sp),
      child: Column(
        children: [
          Container(
            width: 56.sp,
            height: 56.sp,
            decoration: BoxDecoration(color: item.background, borderRadius: BorderRadius.circular(16.sp)),
            child: Icon(item.icon, size: 24.sp, color: item.color),
          ),
          SizedBox(height: 8.sp),
          Text(item.label, textAlign: TextAlign.center, style: AppText.bodyStrong.copyWith(fontSize: 12.5.sp, height: 1.2)),
          if (item.caption != null) Text(item.caption!, textAlign: TextAlign.center, style: AppText.caption.copyWith(fontSize: 11.sp, height: 1.2)),
        ],
      ),
    );
  }
}
