import 'dart:async';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_bottom_sheet.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';
import 'package:mobile_employee_self_service/redesign/utils/state_views.dart';

/// Picker daftar dengan pencarian (canvas PickerSheet, HotelSheet, TripSelectSheet).
/// Dipakai untuk kota, hotel, perjalanan dinas, jenis cuti, anggota keluarga.
class SearchPickerSheet {
  SearchPickerSheet._();

  static Future<T?> show<T>({
    required String title,
    String? subtitle,
    required List<T> items,
    required String Function(T) label,
    String? Function(T)? caption,
    bool Function(T)? isSelected,
    String searchHint = 'Search',
    bool searchable = true,
    String emptyText = 'Nothing found',
    IconData? icon,
  }) {
    return EssBottomSheet.show<T>(
      title: title,
      subtitle: subtitle,
      showClose: false,
      child: _SearchList<T>(
        items: items,
        label: label,
        caption: caption,
        isSelected: isSelected,
        searchHint: searchHint,
        searchable: searchable,
        emptyText: emptyText,
        icon: icon,
      ),
    );
  }

  /// Picker yang mencari dan memuat halaman di server (handover 2026-11-11): ketik = reset ke halaman 1 dengan `text`
  /// (ditunda 350 ms), scroll sampai bawah = halaman berikutnya selama has_more.
  static Future<T?> showRemote<T>({
    required String title,
    String? subtitle,
    required Future<PickerPage<T>?> Function(String text, int page) fetch,
    required String Function(T) label,
    String? Function(T)? caption,
    bool Function(T)? isSelected,
    String searchHint = 'Search',
    String emptyText = 'Nothing found',
    IconData? icon,
  }) {
    return EssBottomSheet.show<T>(
      title: title,
      subtitle: subtitle,
      showClose: false,
      child: _RemoteList<T>(fetch: fetch, label: label, caption: caption, isSelected: isSelected, searchHint: searchHint, emptyText: emptyText, icon: icon),
    );
  }
}

/// Satu halaman hasil dari server.
class PickerPage<T> {
  const PickerPage(this.items, this.hasMore);

  final List<T> items;
  final bool hasMore;
}

/// Memuat daftar per halaman dengan pencarian di server. Jawaban lama (teks sudah berganti) dibuang.
class RemotePager<T> extends ChangeNotifier {
  RemotePager(this.fetch);

  final Future<PickerPage<T>?> Function(String text, int page) fetch;
  final items = <T>[];
  bool loading = false;
  bool hasMore = true;
  bool failed = false;
  String _text = '';
  int _page = 0;
  int _seq = 0;
  bool _disposed = false;
  Timer? _timer;

  /// Dipanggil tiap ketikan.
  void search(String text) {
    final t = text.trim();
    if (t == _text) return;
    _text = t;
    _timer?.cancel();
    _timer = Timer(const Duration(milliseconds: 350), reload);
  }

  Future<void> reload() {
    _timer?.cancel();
    _seq++;
    items.clear();
    _page = 0;
    hasMore = true;
    failed = false;
    loading = false;
    return more();
  }

  Future<void> more() async {
    if (loading || !hasMore) return;
    final seq = _seq;
    loading = true;
    failed = false;
    notifyListeners();
    final r = await fetch(_text, _page + 1);
    if (_disposed || seq != _seq) return;
    loading = false;
    if (r == null) {
      failed = true;
    } else {
      _page++;
      items.addAll(r.items);
      hasMore = r.hasMore;
    }
    notifyListeners();
  }

  @override
  void notifyListeners() {
    if (!_disposed) super.notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    _timer?.cancel();
    super.dispose();
  }
}

/// Kotak cari berbentuk pil di dalam sheet picker.
class PickerSearchBox extends StatelessWidget {
  const PickerSearchBox({super.key, required this.hint, required this.onChanged});

  final String hint;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 44.sp,
      margin: EdgeInsets.only(bottom: 6.sp),
      padding: EdgeInsets.symmetric(horizontal: 14.sp),
      decoration: BoxDecoration(borderRadius: BorderRadius.circular(radiusPill), border: Border.all(color: appLine)),
      child: Row(children: [
        Icon(Icons.search_rounded, size: 16.sp, color: appTextMuted),
        SizedBox(width: 8.sp),
        Expanded(
          child: TextField(
            onChanged: onChanged,
            style: AppText.body.copyWith(color: appInk),
            decoration: InputDecoration(
              hintText: hint.tr,
              hintStyle: AppText.body.copyWith(color: appTextFaint),
              border: InputBorder.none,
              isDense: true,
              contentPadding: EdgeInsets.zero,
            ),
          ),
        ),
      ]),
    );
  }
}

