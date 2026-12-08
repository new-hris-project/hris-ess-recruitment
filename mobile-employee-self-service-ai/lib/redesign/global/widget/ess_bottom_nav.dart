import 'package:get/get.dart' show Trans;
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/responsive.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_dev.dart';

class EssNavItem {
  const EssNavItem({required this.icon, required this.label, this.badge = 0, this.badgeColor = appBlue, this.inDevelopment = false});

  final IconData icon;
  final String label;
  final int badge;
  final Color badgeColor;

  /// Titik kuning "In development" di kiri atas ikon (kanan atas dipakai angka).
  final bool inDevelopment;
}

/// Bottom nav melayang canvas: kartu putih, 4 tab, tab aktif berupa pill navy, badge angka.
/// Tab: Home · My Task · MSS · Profile (diputuskan 2026-10-08; My Task kosong sampai port Informance).
class EssBottomNav extends StatelessWidget {
  const EssBottomNav({super.key, required this.items, required this.currentIndex, required this.onTap});

  final List<EssNavItem> items;
  final int currentIndex;
  final ValueChanged<int> onTap;

  /// Jarak kosong di atas kartu nav, supaya isi halaman tidak menempel ke kartu.
  static double get _fade => 20.sp;

  /// Jarak kartu ke tepi bawah: tinggi area sistem (tombol navigasi / home indicator) + 12 margin,
  /// supaya kartu tidak menempel ke tombol navigasi HP.
  /// Pakai viewPadding karena Scaffold extendBody mengganti padding.bottom dengan tinggi nav.
  static double _bottomGap(BuildContext context) => math.max(MediaQuery.viewPaddingOf(context).bottom, 0) + 12.sp;

  /// Tinggi total area nav (fade + kartu + jarak bawah). Dipakai screen tab untuk ruang kosong di akhir list.
  static double heightOf(BuildContext context) => _fade + 58.sp + 12.sp + _bottomGap(context);

  @override
  Widget build(BuildContext context) {
    // Tanpa latar putih / gradient: kartu nav melayang di atas isi halaman, jadi tidak ada pita putih di belakangnya.
    return EssContentWidth(
      child: Container(
        margin: EdgeInsets.fromLTRB(16.sp, _fade, 16.sp, _bottomGap(context)),
        padding: EdgeInsets.all(6.sp),
        decoration: BoxDecoration(
          color: appWhite,
          borderRadius: BorderRadius.circular(radiusSheet),
          border: Border.all(color: appLine),
          boxShadow: const [BoxShadow(color: appShadowNav, blurRadius: 24, offset: Offset(0, 8))],
        ),
        child: Row(
          children: [
            for (var i = 0; i < items.length; i++) Expanded(child: _NavButton(item: items[i], active: i == currentIndex, onTap: () => onTap(i))),
          ],
        ),
      ),
    );
  }
}

class _NavButton extends StatelessWidget {
  const _NavButton({required this.item, required this.active, required this.onTap});

  final EssNavItem item;
  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      selected: active,
      button: true,
      label: item.badge > 0 ? '@label, @badge new'.trWith({'label': item.label.tr, 'badge': '${item.badge}'}) : item.label.tr,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(18.sp),
        child: SizedBox(
          height: 58.sp,
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Stack(
                clipBehavior: Clip.none,
                children: [
                  EssDevDot(
                    show: item.inDevelopment,
                    left: true,
                    inset: -5,
                    child: AnimatedContainer(
                      duration: const Duration(milliseconds: 160),
                      width: 52.sp,
                      height: 30.sp,
                      decoration: BoxDecoration(color: active ? appInk : Colors.transparent, borderRadius: BorderRadius.circular(radiusPill)),
                      child: Icon(item.icon, size: 20.sp, color: active ? appWhite : appTextMuted),
                    ),
                  ),
                  if (item.badge > 0)
                    Positioned(
                      top: -5.sp,
                      right: 2.sp,
                      child: Container(
                        constraints: BoxConstraints(minWidth: 18.sp),
                        height: 18.sp,
                        padding: EdgeInsets.symmetric(horizontal: 3.sp),
                        alignment: Alignment.center,
                        decoration: BoxDecoration(
                          color: item.badgeColor,
                          borderRadius: BorderRadius.circular(radiusPill),
                          border: Border.all(color: appWhite, width: 2),
                        ),
                        child: Text('${item.badge}', style: AppText.badge.copyWith(fontSize: 11.sp, color: appWhite)),
                      ),
                    ),
                ],
              ),
              SizedBox(height: 4.sp),
              Text(
                item.label.tr,
                style: AppText.badge.copyWith(fontSize: 11.5.sp, color: active ? appInk : appTextMuted, fontWeight: active ? FontWeight.w600 : FontWeight.w500),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
