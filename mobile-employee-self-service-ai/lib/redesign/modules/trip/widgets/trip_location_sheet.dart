import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_bottom_sheet.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_search_sheet.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_city_picker.dart';
import 'package:mobile_employee_self_service/redesign/utils/state_views.dart';

/// Stasiun (Train) dan pelabuhan (Ship) dari master, dikelompokkan per kota (Excel 2026-11-11):
/// daftar kota dengan panah buka-tutup; kota yang dibuka memuat lokasinya. Kota tujuan ini terbuka lebih dulu.
/// Kota dicari dan dimuat per halaman di server (handover 2026-11-11), bukan dari daftar lengkap di HP.
class TripLocationSheet {
  TripLocationSheet._();

  /// Hasil: lokasi yang dipilih dan kode kotanya.
  static Future<(DinasLocation, String)?> show({
    required String title,
    required Future<List<DinasLocation>> Function(String cityCode) load,
    DinasOption? startCity,
    bool domestic = false,
    String? selected,
    DinasLocation? other,
  }) {
    return EssBottomSheet.show<(DinasLocation, String)>(
      title: title,
      showClose: false,
      child: _CityList(load: load, startCity: startCity, domestic: domestic, selected: selected, other: other),
    );
  }
}

class _CityList extends StatefulWidget {
  const _CityList({required this.load, this.startCity, this.domestic = false, this.selected, this.other});

  /// Baris "Other" di bawah kotak cari: lokasinya tidak ada di daftar, hasilnya (other, '').
  final DinasLocation? other;

  final Future<List<DinasLocation>> Function(String cityCode) load;
  final DinasOption? startCity;
  final bool domestic;
  final String? selected;

  @override
  State<_CityList> createState() => _CityListState();
}

class _CityListState extends State<_CityList> {
  final _open = <String>{};
  final _loaded = <String, List<DinasLocation>>{};
  final _loading = <String>{};
  final _scroll = ScrollController();
  late final RemotePager<DinasOption> _pager = RemotePager<DinasOption>(_fetchCities)..reload();

  /// Kota tujuan ini selalu paling atas selama namanya cocok dengan teks cari.
  Future<PickerPage<DinasOption>?> _fetchCities(String text, int page) async {
    final start = widget.startCity;
    final r = await TripCityPicker.page(text, page, except: {if (start != null) start.kode}, domestic: widget.domestic);
    if (r == null || start == null || page != 1 || !start.nama.toLowerCase().contains(text.toLowerCase())) return r;
    return PickerPage([start, ...r.items], r.hasMore);
  }

  @override
  void initState() {
    super.initState();
    final start = widget.startCity;
    if (start != null) _toggle(start.kode);
  }

  @override
  void dispose() {
    _pager.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _toggle(String city) async {
    if (!_open.remove(city)) _open.add(city);
    setState(() {});
    if (!_open.contains(city) || _loaded.containsKey(city) || _loading.contains(city)) return;
    setState(() => _loading.add(city));
    final items = await widget.load(city);
    if (!mounted) return;
    setState(() {
      _loading.remove(city);
      _loaded[city] = items;
    });
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        PickerSearchBox(hint: 'Search'.tr, onChanged: _pager.search),
        if (widget.other != null)
          InkWell(
            onTap: () => Get.back(result: (widget.other!, '')),
            child: Container(
              padding: EdgeInsets.symmetric(vertical: 12.sp),
              decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
              child: Row(children: [
                Icon(Icons.edit_outlined, size: 18.sp, color: appTextMuted),
                SizedBox(width: 12.sp),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(widget.other!.nama.tr, style: AppText.bodyStrong),
                    Text('Not in the list? Type it yourself.'.tr, style: AppText.caption),
                  ]),
                ),
                if (widget.other!.kode == widget.selected) Icon(Icons.check_rounded, size: 18.sp, color: appInk),
              ]),
            ),
          ),
        ListenableBuilder(
          listenable: _pager,
          builder: (context, _) {
            final cities = _pager.items;
            if (cities.isEmpty && _pager.failed) return ErrorView(onRetry: _pager.reload);
            if (cities.isEmpty && (_pager.loading || _pager.hasMore)) return const PickerLoadingRow();
            if (cities.isEmpty) return EmptyView(title: 'Nothing found'.tr, icon: Icons.search_off_rounded);
            PickerScrollMore.fillIfShort(_pager, _scroll);
            return ConstrainedBox(
              constraints: BoxConstraints(maxHeight: MediaQuery.of(context).size.height * 0.5),
              child: PickerScrollMore(
                pager: _pager,
                child: ListView(
                  controller: _scroll,
                  shrinkWrap: true,
                  children: [
                    for (final city in cities) ..._cityRows(city),
                    if (_pager.hasMore) const PickerLoadingRow(),
                  ],
                ),
              ),
            );
          },
        ),
      ],
    );
  }

  List<Widget> _cityRows(DinasOption city) {
    final open = _open.contains(city.kode);
    final items = _loaded[city.kode];
    return [
      InkWell(
        onTap: () => _toggle(city.kode),
        child: Container(
          padding: EdgeInsets.symmetric(vertical: 12.sp),
          decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
          child: Row(children: [
            Icon(Icons.location_on_outlined, size: 18.sp, color: appTextMuted),
            SizedBox(width: 12.sp),
            Expanded(child: Text(city.nama, style: AppText.bodyStrong)),
            Icon(open ? Icons.keyboard_arrow_down_rounded : Icons.chevron_right_rounded, size: 20.sp, color: appTextFaint),
          ]),
        ),
      ),
      if (open && _loading.contains(city.kode))
        const PickerLoadingRow()
      else if (open && (items ?? const []).isEmpty)
        Padding(
          padding: EdgeInsets.fromLTRB(30.sp, 10.sp, 0, 10.sp),
          child: Text('Nothing in this city'.tr, style: AppText.caption),
        )
      else if (open)
        for (final x in items!)
          InkWell(
            onTap: () => Get.back(result: (x, city.kode)),
            child: Container(
              padding: EdgeInsets.fromLTRB(30.sp, 10.sp, 0, 10.sp),
              decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
              child: Row(children: [
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text((x.shortCode ?? '').isEmpty ? x.nama : '${x.nama} - ${x.shortCode}', style: AppText.bodyStrong),
                    Text(city.nama, style: AppText.caption),
                  ]),
                ),
                if (x.kode == widget.selected) Icon(Icons.check_rounded, size: 18.sp, color: appInk),
              ]),
            ),
          ),
    ];
  }
}
