import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/screen/screen_home.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/screen/screen_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/controller/controller_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/screen/screen_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/services/service_push.dart';
import 'package:mobile_employee_self_service/redesign/modules/profile/screen/screen_profile.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/controller/controller_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/controller/controller_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

class ControllerMain extends GetxController {
  static const int home = 0, myTask = 1, mss = 2, profile = 3;

  final index = home.obs;

  void open(int tab) => index.value = tab;
}

/// Shell 4 tab (canvas "Main tabs"): Home · My Task · MSS · Profile, bottom nav melayang.
/// Geser kiri / kanan untuk pindah tab; tap di bottom nav dan [ControllerMain.open] ikut menggeser halaman.
/// Badge My Task = entri mentee yang menunggu review saya; badge MSS = approval yang menunggu.
class ScreenMain extends StatefulWidget {
  const ScreenMain({super.key});

  @override
  State<ScreenMain> createState() => _ScreenMainState();
}

class _ScreenMainState extends State<ScreenMain> {
  final controller = findOrPutController(() => ControllerMain());
  late final _pages = PageController(initialPage: controller.index.value);
  late final Worker _follow;

  @override
  void initState() {
    super.initState();
    // Tab dibuka dari tempat lain (bottom nav, shortcut di Home): geser ke halaman itu.
    _follow = ever<int>(controller.index, (i) {
      if (!_pages.hasClients || _pages.page?.round() == i) return;
      // Tab bersebelahan digeser; yang jauh langsung lompat supaya tidak melewati tab di tengah.
      if ((_pages.page! - i).abs() > 1.5) {
        _pages.jumpToPage(i);
      } else {
        _pages.animateToPage(i, duration: const Duration(milliseconds: 280), curve: Curves.easeOutCubic);
      }
    });
    WidgetsBinding.instance.addPostFrameCallback((_) => ServicePush.openPending());
  }

  @override
  void dispose() {
    _follow.dispose();
    _pages.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final store = InformanceStore.to;
    final mss = findOrPutController(() => ControllerMss());
    return Scaffold(
      backgroundColor: appWhite,
      extendBody: true,
      body: PageView(
        controller: _pages,
        onPageChanged: controller.open,
        children: [
          _KeepAlive(child: ScreenHome()),
          _KeepAlive(child: ScreenMyTask()),
          _KeepAlive(child: ScreenMss()),
          _KeepAlive(child: ScreenProfile()),
        ],
      ),
      bottomNavigationBar: Obx(() => EssBottomNav(
            currentIndex: controller.index.value,
            onTap: controller.open,
            items: [
              EssNavItem(icon: Icons.home_rounded, label: 'Home'.tr),
              EssNavItem(icon: Icons.assignment_turned_in_outlined, label: 'My Task', badge: store.mentoringEntries(ProgramKind.idp).where((e) => !e.reviewed).length + store.mentoringEntries(ProgramKind.talent).where((e) => !e.reviewed).length),
              EssNavItem(icon: Icons.groups_outlined, label: 'MSS', badge: mss.approvals.length + ControllerPtk.to.waitingMine.length + ControllerScreeningReview.to.pendingCount, badgeColor: appDangerBright),
              EssNavItem(icon: Icons.person_outline_rounded, label: 'Profile'.tr),
            ],
          )),
    );
  }
}

/// Tab tetap hidup saat digeser keluar (scroll dan data tidak hilang), sama seperti IndexedStack sebelumnya.
class _KeepAlive extends StatefulWidget {
  const _KeepAlive({required this.child});

  final Widget child;

  @override
  State<_KeepAlive> createState() => _KeepAliveState();
}

class _KeepAliveState extends State<_KeepAlive> with AutomaticKeepAliveClientMixin {
  @override
  bool get wantKeepAlive => true;

  @override
  Widget build(BuildContext context) {
    super.build(context);
    return widget.child;
  }
}
