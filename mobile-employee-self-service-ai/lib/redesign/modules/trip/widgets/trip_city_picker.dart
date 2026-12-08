import 'package:flutter/material.dart';
import 'package:get/get.dart' show Trans;
import 'package:mobile_employee_self_service/redesign/global/widget/ess_search_sheet.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_travel.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';

/// "1 city or regency" / "7 cities and regencies" di bawah nama provinsi.
String citiesCaption(int n) => n == 1 ? '1 city or regency'.tr : '@count cities and regencies'.trWith({'count': '$n'});

/// Pemilih kota untuk form trip. Kota dicari dan dimuat per halaman di server (GET /get_city?text=&page=),
/// tidak ada lagi daftar lengkap di HP.
class TripCityPicker {
  TripCityPicker._();

  /// Satu halaman kota sebagai opsi. Kota di [except] dibuang dari halaman itu. [domestic] = trip Domestic: hanya kota Indonesia.
  /// [area] National: hanya kota daftar National; Regional: kota/kabupaten di [province].
  /// [international] trip International: hanya kota besar, Indonesia dan luar negeri (sejak 2026-11-23).
  static Future<PickerPage<DinasOption>?> page(String text, int page,
      {Set<String?> except = const {}, bool domestic = false, TripDomesticArea? area, String? province, bool international = false}) async {
    final r = await ServiceTravel().cityPage(
        text: text, page: page, domestic: domestic, area: area?.name ?? (international ? 'international' : null), province: area == TripDomesticArea.regional ? province : null);
    if (r == null) return null;
    return PickerPage([
      for (final x in r.$1)
        if ((x.code ?? '').isNotEmpty && !except.contains(x.code))
          DinasOption(kode: x.code!, nama: x.name ?? x.code!, provinceCode: x.provinceCode, provinceName: x.provinceName, includes: x.includes),
    ], r.$2);
  }

  static Future<DinasOption?> pick(
      {required String title, String? subtitle, String? selected, Set<String?> except = const {}, bool domestic = false, TripDomesticArea? area, String? province, bool international = false}) {
    return SearchPickerSheet.showRemote<DinasOption>(
      title: title,
      subtitle: subtitle,
      fetch: (text, page) => TripCityPicker.page(text, page, except: except, domestic: domestic, area: area, province: province, international: international),
      label: (x) => x.nama,
      // National: nama provinsi di bawah kota; mencari kabupaten menyebut kabupatennya ("Kalimantan Barat · includes Ketapang").
      // International: mencari kabupaten Indonesia menyebut kabupatennya ("includes Ketapang").
      caption: area == null
          ? (international ? (x) => (x.includes ?? '').isEmpty ? '' : 'includes @value'.trWith({'value': x.includes!}) : null)
          : (x) => [
                if (area == TripDomesticArea.national) x.provinceName,
                if ((x.includes ?? '').isNotEmpty) 'includes @value'.trWith({'value': x.includes!}),
              ].whereType<String>().where((s) => s.isNotEmpty).join(' · '),
      isSelected: (x) => x.kode == selected,
      searchHint: 'Search city or regency'.tr,
      icon: Icons.location_on_outlined,
    );
  }

  /// Provinsi untuk trip Regional (GET /get_province), dengan jumlah kota dan kabupaten di dalamnya.
  static Future<DinasProvince?> pickProvince({String? selected}) async {
    final items = await ServiceTravel().getProvinces();
    if (items == null) return null;
    return SearchPickerSheet.show<DinasProvince>(
      title: 'Province'.tr,
      subtitle: 'From and To come from this province.'.tr,
      items: items,
      label: (x) => x.nama,
      caption: (x) => citiesCaption(x.cityCount),
      isSelected: (x) => x.kode == selected,
      searchHint: 'Search province'.tr,
      icon: Icons.map_outlined,
    );
  }
}
