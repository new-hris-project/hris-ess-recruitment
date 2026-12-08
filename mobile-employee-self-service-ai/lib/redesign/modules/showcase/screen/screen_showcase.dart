import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';

/// Halaman cek Phase 0: semua komponen, dialog, sheet dan toast redesign dalam satu layar.
/// Pengganti test visual. Dipakai sebagai halaman awal redesign sampai Phase 1.
class ScreenShowcase extends StatefulWidget {
  const ScreenShowcase({super.key});

  @override
  State<ScreenShowcase> createState() => _ScreenShowcaseState();
}

class _ScreenShowcaseState extends State<ScreenShowcase> {
  int _filter = 0;
  int _segment = 1;
  int _tab = 0;
  final _reason = TextEditingController();

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  Future<void> _fakeSave() async {
    LoadingDialog.show(message: 'Submitting leave...'.tr);
    await Future.delayed(const Duration(seconds: 2));
    LoadingDialog.hide();
    CustomToast.success('Leave request sent to Budi Santoso'.tr);
  }

  void _openActions() {
    EssBottomSheet.show(
      title: 'Leave actions'.tr,
      subtitle: 'Annual leave · 12 – 14 Oct · Waiting approval'.tr,
      child: Column(children: [
        EssActionRow(icon: Icons.attach_file_rounded, label: 'View attachment'.tr, onTap: () => Get.back()),
        EssActionRow(
          icon: Icons.cancel_outlined,
          label: 'Cancel request'.tr,
          danger: true,
          onTap: () async {
            Get.back();
            final reason = await ReasonDialog.cancel(subtitle: 'Annual leave · 12 – 14 Oct · Waiting approval'.tr);
            if (reason == null) return;
            final ok = await ConfirmDialog.show(
              title: 'Cancel this request?'.tr,
              message: 'Reason: @reason'.trWith({'reason': reason}),
              confirmText: 'Cancel request'.tr,
              cancelText: 'Keep'.tr,
              type: ConfirmType.danger,
            );
            if (ok) CustomToast.success('Request cancelled'.tr);
          },
        ),
      ]),
    );
  }