/// Spinner kecil untuk baris "memuat" di bawah daftar.
class PickerLoadingRow extends StatelessWidget {
  const PickerLoadingRow({super.key});

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.symmetric(vertical: 12.sp),
        child: Center(child: SizedBox(width: 18.sp, height: 18.sp, child: const CircularProgressIndicator(strokeWidth: 2, color: appInk))),
      );
}

/// Membungkus ListView: minta halaman berikutnya saat sisa scroll tinggal sedikit. Halaman pertama yang terlalu pendek
/// untuk di-scroll dilanjutkan lewat [PickerScrollMore.fillIfShort].
class PickerScrollMore extends StatelessWidget {
  const PickerScrollMore({super.key, required this.pager, required this.child});

  final RemotePager pager;
  final Widget child;

  /// Panggil sesudah daftar tampil: bila belum bisa di-scroll dan masih ada halaman, muat lagi.
  static void fillIfShort(RemotePager pager, ScrollController c) {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (c.hasClients && c.position.maxScrollExtent <= 0 && pager.hasMore && !pager.loading && !pager.failed) pager.more();
    });
  }

  @override
  Widget build(BuildContext context) {
    return NotificationListener<ScrollNotification>(
      onNotification: (n) {
        if (n.metrics.extentAfter < 240 && !pager.failed) pager.more();
        return false;
      },
      child: child,
    );
  }
}

class _RemoteList<T> extends StatefulWidget {
  const _RemoteList({required this.fetch, required this.label, this.caption, this.isSelected, required this.searchHint, required this.emptyText, this.icon});

  final Future<PickerPage<T>?> Function(String text, int page) fetch;
  final String Function(T) label;
  final String? Function(T)? caption;
  final bool Function(T)? isSelected;
  final String searchHint;
  final String emptyText;
  final IconData? icon;

  @override
  State<_RemoteList<T>> createState() => _RemoteListState<T>();
}

class _RemoteListState<T> extends State<_RemoteList<T>> {
  late final RemotePager<T> _pager = RemotePager<T>(widget.fetch)..reload();
  final _scroll = ScrollController();

  @override
  void dispose() {
    _pager.dispose();
    _scroll.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        PickerSearchBox(hint: widget.searchHint.tr, onChanged: _pager.search),
        ListenableBuilder(
          listenable: _pager,
          builder: (context, _) {
            final items = _pager.items;
            if (items.isEmpty && _pager.failed) return ErrorView(onRetry: _pager.reload);
            if (items.isEmpty && (_pager.loading || _pager.hasMore)) return const PickerLoadingRow();
            if (items.isEmpty) return EmptyView(title: widget.emptyText.tr, icon: Icons.search_off_rounded);
            PickerScrollMore.fillIfShort(_pager, _scroll);
            return ConstrainedBox(
              constraints: BoxConstraints(maxHeight: MediaQuery.of(context).size.height * 0.5),
              child: PickerScrollMore(
                pager: _pager,
                child: ListView.builder(
                  controller: _scroll,
                  shrinkWrap: true,
                  itemCount: items.length + (_pager.hasMore ? 1 : 0),
                  itemBuilder: (_, i) {
                    if (i == items.length) return const PickerLoadingRow();
                    final item = items[i];
                    final cap = widget.caption?.call(item);
                    return InkWell(
                      onTap: () => Get.back(result: item),
                      child: Container(
                        padding: EdgeInsets.symmetric(vertical: 12.sp),
                        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
                        child: Row(children: [
                          if (widget.icon != null) ...[Icon(widget.icon, size: 18.sp, color: appTextMuted), SizedBox(width: 12.sp)],
                          Expanded(
                            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                              Text(widget.label(item), style: AppText.bodyStrong),
                              if (cap != null && cap.isNotEmpty) Text(cap, style: AppText.caption),
                            ]),
                          ),
                          if (widget.isSelected?.call(item) ?? false) Icon(Icons.check_rounded, size: 18.sp, color: appInk),
                        ]),
                      ),
                    );
                  },
                ),
              ),
            );
          },
        ),
      ],
    );
  }
}

