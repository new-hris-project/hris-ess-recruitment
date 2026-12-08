import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/offline_data/screen/screen_offline.dart';

/// Badge kualitas review ("Memuaskan").
class InfQualityBadge extends StatelessWidget {
  const InfQualityBadge(this.quality, {super.key});

  final String? quality;

  @override
  Widget build(BuildContext context) {
    final q = quality;
    if (q == null) return EssBadge(label: 'Belum direview'.tr, color: appWarning, background: appWarningSoft);
    final good = q == qualityOptions[0] || q == qualityOptions[1];
    return EssBadge(label: q, color: good ? appSuccess : appDanger, background: good ? appSuccessSoft : appDangerSoft);
  }
}

/// Pilihan kualitas review (Kualitas wajib).
class InfQualityPicker extends StatelessWidget {
  const InfQualityPicker({super.key, required this.value, required this.onChanged, this.error});

  final String? value;
  final ValueChanged<String> onChanged;
  final String? error;

  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text.rich(TextSpan(text: 'Quality'.tr, style: AppText.label, children: [TextSpan(text: '\u00A0*', style: AppText.label.copyWith(color: appDanger))])),
      SizedBox(height: 8.sp),
      Wrap(spacing: 6.sp, runSpacing: 6.sp, children: [
        for (final q in qualityOptions) EssChip(label: q, selected: value == q, onTap: () => onChanged(q)),
      ]),
      if (error != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(error!, style: AppText.caption.copyWith(color: appDanger))),
    ]);
  }
}

/// Banner "Offline · n" di header IDP/Talent yang membuka Upload.
class InfPendingChip extends StatelessWidget {
  const InfPendingChip({super.key, required this.count});

  final int count;

  @override
  Widget build(BuildContext context) {
    if (count == 0) return const SizedBox.shrink();
    return Material(
      color: appOnDarkFill,
      shape: const StadiumBorder(side: BorderSide(color: appOnDarkLine)),
      child: InkWell(
        customBorder: const StadiumBorder(),
        onTap: openUpload,
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: 10.sp, vertical: 6.sp),
          child: Row(mainAxisSize: MainAxisSize.min, children: [
            Icon(Icons.cloud_off_outlined, size: 14.sp, color: appOnDark),
            SizedBox(width: 6.sp),
            Text('Offline · @count'.trWith({'count': '$count'}), style: AppText.chip.copyWith(color: appOnDark)),
          ]),
        ),
      ),
    );
  }
}

/// Bar persentase dengan label.
class InfProgress extends StatelessWidget {
  const InfProgress({super.key, required this.value, this.onDark = false});

  final double value;
  final bool onDark;

  @override
  Widget build(BuildContext context) => Row(children: [
        Expanded(
          child: ClipRRect(
            borderRadius: BorderRadius.circular(4),
            child: LinearProgressIndicator(value: value, minHeight: 6, color: onDark ? appOnDark : appBlue, backgroundColor: onDark ? appOnDarkLine : appSurfaceMuted),
          ),
        ),
        SizedBox(width: 10.sp),
        Text('${(value * 100).round()}%', style: AppText.bodyStrong.copyWith(color: onDark ? appOnDark : appInk)),
      ]);
}
