import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/config/app_routes.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/controller/controller_home.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/model/model_dashboard.dart';
import 'package:mobile_employee_self_service/redesign/modules/holiday/screen/screen_holidays.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/widgets/home_widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/offline_data/screen/screen_offline.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/controller/controller_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/model/model_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/my_info/screen/screen_my_info.dart';
import 'package:mobile_employee_self_service/redesign/modules/navigation/screen/screen_main.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/screen/screen_notification.dart';
import 'package:mobile_employee_self_service/redesign/modules/requests/screen/screen_requests.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Tab Home (canvas Home). Pengumuman belum ada di API jadi tidak ditampilkan. KPI memakai data contoh
/// (ditandai "In development"); To do dan Next holiday memakai data asli.
class ScreenHome extends StatelessWidget {
  ScreenHome({super.key});

  final controller = findOrPutController(() => ControllerHome());

  /// "4 days expire 31 Mar" bila ada sisa periode lama yang hangus lebih dulu, "3 days borrowed" bila ada hutang cuti,
  /// selain itu "3 days used".
  static String _leaveCaption(DashboardLeave leave) {
    final p = leave.expiringFirst;
    if (p != null) {
      return (p.remainder == 1 ? '@count day expires @date' : '@count days expire @date')
          .trWith({'count': '${p.remainder}', 'date': DateFormat('d MMM').format(p.expDate!)});
    }
    if (leave.borrowed > 0) return (leave.borrowed == 1 ? '@count day borrowed' : '@count days borrowed').trWith({'count': '${leave.borrowed}'});
    return (leave.used == 1 ? '@count day used' : '@count days used').trWith({'count': '${leave.used}'});
  }

