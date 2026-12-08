import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

/// Chip filter canvas ("All 4", "Pending", "Last week"). `onDark` untuk chip di dalam header navy.
class EssChip extends StatelessWidget {
  const EssChip({super.key, required this.label, required this.selected, this.onTap, this.onDark = false, this.dropdown = false});

  final String label;
  final bool selected;
  final VoidCallback? onTap;
  final bool onDark;

  /// Panah kecil ke bawah: chip membuka pilihan ("All my locations ▾").
  final bool dropdown;

  @override
  Widget build(BuildContext context) {
    final (bg, fg, border) = onDark
        ? (selected ? appWhite : appOnDarkFill, selected ? appInk : appOnDark, selected ? null : appOnDarkLine)
        : (selected ? appInk : appWhite, selected ? appWhite : appInkSoft, selected ? null : appLine);

    return Semantics(
      selected: selected,
      button: true,
      child: Material(
        color: bg,
        shape: StadiumBorder(side: border == null ? BorderSide.none : BorderSide(color: border)),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Container(
            height: 32.sp,
            padding: EdgeInsets.symmetric(horizontal: 14.sp),
            // Lebar mengikuti teks, juga di dalam Wrap/Column (jangan melebar penuh).
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              Text(label.tr, style: AppText.chip.copyWith(color: fg, fontWeight: selected ? FontWeight.w500 : FontWeight.w400)),
              if (dropdown) ...[SizedBox(width: 4.sp), Icon(Icons.arrow_drop_down_rounded, size: 18.sp, color: fg)],
            ]),
          ),
        ),
      ),
    );
  }
}

/// Deretan chip yang bisa digeser horizontal.
class EssChipBar extends StatelessWidget {
  const EssChipBar({super.key, required this.labels, required this.selected, required this.onSelected, this.onDark = false});

  final List<String> labels;
  final int selected;
  final ValueChanged<int> onSelected;
  final bool onDark;

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      clipBehavior: Clip.none,
      child: Row(
        children: [
          for (var i = 0; i < labels.length; i++) ...[
            if (i > 0) SizedBox(width: 6.sp),
            EssChip(label: labels[i], selected: i == selected, onDark: onDark, onTap: () => onSelected(i)),
          ],
        ],
      ),
    );
  }
}

/// Segmented control canvas (Font size Small/Normal/Large, trip type, IDP/Talent). `onDark` untuk di header.
class EssSegmented extends StatelessWidget {
  const EssSegmented({super.key, required this.labels, required this.selected, required this.onChanged, this.onDark = false, this.badges, this.disabled = const {}});

  final List<String> labels;
  final int selected;
  final ValueChanged<int> onChanged;
  final bool onDark;

  /// Angka kecil di samping label (canvas My Task: "IDP 2", "Talent Development 1"); 0 = tidak tampil.
  final List<int>? badges;

