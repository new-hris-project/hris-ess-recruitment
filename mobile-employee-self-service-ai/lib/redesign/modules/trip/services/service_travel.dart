import 'package:get/get.dart' show Trans;
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/toast.dart';
import 'package:mobile_employee_self_service/redesign/modules/hotel/model/model_hotel.dart';
import 'package:mobile_employee_self_service/redesign/modules/transport/model/model_transport.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip.dart';

/// Endpoint perjalanan dinas, transport dan hotel. Disalin dari service_business_trip.dart,
/// service_transport.dart dan service_accomodation.dart di lib/ess_new (path dan body sama).
class ServiceTravel {
  static final _json = Options(contentType: 'application/json');

  // ── Business trip
  Future<List<ModelTrip>?> getTrips() => _list('/get_dinas', ModelTrip.fromJson);

  /// Perjalanan yang sudah disetujui dan belum selesai (dipilih di form transport/hotel).
  Future<List<ModelTrip>?> getActiveTrips() => _list('/get_dinas_aktif', ModelTrip.fromJson);
  Future<(bool, String)> cancelTrip(String id, String reason) => _patch('/cancel_dinas', {'id': id, 'reason': reason});

  // ── Transport
  /// Satu halaman kota dari GET /get_city (bawaan 20, maksimum 100). [text] dicari server (nama / kode). [domestic]: hanya kota
  /// Indonesia (trip Domestic); tanpa itu semua negara (International).
  /// Server lama mengirim semua baris tanpa has_more, jadi dianggap halaman terakhir. null = gagal (toast sudah tampil).
  /// [area] 'national' / 'regional' (trip Domestic): hanya kota daftar National, atau kota Regional di [province].
  Future<(List<ModelCity>, bool)?> cityPage({String text = '', int page = 1, int limit = 20, bool domestic = false, String? area, String? province}) async {
    try {
      final responseApi = await ClientApi().dio.get('/get_city',
          queryParameters: {
            'page': page,
            'limit': limit,
            if (text.trim().isNotEmpty) 'text': text.trim(),
            if (domestic) 'domestic': 1,
            if (area != null) 'area': area,
            if (province != null && province.isNotEmpty) 'kode_provinsi': province,
          },
          options: _json);
      final result = json.decode(responseApi.data);
      if (result['success'] != true && result['status'] != true) {
        CustomToast.error(result['message']?.toString() ?? 'Failed to load data'.tr);
        return null;
      }
      final rows = result['data'] as List? ?? [];
      return ([for (final x in rows) ModelCity.fromJson(x)], result['has_more'] == true);
    } on DioException catch (e) {
      ClientApi.handleException(e);
      return null;
    }
  }

  /// Provinsi untuk trip Regional, dengan jumlah kota/kabupaten yang bisa dipilih. null = gagal (toast sudah tampil).
  Future<List<DinasProvince>?> getProvinces() => _list('/get_province', DinasProvince.fromJson);

  Future<List<ModelTransport>?> getTransports() => _list('/get_transport', ModelTransport.fromJson);
  Future<(bool, String)> createTransport(ModelTransport t) => _send(() => ClientApi().dio.post('/create_transport', data: jsonEncode(t.toJson()), options: _json));
  Future<(bool, String)> cancelTransport(String id, String reason) => _patch('/cancel_transport', {'id': id, 'reason': reason});
  Future<(bool, String)> rejectTransport(String id, String reason) => _patch('/reject_transport', {'id': id, 'reason': reason});
  Future<(bool, String)> confirmTransport(String id) => _patch('/confirm_transport', {'id': id});

  // ── Hotel
  /// Hotel partner sesuai level jabatan; [cityCodes] menyaring lokasi di server (kode provinsi ikut
  /// kota-kotanya). Kosong = semua lokasi.
  Future<List<ModelHotel>?> getHotels({List<String> cityCodes = const []}) =>
      _list('/get_hotel', ModelHotel.fromJson, query: cityCodes.isEmpty ? null : {'city_code': cityCodes.join(',')});
  Future<List<ModelAccommodation>?> getAccommodations() => _list('/get_akomodasi', ModelAccommodation.fromJson);
  Future<(bool, String)> createAccommodation(ModelAccommodation a) => _send(() => ClientApi().dio.post('/create_akomodasi', data: jsonEncode(a.toJson()), options: _json));
  Future<(bool, String)> cancelAccommodation(String id, String reason) => _patch('/cancel_akomodasi', {'id': id, 'reason': reason});
  Future<(bool, String)> rejectAccommodation(String id, String reason) => _patch('/reject_akomodasi', {'id': id, 'reason': reason});
  Future<(bool, String)> confirmAccommodation(String id) => _patch('/confirm_akomodasi', {'id': id});

  /// null = gagal (toast sudah tampil); list kosong = memang tidak ada data.
  Future<List<T>?> _list<T>(String path, T Function(Map<String, dynamic>) parse, {Map<String, dynamic>? query}) async {
    try {
      final responseApi = await ClientApi().dio.get(path, queryParameters: query, options: _json);
      final result = json.decode(responseApi.data);
      if (result['success'] == true) return (result['data'] as List? ?? []).map((x) => parse(x)).toList();
      CustomToast.error(result['message']?.toString() ?? 'Failed to load data'.tr);
      return null;
    } on DioException catch (e) {
      ClientApi.handleException(e);
      return null;
    }
  }

  Future<(bool, String)> _patch(String path, Map<String, dynamic> body) => _send(() => ClientApi().dio.patch(path, data: jsonEncode(body), options: _json));

  Future<(bool, String)> _send(Future<Response> Function() call) async {
    try {
      final responseApi = await call();
      final result = jsonDecode(responseApi.data);
      return (result['success'] == true, result['message']?.toString() ?? '');
    } on DioException catch (e) {
      return (false, ClientApi.errorMessage(e));
    }
  }
}