  @override
  Widget build(BuildContext context) {
    final user = Session.user;
    final now = DateTime.now();
    // Sama dengan Profile dan MSS: jabatan · unit (nama_organisasi), group hanya kalau unit kosong.
    final jobLine = [user?.namaJabatan, (user?.namaOrganisasi ?? '').isNotEmpty ? user?.namaOrganisasi : user?.groupOrganisasi].where((s) => s != null && s.isNotEmpty).join(' · ');

    return EssScaffold(
      underNav: true,
      onRefresh: () => Future.wait([controller.getDashboard(), notifications.sync()]),
      header: EssHeader(
        gradient: appHeaderGradientTab,
        leading: EssHeaderLeading.none,
        leadingWidget: Text.rich(TextSpan(
          text: Format.greeting(now),
          style: AppText.bodyStrong.copyWith(fontSize: 15.sp, fontWeight: FontWeight.w700, color: appOnDark),
          children: [TextSpan(text: ' · ${DateFormat('EEE d MMM').format(now)}', style: const TextStyle(fontWeight: FontWeight.w400, color: appOnDarkMuted))],
        )),
        actions: [
          Stack(children: [
            Material(
              color: appOnDarkCard,
              shape: const CircleBorder(),
              child: IconButton(
                tooltip: 'Notifications'.tr,
                onPressed: () => Get.to(() => const ScreenNotification()),
                icon: Icon(Icons.notifications_none_rounded, size: 20.sp, color: appOnDark),
              ),
            ),
            // Titik merah = ada notifikasi yang belum dibaca.
            Obx(() => notifications.unread == 0
                ? const SizedBox.shrink()
                : Positioned(
                    top: 9.sp,
                    right: 10.sp,
                    child: Container(width: 8.sp, height: 8.sp, decoration: BoxDecoration(color: appNotifDot, shape: BoxShape.circle, border: Border.all(color: appInk, width: 1.5))),
                  )),
          ]),
          SizedBox(width: 8.sp),
          GestureDetector(
            onTap: () => Get.find<ControllerMain>().open(ControllerMain.profile),
            child: Semantics(
              button: true,
              label: 'My profile'.tr,
              child: Container(
                width: 40.sp,
                height: 40.sp,
                alignment: Alignment.center,
                decoration: BoxDecoration(color: appBlueBright, shape: BoxShape.circle, border: Border.all(color: appOnDarkLine, width: 2)),
                child: Text(EssAvatar.initialsOf(user?.nama), style: AppText.bodyStrong.copyWith(color: appOnDark, fontWeight: FontWeight.w600)),
              ),
            ),
          ),
        ],
        titleWidget: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(user?.nama ?? '-', style: AppText.display.copyWith(fontSize: 26.sp, fontWeight: FontWeight.w400)),
            if (jobLine.isNotEmpty) ...[
              SizedBox(height: 4.sp),
              Text(jobLine, style: AppText.body.copyWith(color: appOnDarkFaint)),
            ],
          ],
        ),
        bottom: Column(
          children: [
            // Kehadiran hari ini dari /dashboard (`today`); versi memuat selama menunggu, disembunyikan kalau server tidak mengirimnya.
            Obx(() {
              final today = controller.dashboard.value?.today;
              void onHistory() => Get.toNamed(AppRoutes.activity);
              if (today == null && !controller.isLoading.value) return const SizedBox.shrink();
              return Padding(
                padding: EdgeInsets.only(bottom: 16.sp),
                child: today == null ? HomeTodayCardLoading(onHistory: onHistory) : HomeTodayCard(data: today, onHistory: onHistory),
              );
            }),
            Row(children: [
              Expanded(child: HomeQuickTile(icon: Icons.add_rounded, label: 'LEAVE'.tr, onTap: () => Get.toNamed(AppRoutes.leave))),
              SizedBox(width: 8.sp),
              Expanded(child: HomeQuickTile(icon: Icons.near_me_outlined, label: 'TRIP'.tr, onTap: () => Get.toNamed(AppRoutes.trip))),
              SizedBox(width: 8.sp),
              Expanded(child: HomeQuickTile(icon: Icons.local_hospital_outlined, label: 'CLAIM'.tr, onTap: () => Get.toNamed(AppRoutes.medical))),
              SizedBox(width: 8.sp),
              Expanded(child: HomeQuickTile(icon: Icons.more_horiz_rounded, label: 'MORE'.tr, onTap: () => Get.toNamed(AppRoutes.allServices))),
            ]),
          ],
        ),
      ),
      children: [
        SizedBox(height: 4.sp),
        Obx(() {
          if (controller.isLoading.value) return const LoadingView(count: 3, itemHeight: 140);
          if (controller.failed.value) {
            return ErrorView(title: "Couldn't load your home".tr, onRetry: controller.getDashboard);
          }
          final data = controller.dashboard.value!;
          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (data.attendance != null) ...[
                HomeAttendanceCard(data: data.attendance!, onOpen: () => Get.toNamed(AppRoutes.activity)),
                SizedBox(height: 22.sp),
              ],
              // Canvas: cuti dan KPI berdampingan. KPI masih data contoh.
              IntrinsicHeight(
                child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  if (data.leave != null)
                    Expanded(
                      child: HomeProgressBox(
                        label: 'Annual leave available'.tr,
                        value: '${data.leave!.available}',
                        unit: 'of @amount days'.trWith({'amount': '${data.leave!.amount}'}),
                        ratio: data.leave!.amount == 0 ? 0 : data.leave!.available / data.leave!.amount,
                        caption: _leaveCaption(data.leave!),
                        onTap: () => Get.toNamed(AppRoutes.leaveDashboard),
                      ),
                    ),
                  if (data.leave != null) SizedBox(width: 10.sp),
                  Expanded(child: _KpiBox()),
                ]),
              ),
              SizedBox(height: 22.sp),
              if (data.medical != null) ...[
                HomeSectionTitle(title: 'Medical claims'.tr, action: 'Claim'.tr, onAction: () => Get.toNamed(AppRoutes.medical)),
                HomeMedicalCard(data: data.medical!),
                SizedBox(height: 22.sp),
              ],
              _ToDo(),
              _NextHoliday(),
              HomeSectionTitle(title: 'Recent activity'.tr, action: 'See all'.tr, onAction: () => Get.to(() => ScreenRequests())),
              if (data.recentActivity.isEmpty)
                EmptyView(title: 'No activity yet'.tr, message: 'Your requests show here after you send them.'.tr, icon: Icons.history_rounded)
              else
                for (var i = 0; i < data.recentActivity.length; i++)
                  HomeActivityRow(item: data.recentActivity[i], showDivider: i > 0),
            ],
          );
        }),
      ],
    );
  }
}