  /// Indeks segmen yang tidak bisa dipilih (teks pudar, ketukan diabaikan).
  final Set<int> disabled;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.all(4.sp),
      decoration: BoxDecoration(
        color: onDark ? appOnDarkFill : appSurfaceMuted,
        borderRadius: BorderRadius.circular(radiusPill),
        border: onDark ? Border.all(color: appOnDarkLine) : null,
      ),
      child: Row(
        children: [
          for (var i = 0; i < labels.length; i++)
            Expanded(
              child: Semantics(
                selected: i == selected,
                button: true,
                enabled: !disabled.contains(i),
                child: GestureDetector(
                  onTap: disabled.contains(i) ? null : () => onChanged(i),
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 160),
                    height: 38.sp,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      color: i == selected ? (onDark ? appWhite : appInk) : Colors.transparent,
                      borderRadius: BorderRadius.circular(radiusPill),
                    ),
                    child: Row(mainAxisSize: MainAxisSize.min, children: [
                      Flexible(
                        child: Text(
                          labels[i].tr,
                          overflow: TextOverflow.ellipsis,
                          style: AppText.chip.copyWith(
                            fontSize: badges == null ? null : 14.sp,
                            color: i == selected
                                ? (onDark ? appInk : appWhite)
                                : disabled.contains(i)
                                    ? appTextMuted.withValues(alpha: 0.5)
                                    : (onDark ? appOnDarkMuted : appInkSoft),
                            fontWeight: i == selected ? FontWeight.w500 : FontWeight.w400,
                          ),
                        ),
                      ),
                      if (badges != null && i < badges!.length && badges![i] > 0) ...[
                        SizedBox(width: 6.sp),
                        EssCountDot(badges![i], active: i == selected, onDark: onDark),
                      ],
                    ]),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// Pilihan radio dalam satu baris (bus tambahan: "One way" / "Round trip"). Warna ink seperti segmen terpilih.
class EssRadioRow extends StatelessWidget {
  const EssRadioRow({super.key, required this.labels, required this.selected, required this.onChanged});

  final List<String> labels;
  final int selected;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) {
    return Wrap(spacing: 20.sp, runSpacing: 4.sp, children: [
      for (var i = 0; i < labels.length; i++)
        Semantics(
          inMutuallyExclusiveGroup: true,
          checked: i == selected,
          button: true,
          child: InkWell(
            onTap: () => onChanged(i),
            borderRadius: BorderRadius.circular(radiusPill),
            child: Padding(
              padding: EdgeInsets.symmetric(vertical: 8.sp, horizontal: 2.sp),
              child: Row(mainAxisSize: MainAxisSize.min, children: [
                Icon(i == selected ? Icons.radio_button_checked_rounded : Icons.radio_button_unchecked_rounded, size: 20.sp, color: i == selected ? appInk : appTextMuted),
                SizedBox(width: 8.sp),
                Text(labels[i].tr, style: i == selected ? AppText.bodyStrong : AppText.body.copyWith(color: appInkSoft)),
              ]),
            ),
          ),
        ),
    ]);
  }
}

/// Angka bulat kecil di tab/segmen (biru saat aktif, tembus saat tidak).
class EssCountDot extends StatelessWidget {
  const EssCountDot(this.count, {super.key, this.active = false, this.onDark = true});

  final int count;
  final bool active;
  final bool onDark;

  @override
  Widget build(BuildContext context) {
    return Container(
      constraints: BoxConstraints(minWidth: 18.sp),
      height: 18.sp,
      padding: EdgeInsets.symmetric(horizontal: 4.sp),
      alignment: Alignment.center,
      decoration: BoxDecoration(color: active ? appBlue : (onDark ? appOnDarkCardLine : appSurfaceMuted), borderRadius: BorderRadius.circular(radiusPill)),
      child: Text('$count', style: AppText.badge.copyWith(fontSize: 11.sp, color: active || onDark ? appWhite : appInkSoft)),
    );
  }
}

/// Tab bergaris bawah (canvas My Task: "My Task · Mentoring · My Mentee").
class EssUnderlineTabs extends StatelessWidget {
  const EssUnderlineTabs({super.key, required this.labels, required this.selected, required this.onSelected, this.badges});

  final List<String> labels;
  final int selected;
  final ValueChanged<int> onSelected;
  final List<int>? badges;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appOnDarkCardLine))),
      child: Row(children: [
        for (var i = 0; i < labels.length; i++)
          Expanded(
            child: Semantics(
              selected: i == selected,
              button: true,
              child: InkWell(
                onTap: () => onSelected(i),
                child: Container(
                  padding: EdgeInsets.symmetric(vertical: 10.sp),
                  decoration: BoxDecoration(border: Border(bottom: BorderSide(color: i == selected ? appWhite : Colors.transparent, width: 2))),
                  child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                    Flexible(
                      child: Text(
                        labels[i].tr,
                        overflow: TextOverflow.ellipsis,
                        style: AppText.bodyStrong.copyWith(color: i == selected ? appOnDark : appOnDarkMuted, fontWeight: i == selected ? FontWeight.w600 : FontWeight.w400),
                      ),
                    ),
                    if (badges != null && i < badges!.length && badges![i] > 0) ...[SizedBox(width: 6.sp), EssCountDot(badges![i])],
                  ]),
                ),
              ),
            ),
          ),
      ]),
    );
  }
}
