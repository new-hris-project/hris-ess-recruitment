import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/offline_data/controller/controller_offline.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/offline_data/model/model_offline.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';

/// "today 08:14", "yesterday 17:42", "5 Oct".
String _when(DateTime? t) {
  if (t == null) return 'never'.tr;
  final r = Format.relative(t);
  return RegExp(r'^\d').hasMatch(r) && r.contains(':') && !r.contains(' ') ? 'today @time'.trWith({'time': r}) : r;
}

void openDownload() {
  Get.delete<ControllerDownload>(force: true);
  Get.put(ControllerDownload());
  Get.to(() => const ScreenDownload());
}

void openUpload() {
  Get.put(ControllerUpload());
  Get.to(() => const ScreenUpload());
}

/// Download data (canvas SyncSelect). Mencakup semua lokasi yang boleh diakses user.
class ScreenDownload extends StatelessWidget {
  const ScreenDownload({super.key});

  ControllerDownload get c => Get.find<ControllerDownload>();

  @override
  Widget build(BuildContext context) {
    final store = InformanceStore.to;
    return Obx(() => EssScaffold(
          header: EssHeader(
            
            eyebrow: 'Download'.tr,
            title: 'Download data'.tr,
            subtitle: 'Pick what to keep on this phone for offline mode. Covers every location you have access to.'.tr,
            bottom: Text('Last download · @value'.trWith({'value': _when(store.lastDownload.value)}), style: AppText.caption.copyWith(color: appOnDarkMuted)),
          ),
          bottomBar: EssBottomBar(children: [
            if (!c.loading.value)
              Padding(
                  padding: EdgeInsets.only(bottom: 8.sp),
                  child: Text('Total to download: @value. Use Wi-Fi for images.'.trWith({'value': formatBytes(c.total)}), style: AppText.caption, textAlign: TextAlign.center)),
            EssButton(
              label: 'Start download'.tr,
              onPressed: c.loading.value
                  ? null
                  : () async {
                      if (!await c.confirmStart()) return;
                      Get.off(() => const ScreenDownloadProgress());
                      c.run();
                    },
            ),
          ]),
          children: [
            if (c.loading.value)
              const LoadingView(count: 4, itemHeight: 56)
            else ...[
              EssSwitchRow(title: 'Reload'.tr, subtitle: 'Download everything again, not only what changed'.tr, value: c.reload.value, onChanged: c.setReload),
              EssSectionLabel('Data'.tr,
                  trailing: TextButton(
                      onPressed: c.toggleAll, child: Text(c.allSelected ? 'Clear all'.tr : 'Select all'.tr, style: AppText.label.copyWith(color: appBlue)))),
              for (final p in SyncPart.values)
                CheckboxListTile(
                  value: p.always || c.parts.contains(p),
                  onChanged: p.always ? null : (_) => c.toggle(p),
                  title: Text(p.label, style: AppText.bodyStrong),
                  subtitle: Text(p.caption, style: AppText.caption),
                  secondary: Text(c.sizeLabel(p), style: AppText.label),
                  activeColor: appInk,
                  contentPadding: EdgeInsets.zero,
                  controlAffinity: ListTileControlAffinity.leading,
                ),
            ],
          ],
        ));
  }
}

class _JobRow extends StatelessWidget {
  const _JobRow({required this.label, required this.state, this.detail, this.progress});

  final String label;
  final JobState state;
  final String? detail;
  final double? progress;

  @override
  Widget build(BuildContext context) {
    final (text, color) = switch (state) {
      JobState.waiting => ('Waiting'.tr, appTextMuted),
      JobState.running => ('In progress'.tr, appBlue),
      JobState.done => ('Completed'.tr, appSuccess),
      JobState.failed => ('Failed'.tr, appDanger),
    };
    return Container(
      padding: EdgeInsets.symmetric(vertical: 12.sp),
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        // Pesan error server bisa panjang: tampil di bawah nama paket, bukan di samping (dulu menekan nama paket jadi vertikal).
        Row(children: [
          Expanded(child: Text(label, style: AppText.bodyStrong)),
          if (state != JobState.failed && detail != null)
            Flexible(child: Text('$text · $detail', style: AppText.caption.copyWith(color: color), textAlign: TextAlign.end))
          else
            Text(text, style: AppText.caption.copyWith(color: color)),
        ]),
        if (state == JobState.failed && detail != null) ...[
          SizedBox(height: 4.sp),
          Text(detail!, style: AppText.caption.copyWith(color: color), maxLines: 3, overflow: TextOverflow.ellipsis),
        ],
        if (state == JobState.running && progress != null) ...[
          SizedBox(height: 8.sp),
          ClipRRect(
              borderRadius: BorderRadius.circular(4),
              child: LinearProgressIndicator(value: progress, minHeight: 4, color: appBlue, backgroundColor: appSurfaceMuted)),
        ],
      ]),
    );
  }
}

/// Proses unduh (canvas SyncProgress). Tidak bisa ditinggalkan sampai selesai (Informance: canPop false).
class ScreenDownloadProgress extends StatelessWidget {
  const ScreenDownloadProgress({super.key});