/// "My KPI" (canvas Home). KPI belum dikerjakan: tanpa angka, hanya status In development.
class _KpiBox extends StatelessWidget {
  @override
  Widget build(BuildContext context) => HomeProgressBox(
        label: 'My KPI'.tr,
        value: '–',
        unit: '',
        ratio: 0,
        caption: 'In development'.tr,
        onTap: () => Get.to(() => const ScreenKpi()),
        inDevelopment: true,
      );
}

/// To do (canvas Home): tugas IDP/Talent, approval tim, data yang belum terupload. Semua data asli.
class _ToDo extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final store = InformanceStore.to;
      final mss = findOrPutController(() => ControllerMss());
      final idp = store.myTasks(ProgramKind.idp), talent = store.myTasks(ProgramKind.talent);
      final tasks = [...idp, ...talent];
      final done = tasks.where((t) => store.currentEntry(t, author: store.me) != null).length;
      final approvals = mss.approvals;
      final pending = store.pendingCount;
      final rows = <Widget>[
        if (tasks.isNotEmpty)
          HomeListRow(
            icon: Icons.track_changes_rounded,
            title: 'Log development tasks'.tr,
            subtitle: [if (idp.isNotEmpty) 'IDP ${idp.length}', if (talent.isNotEmpty) 'Talent Development @n'.trWith({'n': '${talent.length}'})].join(' · '),
            trailing: Text('$done / ${tasks.length}', style: AppText.bodyStrong),
            onTap: () => findOrPutController(() => ControllerMain()).open(ControllerMain.myTask),
            
          ),
        if (approvals.isNotEmpty)
          HomeListRow(
            icon: Icons.task_alt_rounded,
            title: 'Approve team requests'.tr,
            subtitle: [for (final k in ApprovalKind.values) if (mss.count(k) > 0) '${k.label} ${mss.count(k)}'].join(' · '),
            trailing: HomeCountPill(approvals.length, color: appWarning, background: appWarningSoft),
            onTap: () => findOrPutController(() => ControllerMain()).open(ControllerMain.mss),
          ),
        if (pending > 0)
          HomeListRow(
            icon: Icons.cloud_upload_outlined,
            title: 'Upload saved changes'.tr,
            subtitle: 'Saved on this phone'.tr,
            trailing: HomeCountPill(pending),
            onTap: openUpload,
          ),
      ];
      if (rows.isEmpty) return const SizedBox.shrink();
      return Padding(
        padding: EdgeInsets.only(bottom: 22.sp),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Padding(
            padding: EdgeInsets.only(bottom: 6.sp),
            child: Row(children: [
              Expanded(child: Text('To do'.tr, style: AppText.title.copyWith(fontWeight: FontWeight.w500))),
              Text('${rows.length} ${rows.length == 1 ? 'item' : 'items'}', style: AppText.caption),
            ]),
          ),
          ...rows,
        ]),
      );
    });
  }
}

/// Next holiday (canvas Home): libur terdekat dari daftar HR (GET /get_holiday, disimpan di HP).
class _NextHoliday extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final next = nextHoliday(notifications.holidays);
      if (next == null) return const SizedBox.shrink();
      return Padding(
        padding: EdgeInsets.only(bottom: 22.sp),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          HomeSectionTitle(title: 'Next holiday'.tr, action: 'All', onAction: () => Get.to(() => const ScreenHolidays())),
          HomeListRow(
            icon: Icons.event_available_outlined,
            title: next.description ?? 'Holiday'.tr,
            subtitle: '${DateFormat('EEE d MMM').format(next.date!)} · ${daysUntil(next.date!)}',
            onTap: () => Get.to(() => const ScreenHolidays()),
          ),
        ]),
      );
    });
  }
}
