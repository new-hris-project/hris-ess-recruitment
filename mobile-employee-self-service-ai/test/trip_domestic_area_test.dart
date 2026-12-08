import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/transport/model/model_transport.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';

/// Domestic National / Regional (api-employee-self-service docs/api/dinas.md, "Domestic area").
void main() {
  test('domestic_area is sent in capitals and read back in any case', () {
    expect(TripDomesticArea.national.apiValue, 'NATIONAL');
    expect(TripDomesticArea.regional.apiValue, 'REGIONAL');
    expect(TripDomesticArea.fromApi('REGIONAL'), TripDomesticArea.regional);
    expect(TripDomesticArea.fromApi('national'), TripDomesticArea.national);
    expect(TripDomesticArea.fromApi(null), isNull);
    expect(TripDomesticArea.fromApi('GALAXY'), isNull);
  });

  test('a city from get_city carries its province and the regency it was found by', () {
    final city = ModelCity.fromJson({'kode': 'PONTIANAK', 'nama': 'Pontianak', 'kode_provinsi': 'KALBAR', 'nama_provinsi': 'Kalimantan Barat', 'includes': 'Ketapang'});
    expect(city.provinceCode, 'KALBAR');
    expect(city.provinceName, 'Kalimantan Barat');
    expect(city.includes, 'Ketapang');

    final plain = ModelCity.fromJson({'kode': 'SIN', 'nama': 'Singapore'});
    expect(plain.provinceCode, isNull);
    expect(plain.includes, isNull);
  });

  test('a province from get_province has its number of Regional cities', () {
    final p = DinasProvince.fromJson({'kode': 'KALBAR', 'nama': 'Kalimantan Barat', 'jumlah_kota': 14});
    expect(p.kode, 'KALBAR');
    expect(p.nama, 'Kalimantan Barat');
    expect(p.cityCount, 14);
    expect(DinasProvince.fromJson({'kode': 'X', 'nama': 'X'}).cityCount, 0);
  });

  test('the trip detail keeps domestic_area', () {
    final regional = DinasDetail.fromJson({'id': 'DNS/1', 'domestic_area': 'REGIONAL', 'kode_provinsi_origin_city': 'KALBAR'});
    expect(regional.domesticArea, 'REGIONAL');
    expect(regional.originProvince, 'KALBAR');
    expect(DinasDetail.fromJson({'id': 'DNS/2'}).domesticArea, isNull);
  });
}