  @override
  Widget build(BuildContext context) {
    final c = Get.find<ControllerDownload>();
    return Obx(() {
      final pct = (c.overall * 100).round();
      final busy = c.running.value;
      return PopScope(
        canPop: !busy,
        child: EssScaffold(
          header: EssHeader(
            
            leading: busy ? EssHeaderLeading.none : EssHeaderLeading.close,
            eyebrow: 'Download'.tr,
            title: busy ? 'Downloading… @pct%'.trWith({'pct': '$pct'}) : (c.hasFailed ? 'Some data failed'.tr : 'Download complete'.tr),
            subtitle: busy ? "Please wait and keep the app open. You can't leave this screen until it finishes.".tr : 'Data is on this phone now'.tr,
          ),
          bottomBar: busy
              ? null
              : EssBottomBar(children: [
                  if (c.hasFailed) ...[
                    EssButton(label: 'Try again'.tr, onPressed: () => c.run(retry: true)),
                    SizedBox(height: 8.sp),
                    EssButton(label: 'Done'.tr, variant: EssButtonVariant.secondary, onPressed: () => Get.back()),
                  ] else
                    EssButton(label: 'Done'.tr, onPressed: () => Get.back()),
                ]),
          children: [
            for (final p in c.state.keys)
              _JobRow(label: p.label, state: c.state[p]!, progress: c.progress[p], detail: c.state[p] == JobState.waiting ? c.sizeLabel(p) : c.errors[p]),
          ],
        ),
      );
    });
  }
}

/// Upload (canvas SyncCenter; saat berjalan menjadi UploadProgress). Hanya saat user menekan Upload now.
class ScreenUpload extends StatelessWidget {
  const ScreenUpload({super.key});

  static String _items(int n) => n == 1 ? '1 item'.tr : '@n items'.trWith({'n': '$n'});

  Future<void> _removeOld(InformanceStore store) async {
    final n = store.unreadablePending.length;
    final ok = await ConfirmDialog.show(
      title: 'Remove @value?'.trWith({'value': _items(n)}),
      message: "They were saved by an older version of the app and can't be uploaded. Removing them can't be undone.".tr,
      confirmText: 'Remove'.tr,
      cancelText: 'Keep'.tr,
      type: ConfirmType.danger,
    );
    if (!ok) return;
    await store.discardUnreadable();
    CustomToast.success('@items removed'.trWith({'items': _items(n)}));
  }

  @override
  Widget build(BuildContext context) {
    final c = Get.find<ControllerUpload>();
    final store = InformanceStore.to;
    return Obx(() {
      final waiting = store.pendingCount;
      if (c.running.value) {
        return PopScope(
          canPop: false,
          child: EssScaffold(
            header: EssHeader(
                leading: EssHeaderLeading.none,
                eyebrow: 'Upload'.tr,
                title: 'Uploading… @value of @value2'.trWith({'value': '${c.done.value}', 'value2': '${c.total.value}'}),
                subtitle: 'Keep the app open until it finishes'.tr),
            children: [for (final t in c.state.keys) _JobRow(label: t.label, state: c.state[t]!)],
          ),
        );
      }
      return EssScaffold(
        header: EssHeader(
          eyebrow: 'Upload'.tr,
          title: waiting == 0 ? 'Everything is uploaded'.tr : '@waiting entr@value waiting'.trWith({'waiting': '$waiting', 'value': waiting == 1 ? 'y' : 'ies'}),
          subtitle: 'Saved on this phone while offline. Upload them in Online mode.'.tr,
          bottom: Text('Last upload · @value'.trWith({'value': _when(store.lastUpload.value)}), style: AppText.caption.copyWith(color: appOnDarkMuted)),
        ),
        // Upload hanya di Online mode.
        bottomBar: EssBottomBar(children: [EssButton(label: 'Upload now'.tr, onPressed: waiting == 0 || !store.onlineMode.value ? null : c.run)]),
        children: [
          if (!store.onlineMode.value && waiting > 0) ...[
            EssInfoNote('Uploads only run in Online mode. Turn it on to send what is saved on this phone.'.tr, icon: Icons.cloud_off_rounded),
            SizedBox(height: 10.sp),
            Align(
              alignment: Alignment.centerLeft,
              child: EssButton(label: 'Turn on Online mode'.tr, variant: EssButtonVariant.secondary, size: EssButtonSize.small, onPressed: () => store.setOnlineMode(true)),
            ),
          ],
          EssSectionLabel('Waiting by type'.tr, caps: true),
          for (final t in PendingType.values)
            Container(
              padding: EdgeInsets.symmetric(vertical: 12.sp),
              decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
              child: Row(children: [
                Expanded(child: Text(t.label, style: AppText.bodyStrong)),
                Text(store.pendingOf(t) == 0 ? 'Up to date'.tr : '@value waiting'.trWith({'value': '${store.pendingOf(t)}'}),
                    style: AppText.caption.copyWith(color: store.pendingOf(t) == 0 ? appTextMuted : appWarning)),
              ]),
            ),
          if (store.unreadablePending.isNotEmpty) ...[
            EssInfoNote(
              "@items saved by an older version of the app (for example PDR, memo or inspection notes) can't be uploaded any more. They stay on this phone until you remove them."
                  .trWith({'items': _items(store.unreadablePending.length)}),
              icon: Icons.warning_amber_rounded,
            ),
            SizedBox(height: 10.sp),
            Align(
              alignment: Alignment.centerLeft,
              child: EssButton(
                label: 'Remove old items'.tr,
                variant: EssButtonVariant.dangerOutline,
                size: EssButtonSize.small,
                onPressed: () => _removeOld(store),
              ),
            ),
          ],
          EssInfoNote('Uploads only run in Online mode when you tap Upload now. If one fails, the reason shows as a message and it stays here.'.tr),
        ],
      );
    });
  }
}
