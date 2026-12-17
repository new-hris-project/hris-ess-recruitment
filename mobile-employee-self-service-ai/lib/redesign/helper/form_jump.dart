import 'package:flutter/widgets.dart';
import 'package:get/get.dart';

/// Gulir ke isian [field]. Halaman form memakai daftar yang hanya membuat isian di sekitar layar, jadi isian yang jauh belum punya
/// context: form digulir per layar (dari atas) sampai isian itu ada, baru ditampilkan. Tanpa ini pesan "Fill in the required fields"
/// muncul tanpa menunjukkan isian mana yang kurang.
Future<void> jumpToField(Map<Object, GlobalKey> keys, Object field) async {
  BuildContext? at() {
    final context = keys[field]?.currentContext;
    return context != null && context.mounted ? context : null;
  }

  if (at() == null) {
    final any = keys.values.map((k) => k.currentContext).where((c) => c != null && c.mounted).firstOrNull;
    final position = any == null ? null : Scrollable.maybeOf(any)?.position;
    if (position == null) return;
    for (var y = position.minScrollExtent;; y += position.viewportDimension * 0.8) {
      position.jumpTo(y.clamp(position.minScrollExtent, position.maxScrollExtent));
      await WidgetsBinding.instance.endOfFrame;
      if (at() != null || y >= position.maxScrollExtent) break;
    }
  }
  final context = at();
  if (context != null && context.mounted) await Scrollable.ensureVisible(context, duration: const Duration(milliseconds: 300), alignment: 0.15);
}

/// Sama seperti [jumpToField], untuk form yang isiannya tidak punya kunci: digulir ke pesan error pertama yang tampil di layar aktif.
/// [messages] = isi pesan error form itu (null diabaikan).
void jumpToError(Iterable<String?> messages) {
  final wanted = messages.whereType<String>().toSet();
  if (wanted.isEmpty) return;
  WidgetsBinding.instance.addPostFrameCallback((_) => _jumpToError(wanted));
}

Future<void> _jumpToError(Set<String> messages) async {
  final root = Get.overlayContext;
  if (root == null) return;

  // Form = daftar vertikal terbesar di route yang sedang tampil.
  ScrollableState? form;
  void findForm(Element e) {
    if (e is StatefulElement && e.state is ScrollableState) {
      final s = e.state as ScrollableState;
      if (s.position.axis == Axis.vertical && s.position.hasContentDimensions && (ModalRoute.of(e)?.isCurrent ?? false)) {
        if (form == null || s.position.viewportDimension > form!.position.viewportDimension) form = s;
      }
    }
    e.visitChildren(findForm);
  }

  (root as Element).visitChildren(findForm);
  final found = form;
  if (found == null) return;
  final position = found.position;

  BuildContext? first() {
    BuildContext? hit;
    void find(Element e) {
      if (hit != null) return;
      final w = e.widget;
      if (w is Text && messages.contains(w.data)) {
        hit = e;
        return;
      }
      e.visitChildren(find);
    }

    (found.context as Element).visitChildren(find);
    return hit;
  }

  var at = first();
  if (at == null) {
    for (var y = position.minScrollExtent;; y += position.viewportDimension * 0.8) {
      position.jumpTo(y.clamp(position.minScrollExtent, position.maxScrollExtent));
      await WidgetsBinding.instance.endOfFrame;
      at = first();
      if (at != null || y >= position.maxScrollExtent) break;
    }
  }
  if (at != null && at.mounted) await Scrollable.ensureVisible(at, duration: const Duration(milliseconds: 300), alignment: 0.4);
}
