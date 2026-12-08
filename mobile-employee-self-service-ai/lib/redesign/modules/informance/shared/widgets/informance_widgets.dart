import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/offline_data/screen/screen_offline.dart';

/// Belum ada data di HP: arahkan ke Download data (Informance bekerja dari data yang sudah diunduh).
class InfNeedsDownload extends StatelessWidget {
  const InfNeedsDownload({super.key, required this.what});

  /// "Face Card", "IDP", "Talent Development"
  final String what;

  @override
  Widget build(BuildContext context) => EmptyView(
        title: 'No @what data on this phone'.trWith({'what': what}),
        message: 'Download it once, then it works without signal.'.tr,
        icon: Icons.download_rounded,
        actionLabel: 'Download data'.tr,
        onAction: openDownload,
      );
}

/// Baris orang: avatar, nama, keterangan, trailing opsional.
class InfPersonRow extends StatelessWidget {
  const InfPersonRow({super.key, required this.name, this.subtitle, this.trailing, this.onTap, this.highlight});

  final String name;
  final String? subtitle;
  final Widget? trailing;
  final VoidCallback? onTap;

  /// Bagian nama yang ditebalkan (hasil pencarian).
  final String? highlight;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 10.sp),
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
        child: Row(children: [
          EssAvatar(initials: EssAvatar.initialsOf(name), size: 38),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              _highlighted(name),
              if ((subtitle ?? '').isNotEmpty) Text(subtitle!, style: AppText.caption, maxLines: 1, overflow: TextOverflow.ellipsis),
            ]),
          ),
          if (trailing != null) ...[SizedBox(width: 8.sp), trailing!],
        ]),
      ),
    );
  }

  Widget _highlighted(String text) {
    final h = (highlight ?? '').trim().toLowerCase();
    final i = h.isEmpty ? -1 : text.toLowerCase().indexOf(h);
    if (i < 0) return Text(text, style: AppText.bodyStrong, maxLines: 1, overflow: TextOverflow.ellipsis);
    return Text.rich(
      TextSpan(style: AppText.bodyStrong.copyWith(fontWeight: FontWeight.w400), children: [
        TextSpan(text: text.substring(0, i)),
        TextSpan(text: text.substring(i, i + h.length), style: const TextStyle(fontWeight: FontWeight.w600, color: appBlue)),
        TextSpan(text: text.substring(i + h.length)),
      ]),
      maxLines: 1,
      overflow: TextOverflow.ellipsis,
    );
  }
}
