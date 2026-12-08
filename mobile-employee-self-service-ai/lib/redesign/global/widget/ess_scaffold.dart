import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_bottom_nav.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_dev.dart';
import 'package:mobile_employee_self_service/redesign/helper/responsive.dart';

enum EssHeaderLeading { back, close, none }

/// Header navy canvas: tombol back/close, label kecil, judul besar, subjudul dan slot bawah (chip, tab, search).
/// Bagian bawahnya tertutup tepi putih melengkung, jadi body terlihat "naik" ke header seperti di canvas.
class EssHeader extends StatelessWidget {
  const EssHeader({
    super.key,
    this.leading = EssHeaderLeading.back,
    this.onLeading,
    this.leadingWidget,
    this.eyebrow,
    this.title,
    this.titleWidget,
    this.subtitle,
    this.actions = const [],
    this.bottom,
    this.bright = false,
    this.gradient,
    this.topCenter,
    this.inDevelopment = false,
  });

  final EssHeaderLeading leading;

  /// Default: Get.back().
  final VoidCallback? onLeading;

  /// Isi kiri baris atas sebagai ganti tombol back/close (contoh: "Good morning" di Home).
  final Widget? leadingWidget;
  final String? eyebrow;
  final String? title;

  /// Ganti judul standar (contoh: avatar + nama di Profile, angka besar di Approval).
  final Widget? titleWidget;
  final String? subtitle;
  final List<Widget> actions;
  final Widget? bottom;

  /// Gradient lebih terang untuk tab utama (Home, Profile).
  final bool bright;

  /// Gradient lain dari palette (contoh: appHeaderGradientTab untuk Home, My Task, MSS). Mengalahkan [bright].
  final Gradient? gradient;

  /// Isi di tengah baris atas, di antara tombol back dan aksi (canvas Calendar: "‹ October 2026 ›").
  final Widget? topCenter;

  /// Badge kuning "In development" di bawah judul: layar yang masih memakai data contoh (canvas).
  final bool inDevelopment;

  @override
  Widget build(BuildContext context) {
    final top = MediaQuery.of(context).padding.top;
    final hasTopRow = leading != EssHeaderLeading.none || leadingWidget != null || actions.isNotEmpty || topCenter != null;

    return Stack(
      children: [
        Container(
          width: double.infinity,
          decoration: BoxDecoration(gradient: gradient ?? (bright ? appHeaderGradientBright : appHeaderGradient)),
          // Canvas: padding bawah 44 dan body naik 24 → 20 dari isi header ke lengkungan putih.
          padding: EdgeInsets.fromLTRB(16.sp, top + 12.sp, 16.sp, 20.sp + radiusSheet),
          // Layar lebar: gradient tetap selebar layar, isi header sejajar dengan isi body.
          child: EssContentWidth(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (hasTopRow)
                  SizedBox(
                    height: 40.sp,
                    child: Row(
                      children: [
                        if (leadingWidget != null) leadingWidget!,
                        if (leadingWidget == null && leading != EssHeaderLeading.none)
                          Transform.translate(
                            offset: Offset(-10.sp, 0),
                            child: IconButton(
                              onPressed: onLeading ?? () => Get.back(),
                              tooltip: leading == EssHeaderLeading.back ? 'Back'.tr : 'Close'.tr,
                              icon: Icon(
                                leading == EssHeaderLeading.back ? Icons.chevron_left_rounded : Icons.close_rounded,
                                color: appOnDark,
                                size: (leading == EssHeaderLeading.back ? 30 : 24).sp,
                              ),
                            ),
                          ),
                        if (topCenter != null) Expanded(child: Center(child: topCenter)) else const Spacer(),
                        ...actions,
                        // Seimbangkan tombol back supaya isi tengah benar-benar di tengah.
                        if (topCenter != null && actions.isEmpty) SizedBox(width: 30.sp),
                      ],
                    ),
                  ),
                if (eyebrow != null) ...[
                  SizedBox(height: 14.sp),
                  Text(eyebrow!.tr.toUpperCase(), style: AppText.eyebrow),
                ],
                if (titleWidget != null) ...[
                  SizedBox(height: hasTopRow || eyebrow != null ? 14.sp : 0),
                  titleWidget!,
                ] else if (title != null) ...[
                  SizedBox(height: hasTopRow || eyebrow != null ? 14.sp : 0),
                  Text(title!.tr, style: AppText.display),
                ],
                if (inDevelopment) ...[
                  SizedBox(height: 8.sp),
                  const EssDevBadge(),
                ],
                if (subtitle != null) ...[
                  SizedBox(height: 14.sp),
                  Text(subtitle!.tr, style: AppText.label.copyWith(color: appOnDarkMuted)),
                ],
                if (bottom != null) ...[
                  SizedBox(height: 14.sp),
                  bottom!,
                ],
              ],
            ),
          ),
        ),
        Positioned(
          left: 0,
          right: 0,
          bottom: 0,
          child: Container(
            height: radiusSheet,
            decoration: const BoxDecoration(
              color: appWhite,
              borderRadius: BorderRadius.vertical(top: Radius.circular(radiusSheet)),
            ),
          ),
        ),
      ],
    );
  }
}

