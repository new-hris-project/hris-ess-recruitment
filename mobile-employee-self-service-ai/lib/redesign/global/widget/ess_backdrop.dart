import 'dart:ui' show ImageFilter;

import 'package:flutter/material.dart';

/// Blur layar di belakang popup (canvas: layar induk `filter:blur(1.5px)`, lalu scrim di atasnya).
/// Ikut animasi buka/tutup route, jadi blur muncul dan hilang bersama scrim. Tidak menangkap tap.
class EssBackdropBlur extends StatelessWidget {
  const EssBackdropBlur({super.key, required this.animation});

  final Animation<double> animation;

  /// CSS blur(1.5px) = sigma 1.5.
  static const double sigma = 1.5;

  @override
  Widget build(BuildContext context) {
    return IgnorePointer(
      child: AnimatedBuilder(
        animation: animation,
        builder: (context, _) {
          final s = sigma * animation.value;
          if (s <= 0) return const SizedBox.expand();
          return BackdropFilter(filter: ImageFilter.blur(sigmaX: s, sigmaY: s), child: const SizedBox.expand());
        },
      ),
    );
  }
}

/// Dialog tengah dengan layar belakang ter-blur. Pakai sebagai isi Get.dialog (dengan useSafeArea: false).
class EssBlurredDialog extends StatelessWidget {
  const EssBlurredDialog({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final animation = ModalRoute.of(context)?.animation;
    if (animation == null) return child;
    return Stack(children: [Positioned.fill(child: EssBackdropBlur(animation: animation)), child]);
  }
}

/// Route bottom sheet dengan blur di bawah scrim. Dipakai EssBottomSheet.show.
class EssSheetRoute<T> extends ModalBottomSheetRoute<T> {
  EssSheetRoute({required super.builder, required Color barrierColor})
      : super(isScrollControlled: true, modalBarrierColor: barrierColor, backgroundColor: Colors.transparent, elevation: 0);

  @override
  Widget buildModalBarrier() {
    return Stack(fit: StackFit.expand, children: [EssBackdropBlur(animation: animation!), super.buildModalBarrier()]);
  }
}
