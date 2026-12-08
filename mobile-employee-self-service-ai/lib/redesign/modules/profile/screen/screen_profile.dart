import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/app_routes.dart';
import 'package:mobile_employee_self_service/redesign/config/environment.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_language.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/offline_data/screen/screen_offline.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';
import 'package:mobile_employee_self_service/redesign/modules/my_info/screen/screen_my_info.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/screen/screen_notification.dart';

/// Tab Profile (canvas Me). Online mode menentukan simpanan IDP/Talent langsung ke server atau tetap di HP.
/// Log out tidak diblokir dan tidak menghapus data Informance di HP (canvas LogoutReady, Informance main).
class ScreenProfile extends StatelessWidget {
  ScreenProfile({super.key});

  final _scale = Get.find<AppScaleController>();
  final _language = Get.find<AppLanguageController>();

  static const _sizes = [AppScaleController.small, AppScaleController.normal, AppScaleController.large];
  static const _sizeLabels = ['Small', 'Normal', 'Large'];

  int get _sizeIndex {
    final i = _sizes.indexOf(_scale.scale.value);
    return i < 0 ? 1 : i;
  }

  Future<void> _logout() async {
    final ok = await ConfirmDialog.show(
      title: 'Log out?'.tr,
      message: 'You will need to sign in again. Entries not uploaded yet stay on this phone.'.tr,
      confirmText: 'Log out'.tr,
      cancelText: 'Stay'.tr,
      type: ConfirmType.danger,
      icon: Icons.logout_rounded,
    );
    if (!ok) return;
    await Session.logout();
  }

  Future<void> _fontSize() async {
    final picked = await EssBottomSheet.show<int>(title: 'Font size'.tr, showClose: false, child: _FontSizeSheet(initial: _sizeIndex));
    if (picked != null) await _scale.change(_sizes[picked]);
  }

  Future<void> _pickLanguage() async {
    final picked = await EssBottomSheet.show<AppLanguage>(
      title: 'Language'.tr,
      subtitle: 'App text, dates and server messages'.tr,
      child: Column(children: [
        for (final x in AppLanguage.values)
          EssActionRow(icon: Icons.language_rounded, label: x.label, caption: x == _language.language.value ? 'Selected'.tr : null, onTap: () => Get.back(result: x)),
      ]),
    );
    if (picked != null) await _language.change(picked);
  }