class _SearchList<T> extends StatefulWidget {
  const _SearchList({
    required this.items,
    required this.label,
    this.caption,
    this.isSelected,
    required this.searchHint,
    required this.searchable,
    required this.emptyText,
    this.icon,
  });

  final List<T> items;
  final String Function(T) label;
  final String? Function(T)? caption;
  final bool Function(T)? isSelected;
  final String searchHint;
  final bool searchable;
  final String emptyText;
  final IconData? icon;

  @override
  State<_SearchList<T>> createState() => _SearchListState<T>();
}

class _SearchListState<T> extends State<_SearchList<T>> {
  String _q = '';

  @override
  Widget build(BuildContext context) {
    final q = _q.trim().toLowerCase();
    final shown = q.isEmpty
        ? widget.items
        : widget.items.where((i) => widget.label(i).toLowerCase().contains(q) || (widget.caption?.call(i) ?? '').toLowerCase().contains(q)).toList();
    final maxList = MediaQuery.of(context).size.height * 0.5;

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.searchable && widget.items.length > 6)
          Container(
            height: 44.sp,
            margin: EdgeInsets.only(bottom: 6.sp),
            padding: EdgeInsets.symmetric(horizontal: 14.sp),
            decoration: BoxDecoration(borderRadius: BorderRadius.circular(radiusPill), border: Border.all(color: appLine)),
            child: Row(children: [
              Icon(Icons.search_rounded, size: 16.sp, color: appTextMuted),
              SizedBox(width: 8.sp),
              Expanded(
                child: TextField(
                  onChanged: (v) => setState(() => _q = v),
                  style: AppText.body.copyWith(color: appInk),
                  decoration: InputDecoration(
                    hintText: widget.searchHint.tr,
                    hintStyle: AppText.body.copyWith(color: appTextFaint),
                    border: InputBorder.none,
                    isDense: true,
                    contentPadding: EdgeInsets.zero,
                  ),
                ),
              ),
            ]),
          ),
        if (shown.isEmpty)
          EmptyView(title: widget.emptyText, icon: Icons.search_off_rounded)
        else
          ConstrainedBox(
            constraints: BoxConstraints(maxHeight: maxList),
            child: ListView.builder(
              shrinkWrap: true,
              itemCount: shown.length,
              itemBuilder: (_, i) {
                final item = shown[i];
                final selected = widget.isSelected?.call(item) ?? false;
                final cap = widget.caption?.call(item);
                return InkWell(
                  onTap: () => Get.back(result: item),
                  child: Container(
                    padding: EdgeInsets.symmetric(vertical: 12.sp),
                    decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
                    child: Row(children: [
                      if (widget.icon != null) ...[Icon(widget.icon, size: 18.sp, color: appTextMuted), SizedBox(width: 12.sp)],
                      Expanded(
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text(widget.label(item), style: AppText.bodyStrong),
                          if (cap != null && cap.isNotEmpty) Text(cap, style: AppText.caption),
                        ]),
                      ),
                      if (selected) Icon(Icons.check_rounded, size: 18.sp, color: appInk),
                    ]),
                  ),
                );
              },
            ),
          ),
      ],
    );
  }
}

/// Baris on/off (canvas TripInfo: "Include transport", "Include hotel").
class EssSwitchRow extends StatelessWidget {
  const EssSwitchRow({super.key, required this.title, this.subtitle, required this.value, required this.onChanged});

  final String title;
  final String? subtitle;
  final bool value;
  final ValueChanged<bool>? onChanged;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(vertical: 10.sp),
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appLine))),
      child: Row(children: [
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(title, style: AppText.bodyStrong),
            if (subtitle != null) Text(subtitle!, style: AppText.caption),
          ]),
        ),
        Switch(
          value: value,
          onChanged: onChanged,
          activeThumbColor: appWhite,
          activeTrackColor: appInk,
          inactiveThumbColor: appWhite,
          inactiveTrackColor: appLineStrong,
          trackOutlineColor: const WidgetStatePropertyAll(Colors.transparent),
        ),
      ]),
    );
  }
}