/// Saat halaman di-scroll, isinya berhenti di bawah status bar: jam dan ikon tetap terbaca di atas strip navy.
class _StatusBarStrip extends StatefulWidget {
  const _StatusBarStrip({required this.child});

  final Widget child;

  @override
  State<_StatusBarStrip> createState() => _StatusBarStripState();
}

class _StatusBarStripState extends State<_StatusBarStrip> {
  bool _scrolled = false;

  bool _onScroll(ScrollNotification n) {
    if (n.depth == 0 && n.metrics.axis == Axis.vertical) {
      final scrolled = n.metrics.pixels > 0;
      if (scrolled != _scrolled) setState(() => _scrolled = scrolled);
    }
    return false;
  }

  @override
  Widget build(BuildContext context) {
    return NotificationListener<ScrollNotification>(
      onNotification: _onScroll,
      child: Stack(
        fit: StackFit.expand,
        children: [
          widget.child,
          Positioned(
            top: 0,
            left: 0,
            right: 0,
            height: MediaQuery.of(context).padding.top,
            child: IgnorePointer(
              child: AnimatedOpacity(
                opacity: _scrolled ? 1 : 0,
                duration: const Duration(milliseconds: 120),
                child: const ColoredBox(color: appInk),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Kerangka screen canvas: header navy + body putih yang bisa di-scroll + bar bawah opsional.
/// Pakai `children` untuk isi biasa, atau `slivers` untuk list panjang.
class EssScaffold extends StatelessWidget {
  const EssScaffold({
    super.key,
    required this.header,
    this.children = const [],
    this.slivers,
    this.padding,
    this.bottomBar,
    this.bottomNav,
    this.floatingAction,
    this.onRefresh,
    this.underNav = false,
  });

  final EssHeader header;
  final List<Widget> children;
  final List<Widget>? slivers;
  final EdgeInsets? padding;
  final Widget? bottomBar;
  final Widget? bottomNav;
  final Widget? floatingAction;
  final Future<void> Function()? onRefresh;

  /// Halaman tab di dalam shell 4 tab: beri ruang di bawah untuk bottom nav yang melayang.
  final bool underNav;

  @override
  Widget build(BuildContext context) {
    // Layar lebar (Fold terbuka, tablet): isi selebar appContentMaxWidth di tengah layar.
    final inset = context.contentInset;
    // Di bawah bottom nav: sisakan tinggi nav + 16 kosong supaya item terakhir tidak menempel ke nav.
    final bottomSpace = bottomNav != null || underNav ? EssBottomNav.heightOf(context) + 32.sp : 24.sp;
    final bodyPadding = (padding ?? EdgeInsets.fromLTRB(16.sp, 0, 16.sp, bottomSpace)).add(EdgeInsets.symmetric(horizontal: inset));
    // Tanpa bar bawah, isi terakhir bisa tertutup tombol navigasi Android (layar edge-to-edge):
    // tambahkan tinggi area itu di akhir scroll. Dengan bottomBar/bottomNav, Scaffold dan nav sudah menanganinya.
    final systemBottom = bottomNav == null && bottomBar == null && !underNav ? MediaQuery.paddingOf(context).bottom : 0.0;
    final scroll = CustomScrollView(
      physics: const AlwaysScrollableScrollPhysics(),
      // Geser isi form = tutup keyboard (iPhone tidak punya tombol tutup keyboard).
      keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
      slivers: [
        SliverToBoxAdapter(child: header),
        for (final s in slivers ?? const <Widget>[]) inset == 0 ? s : SliverPadding(padding: EdgeInsets.symmetric(horizontal: inset), sliver: s),
        if (slivers == null)
          SliverPadding(
            padding: bodyPadding,
            sliver: SliverList(delegate: SliverChildListDelegate(children)),
          ),
        if (systemBottom > 0) SliverToBoxAdapter(child: SizedBox(height: systemBottom)),
      ],
    );

    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        backgroundColor: appWhite,
        extendBody: bottomNav != null,
        body: _StatusBarStrip(child: onRefresh == null ? scroll : RefreshIndicator(onRefresh: onRefresh!, color: appInk, child: scroll)),
        bottomNavigationBar: bottomNav ?? bottomBar,
        floatingActionButton: floatingAction == null || inset == 0 ? floatingAction : Padding(padding: EdgeInsets.only(right: inset), child: floatingAction),
      ),
    );
  }
}