  @override
  Widget build(BuildContext context) {
    final user = Session.user;
    final job = [user?.namaJabatan, user?.namaOrganisasi].where((s) => s != null && s.isNotEmpty).join(' · ');

    return EssScaffold(
      underNav: true,
      header: EssHeader(
        bright: true,
        leading: EssHeaderLeading.none,
        leadingWidget: Text('Profile'.tr, style: AppText.label.copyWith(color: appOnDarkFaint)),
        titleWidget: Row(children: [
          Container(
            width: 64.sp,
            height: 64.sp,
            alignment: Alignment.center,
            decoration: BoxDecoration(color: appBlueBright, shape: BoxShape.circle, border: Border.all(color: appOnDarkLine, width: 2)),
            child: Text(EssAvatar.initialsOf(user?.nama), style: AppText.title.copyWith(fontSize: 20.sp, color: appOnDark)),
          ),
          SizedBox(width: 14.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(user?.nama ?? '-', style: AppText.title.copyWith(fontSize: 22.sp, fontWeight: FontWeight.w500, color: appOnDark)),
              if (job.isNotEmpty) Text(job, style: AppText.label.copyWith(color: appOnDarkFaint)),
            ]),
          ),
        ]),
        bottom: Material(
          color: appTileSurface,
          borderRadius: BorderRadius.circular(radiusCard),
          child: InkWell(
            borderRadius: BorderRadius.circular(radiusCard),
            onTap: () => Get.to(() => const ScreenMyInfo()),
            child: Padding(
              padding: EdgeInsets.symmetric(horizontal: 14.sp, vertical: 12.sp),
              child: Row(children: [
                Container(
                  width: 36.sp,
                  height: 36.sp,
                  decoration: BoxDecoration(color: appInk, borderRadius: BorderRadius.circular(10.sp)),
                  child: Icon(Icons.badge_outlined, size: 18.sp, color: appWhite),
                ),
                SizedBox(width: 12.sp),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text('My Info'.tr, style: AppText.bodyStrong),
                    Text('General info, KPI, IDP, history'.tr, style: AppText.caption),
                  ]),
                ),
                Icon(Icons.chevron_right_rounded, size: 18.sp, color: appTextMuted),
              ]),
            ),
          ),
        ),
      ),
      children: [
        EssSectionLabel('Offline data'.tr, caps: true),
        Obx(() {
          final s = InformanceStore.to;
          final last = s.lastDownload.value;
          final n = s.pending.length;
          return Column(children: [
            EssSwitchRow(
              title: 'Online mode'.tr,
              subtitle: s.onlineMode.value ? 'On · saves straight to the server'.tr : 'Off · works from data on this phone'.tr,
              value: s.onlineMode.value,
              onChanged: s.setOnlineMode,
            ),
            EssMenuRow(icon: Icons.download_rounded, title: 'Download data'.tr, caption: last == null ? 'Not downloaded yet'.tr : 'Last: @value'.trWith({'value': Format.relative(last)}), onTap: openDownload),
            EssMenuRow(icon: Icons.upload_rounded, title: 'Upload'.tr, caption: n == 0 ? 'Up to date'.tr : '@n waiting'.trWith({'n': '$n'}), onTap: openUpload),
          ]);
        }),
        SizedBox(height: 10.sp),
        EssSectionLabel('Settings'.tr, caps: true),
        Obx(() => EssMenuRow(
              icon: Icons.notifications_none_rounded,
              title: 'Notifications'.tr,
              caption: notifications.unread == 0 ? null : '@unread unread'.trWith({'unread': '${notifications.unread}'}),
              onTap: () => Get.to(() => const ScreenNotification()),
            )),
        Obx(() => EssMenuRow(icon: Icons.text_fields_rounded, title: 'Font size'.tr, caption: _sizeLabels[_sizeIndex], onTap: _fontSize)),
        Obx(() => EssMenuRow(icon: Icons.language_rounded, title: 'Language'.tr, caption: _language.language.value.label, onTap: _pickLanguage)),
        EssMenuRow(icon: Icons.lock_outline_rounded, title: 'Change password'.tr, onTap: () => Get.toNamed(AppRoutes.changePassword)),
        SizedBox(height: 22.sp),
        Material(
          color: appDangerSoft,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14.sp), side: const BorderSide(color: appDangerBorder)),
          child: InkWell(
            borderRadius: BorderRadius.circular(14.sp),
            onTap: _logout,
            child: SizedBox(
              height: 52.sp,
              child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                Icon(Icons.logout_rounded, size: 18.sp, color: appDanger),
                SizedBox(width: 8.sp),
                Text('Log out'.tr, style: AppText.button.copyWith(color: appDanger)),
              ]),
            ),
          ),
        ),
        SizedBox(height: 12.sp),
        Text('Informance ESS v@appVersion'.trWith({'appVersion': Environment.appVersion}), style: AppText.caption, textAlign: TextAlign.center),
      ],
    );
  }
}

/// Isi sheet Font size (canvas FontSize): pilihan ukuran, contoh teks, Cancel / Save.
class _FontSizeSheet extends StatefulWidget {
  const _FontSizeSheet({required this.initial});

  final int initial;

  @override
  State<_FontSizeSheet> createState() => _FontSizeSheetState();
}

class _FontSizeSheetState extends State<_FontSizeSheet> {
  late int _selected = widget.initial;

  @override
  Widget build(BuildContext context) {
    final previewScale = ScreenProfile._sizes[_selected] / Get.find<AppScaleController>().scale.value;
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EssSegmented(labels: ScreenProfile._sizeLabels, selected: _selected, onChanged: (i) => setState(() => _selected = i)),
        SizedBox(height: 14.sp),
        Container(
          padding: EdgeInsets.all(14.sp),
          decoration: BoxDecoration(borderRadius: BorderRadius.circular(14.sp), border: Border.all(color: appLine)),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('Preview'.tr, style: AppText.caption),
            SizedBox(height: 4.sp),
            Text('This is how your text will look'.tr, style: AppText.input.copyWith(fontSize: 16.sp * previewScale)),
          ]),
        ),
        SizedBox(height: 12.sp),
        Row(children: [
          Expanded(child: EssButton(label: 'Cancel'.tr, variant: EssButtonVariant.secondary, size: EssButtonSize.medium, onPressed: () => Get.back())),
          SizedBox(width: 8.sp),
          Expanded(child: EssButton(label: 'Save'.tr, size: EssButtonSize.medium, onPressed: () => Get.back(result: _selected))),
        ]),
      ],
    );
  }
}