/// Kotak "Booking awaiting your approval" di kartu transport/hotel yang sudah dipesan HR (status Booked).
class EssBookingBox extends StatelessWidget {
  const EssBookingBox({super.key, required this.text, this.onView, this.viewLabel = 'View booking', required this.onReject, required this.onConfirm});

  final String text;
  final VoidCallback? onView;
  final String viewLabel;
  final VoidCallback onReject;
  final VoidCallback onConfirm;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: EdgeInsets.only(top: 10.sp),
      padding: EdgeInsets.all(12.sp),
      decoration: BoxDecoration(color: appBlueSoft, borderRadius: BorderRadius.circular(14.sp)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Booking awaiting your approval'.tr, style: AppText.bodyStrong.copyWith(color: appBlue)),
          SizedBox(height: 2.sp),
          Text(text.tr, style: AppText.caption.copyWith(color: appInkSoft)),
          if (onView != null)
            TextButton(
              onPressed: onView,
              style: TextButton.styleFrom(padding: EdgeInsets.zero, minimumSize: Size(44.sp, 36.sp), alignment: Alignment.centerLeft),
              child: Text(viewLabel.tr, style: AppText.label.copyWith(color: appBlue, fontWeight: FontWeight.w500)),
            ),
          SizedBox(height: 6.sp),
          Row(children: [
            Expanded(child: _pill('Reject'.tr, appWhite, appDanger, appDangerBorder, onReject)),
            SizedBox(width: 8.sp),
            Expanded(child: _pill('Confirm'.tr, appInk, appWhite, null, onConfirm)),
          ]),
        ],
      ),
    );
  }

  Widget _pill(String label, Color bg, Color fg, Color? border, VoidCallback onTap) => Material(
        color: bg,
        shape: StadiumBorder(side: border == null ? BorderSide.none : BorderSide(color: border)),
        child: InkWell(
          customBorder: const StadiumBorder(),
          onTap: onTap,
          child: SizedBox(height: 40.sp, child: Center(child: Text(label.tr, style: AppText.button.copyWith(fontSize: 13.sp, color: fg)))),
        ),
      );
}

/// Kotak cari berbentuk pil (header Face Card, All employees). Isi bisa diganti dari luar lewat [text].
class EssSearchField extends StatefulWidget {
  const EssSearchField({super.key, this.hint = 'Search', this.text, required this.onChanged, this.onSubmitted});

  final String hint;
  final String? text;
  final ValueChanged<String> onChanged;
  final ValueChanged<String>? onSubmitted;

  @override
  State<EssSearchField> createState() => _EssSearchFieldState();
}

class _EssSearchFieldState extends State<EssSearchField> {
  late final _c = TextEditingController(text: widget.text);

  @override
  void didUpdateWidget(EssSearchField old) {
    super.didUpdateWidget(old);
    if (widget.text != null && widget.text != _c.text) {
      _c.value = TextEditingValue(text: widget.text!, selection: TextSelection.collapsed(offset: widget.text!.length));
    }
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 46.sp,
      padding: EdgeInsets.symmetric(horizontal: 14.sp),
      decoration: BoxDecoration(color: appWhite, borderRadius: BorderRadius.circular(radiusPill)),
      child: Row(children: [
        Icon(Icons.search_rounded, size: 18.sp, color: appTextMuted),
        SizedBox(width: 8.sp),
        Expanded(
          child: TextField(
            controller: _c,
            onChanged: widget.onChanged,
            onSubmitted: widget.onSubmitted,
            textInputAction: TextInputAction.search,
            style: AppText.body.copyWith(color: appInk),
            decoration: InputDecoration(
              hintText: widget.hint.tr,
              hintStyle: AppText.body.copyWith(color: appTextFaint),
              border: InputBorder.none,
              isDense: true,
              contentPadding: EdgeInsets.zero,
            ),
          ),
        ),
        if (_c.text.isNotEmpty)
          IconButton(
            tooltip: 'Clear'.tr,
            visualDensity: VisualDensity.compact,
            onPressed: () {
              _c.clear();
              widget.onChanged('');
              setState(() {});
            },
            icon: Icon(Icons.close_rounded, size: 16.sp, color: appTextMuted),
          ),
      ]),
    );
  }
}