  @override
  Widget build(BuildContext context) {
    final scale = Get.find<AppScaleController>();
    final fontIndex = scale.scale.value <= AppScaleController.small ? 0 : (scale.scale.value >= AppScaleController.large ? 2 : 1);

    return EssScaffold(
      header: EssHeader(
        leading: EssHeaderLeading.none,
        eyebrow: 'Phase 0 · foundation'.tr,
        title: 'Component showcase'.tr,
        subtitle: 'Everything here comes from lib/redesign and the ESS Redesign canvas.'.tr,
        bottom: EssChipBar(
          labels: ['All 4'.tr, 'Leave 2'.tr, 'Trip 1'.tr, 'Medical 1'],
          selected: _filter,
          onDark: true,
          onSelected: (i) => setState(() => _filter = i),
        ),
      ),
      bottomNav: EssBottomNav(
        currentIndex: _tab,
        onTap: (i) => setState(() => _tab = i),
        items: [
          EssNavItem(icon: Icons.home_rounded, label: 'Home'.tr),
          const EssNavItem(icon: Icons.assignment_turned_in_outlined, label: 'My Task', badge: 2),
          const EssNavItem(icon: Icons.groups_outlined, label: 'MSS', badge: 4, badgeColor: appDangerBright),
          EssNavItem(icon: Icons.person_outline_rounded, label: 'Profile'.tr),
        ],
      ),
      children: [
        EssSectionLabel('Font size'.tr, caps: true),
        EssSegmented(
          labels: ['Small'.tr, 'Normal'.tr, 'Large'],
          selected: fontIndex,
          onChanged: (i) => scale.change([AppScaleController.small, AppScaleController.normal, AppScaleController.large][i]),
        ),
        EssSectionLabel('Buttons'.tr, caps: true),
        EssButton(label: 'Submit request'.tr, onPressed: _fakeSave),
        SizedBox(height: 8.sp),
        Row(children: [
          Expanded(child: EssButton(label: 'Not now'.tr, variant: EssButtonVariant.secondary, size: EssButtonSize.medium, onPressed: () {})),
          SizedBox(width: 8.sp),
          Expanded(child: EssButton(label: 'Reject'.tr, variant: EssButtonVariant.danger, size: EssButtonSize.medium, onPressed: () {})),
        ]),
        SizedBox(height: 8.sp),
        Row(children: [
          Expanded(child: EssButton(label: 'Reject'.tr, variant: EssButtonVariant.dangerOutline, size: EssButtonSize.small, onPressed: () {})),
          SizedBox(width: 8.sp),
          Expanded(child: EssButton(label: 'Log progress'.tr, variant: EssButtonVariant.accent, size: EssButtonSize.small, onPressed: () {})),
        ]),
        EssSectionLabel('Segmented & chips'.tr, caps: true),
        EssSegmented(labels: ['Single trip'.tr, 'Round trip', 'Multi trip'], selected: _segment, onChanged: (i) => setState(() => _segment = i)),
        SizedBox(height: 10.sp),
        EssChipBar(labels: const ['All', 'Pending', 'Approved', 'Rejected', 'Canceled'], selected: _filter, onSelected: (i) => setState(() => _filter = i)),
        EssSectionLabel('Form'.tr, caps: true),
        EssPickerRow(label: 'Leave type'.tr, value: 'Annual leave'.tr, required: true),
        EssPickerRow(label: 'Date'.tr, required: true, placeholder: 'Pick dates'.tr, error: 'Please select leave date'.tr),
        EssTextField(label: 'Reason'.tr, required: true, hint: 'Explain your reason...'.tr, controller: _reason, maxLines: 3, maxLength: 500),
        EssInfoNote('Your leader approves first, then HR. Your activity calendar updates once approved.'.tr),
        EssSectionLabel('Card & status'.tr, caps: true),
        EssCard(
          onTap: _openActions,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(children: [
                const EssAvatar(initials: 'DS'),
                SizedBox(width: 12.sp),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text('Dewi Safitri'.tr, style: AppText.bodyStrong),
                    Text('Requested yesterday 16:40'.tr, style: AppText.caption),
                  ]),
                ),
                EssBadge(label: 'Leave'.tr, icon: Icons.event_outlined),
              ]),
              SizedBox(height: 10.sp),
              EssKeyValue(label: 'Type'.tr, value: 'Annual leave'.tr),
              EssKeyValue(label: 'Date'.tr, value: 'Mon 19 – Tue 20 Oct'.tr),
              EssKeyValue(label: 'Notes'.tr, value: "Sister's wedding in Bandung".tr),
              SizedBox(height: 10.sp),
              Text('Tap the card to open the actions sheet.'.tr, style: AppText.caption),
            ],
          ),
        ),
        Wrap(
          spacing: 6.sp,
          runSpacing: 6.sp,
          children: [for (final s in AppStatus.values.where((s) => s != AppStatus.unknown)) StatusBadge(s)],
        ),
        EssSectionLabel('Menu rows'.tr, caps: true),
        EssMenuRow(icon: Icons.download_rounded, title: 'Download data'.tr, caption: 'Last: today 08:14'.tr, onTap: () {}),
        EssMenuRow(icon: Icons.logout_rounded, title: 'Log out'.tr, danger: true, onTap: () {}),
        EssSectionLabel('Dialogs & feedback'.tr, caps: true),
        Wrap(
          spacing: 8.sp,
          runSpacing: 8.sp,
          children: [
            _demo('Approve confirm'.tr, () async {
              final ok = await ConfirmDialog.show(
                title: 'Approve this request?'.tr,
                message: 'Dewi Safitri · Annual leave · 19 – 20 Oct. She is notified and HR sees it next.'.tr,
                confirmText: 'Approve'.tr,
                cancelText: 'Not now'.tr,
                type: ConfirmType.success,
              );
              if (ok) CustomToast.success('Request approved'.tr);
            }),
            _demo('Log out (blocked)'.tr, () => ConfirmDialog.show(
                  title: 'Upload before you log out'.tr,
                  message: '3 entries are only on this phone. Upload them first. Logging out now would lose them.'.tr,
                  confirmText: 'Upload now'.tr,
                  cancelText: 'Stay'.tr,
                  type: ConfirmType.warning,
                  icon: Icons.upload_rounded,
                  note: 'Log out is blocked until everything is uploaded.'.tr,
                )),
            _demo('Reject reason'.tr, () async {
              final reason = await ReasonDialog.reject(subtitle: 'Dewi Safitri · Annual leave · 19 – 20 Oct'.tr);
              if (reason != null) CustomToast.info('Reason: @reason'.trWith({'reason': reason}));
            }),
            _demo('Actions sheet'.tr, _openActions),
            _demo('Loading'.tr, _fakeSave),
            _demo('Toast · error'.tr, () => CustomToast.error('Leave date overlaps an existing request'.tr)),
            _demo('Toast · warning'.tr, () => CustomToast.warning('Choose at least one location'.tr)),
            _demo('Toast · info'.tr, () => CustomToast.info('Saved on this phone. Uploads when you are online.'.tr)),
            _demo('Session ended'.tr, () => ConfirmDialog.info(title: 'Session ended'.tr, message: 'Please sign in again to continue.'.tr, buttonText: 'OK')),
          ],
        ),
        EssSectionLabel('States'.tr, caps: true),
        const LoadingView(count: 2, itemHeight: 72),
        EmptyView(title: 'No leave requests yet'.tr, message: 'You have 8 days of annual leave this year.'.tr, icon: Icons.event_available_outlined),
        ErrorView(title: "Couldn't load your requests".tr, onRetry: () => CustomToast.info('Retrying...'.tr)),
      ],
    );
  }

  Widget _demo(String label, VoidCallback onTap) => EssChip(label: label, selected: false, onTap: onTap);
}
