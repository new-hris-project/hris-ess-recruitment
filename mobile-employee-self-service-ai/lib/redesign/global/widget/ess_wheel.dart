import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

/// Roda geser satu kolom (canvas TimePicker): item terpilih besar, lainnya pudar.
/// Dipakai Time picker (jam/menit, berputar) dan Month and year (bulan/tahun).
/// Item yang [enabled] false tampil lebih pudar; bila roda berhenti di situ, roda pindah ke item terdekat yang boleh.
class EssWheel extends StatefulWidget {
  const EssWheel({
    super.key,
    required this.items,
    required this.value,
    required this.onChanged,
    required this.label,
    this.width,
    this.looping = false,
    this.enabled,
  });

  final List<String> items;
  final int value;
  final ValueChanged<int> onChanged;

  /// Untuk pembaca layar, contoh "Hour".
  final String label;
  final double? width;
  final bool looping;
  final bool Function(int index)? enabled;

  /// Tinggi satu item; roda menampilkan lima item.
  static double get itemHeight => 40.sp;

  /// Pita abu-abu di belakang item terpilih, dipasang di [Stack] bersama roda-rodanya.
  static Widget band({double margin = 24}) => Container(
        height: itemHeight,
        margin: EdgeInsets.symmetric(horizontal: margin.sp),
        decoration: BoxDecoration(color: appSurfaceMuted, borderRadius: BorderRadius.circular(12.sp)),
      );

  @override
  State<EssWheel> createState() => _EssWheelState();
}

class _EssWheelState extends State<EssWheel> {
  late final _controller = FixedExtentScrollController(initialItem: widget.value);

  int get _count => widget.items.length;
  bool _ok(int i) => widget.enabled?.call(i) ?? true;

  @override
  void didUpdateWidget(EssWheel old) {
    super.didUpdateWidget(old);
    // Pilihan berubah dari luar (mis. tahun diganti sehingga bulan ini tidak boleh lagi).
    WidgetsBinding.instance.addPostFrameCallback((_) => _snapToAllowed());
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _snapToAllowed() {
    // Jangan mengganggu saat roda masih digeser; dicek lagi ketika berhenti.
    if (!mounted || !_controller.hasClients || _controller.position.isScrollingNotifier.value || _ok(widget.value)) return;
    for (var d = 1; d < _count; d++) {
      for (final i in [widget.value - d, widget.value + d]) {
        if (i >= 0 && i < _count && _ok(i)) {
          _controller.animateToItem(i, duration: const Duration(milliseconds: 200), curve: Curves.easeOut);
          return;
        }
      }
    }
  }

  Widget _item(int i) => Center(
        child: Text(
          widget.items[i],
          style: i == widget.value
              ? AppText.title.copyWith(fontSize: 22.sp, fontWeight: FontWeight.w500, color: _ok(i) ? appInk : appTextFaint)
              : AppText.title.copyWith(fontSize: 17.sp, fontWeight: FontWeight.w400, color: _ok(i) ? appTextFaint : appLineStrong),
        ),
      );

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: widget.width ?? 72.sp,
      height: EssWheel.itemHeight * 5,
      child: Semantics(
        label: widget.label,
        value: widget.items[widget.value],
        child: NotificationListener<ScrollEndNotification>(
          onNotification: (_) {
            Future.microtask(_snapToAllowed);
            return false;
          },
          child: ListWheelScrollView.useDelegate(
            controller: _controller,
            itemExtent: EssWheel.itemHeight,
            physics: const FixedExtentScrollPhysics(),
            diameterRatio: 3,
            onSelectedItemChanged: (i) => widget.onChanged(i % _count),
            childDelegate: widget.looping
                ? ListWheelChildLoopingListDelegate(children: [for (var i = 0; i < _count; i++) _item(i)])
                : ListWheelChildBuilderDelegate(childCount: _count, builder: (_, i) => _item(i)),
          ),
        ),
      ),
    );
  }
}
