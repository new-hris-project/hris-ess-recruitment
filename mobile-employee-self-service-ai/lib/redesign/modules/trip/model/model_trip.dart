import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/model/model_approver.dart';
import 'package:mobile_employee_self_service/redesign/modules/hotel/model/model_hotel.dart';
import 'package:mobile_employee_self_service/redesign/modules/transport/model/model_transport.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

/// Perjalanan dinas. Disalin dari lib/ess_new/business_trip/model/model_bussiness_trip.dart.
class ModelTrip {
  ModelTrip({
    this.id,
    this.purpose,
    this.startDate,
    this.endDate,
    this.deskripsi,
    this.status,
    this.rejectedReason,
    this.canceledReason,
    this.isTransport,
    this.isHotel,
    this.destination,
    this.destinations = const [],
    this.transport = const [],
    this.accommodation = const [],
    this.approvedAt,
    this.rejectedAt,
    this.isNewFlow = false,
    this.badges = const [],
    this.routeType = '',
    this.endEstimated = false,
    this.ongoing = false,
    ModelDecidedBy? decidedBy,
  }) : decidedBy = decidedBy ?? ModelDecidedBy();

  /// Siapa yang approve / reject (atasan) dan kapan ("yyyy-MM-dd HH:mm:ss").
  final ModelDecidedBy decidedBy;
  final String? approvedAt;
  final String? rejectedAt;

  /// Dari dinas_request (alur baru). Trip lama dari get_dinas juga bisa ber-id "DNS/...", jadi id tidak bisa membedakannya.
  final bool isNewFlow;

  /// Badge trip baru dari server. Kosong pada trip lama.
  final List<String> badges;

  /// Daftar trip baru: jenis rute ("Round trip"), tanggal selesai perkiraan, dan sedang berjalan.
  final String routeType;
  final bool endEstimated;
  final bool ongoing;

  final String? id;
  final String? purpose;

  /// "yyyy-MM-dd"
  final String? startDate;
  final String? endDate;
  final String? deskripsi;
  final String? status;
  final String? rejectedReason;
  final String? canceledReason;
  final bool? isTransport;
  final bool? isHotel;
  final String? destination;

  /// Kota tujuan (tanpa kota asal) untuk saring hotel partner; kosong = trip tanpa transport.
  final List<ModelCity> destinations;
  final List<ModelTransport> transport;
  final List<ModelAccommodation> accommodation;

  factory ModelTrip.fromJson(Map<String, dynamic> json) => ModelTrip(
        id: asString(json['id']),
        purpose: json['tujuan_dinas'],
        startDate: json['start_date'],
        endDate: json['end_date'],
        deskripsi: json['deskripsi'],
        status: json['status'],
        rejectedReason: json['rejected_reason'],
        canceledReason: json['canceled_reason'],
        isTransport: _bool(json['is_transport']),
        isHotel: _bool(json['is_akomodasi']),
        destination: json['kota_destinasi'],
        destinations: [
          for (final c in (json['kota_tujuan'] as List?) ?? const [])
            if (c is Map<String, dynamic>) ModelCity.fromJson(c),
        ],
        approvedAt: asString(json['approved_at']),
        rejectedAt: asString(json['rejected_at']),
        decidedBy: ModelDecidedBy.fromJson(json),
      );

  static bool? _bool(dynamic v) => v == null ? null : (v == true || v == 1 || v == '1' || v == 'true');

  AppStatus get appStatus => AppStatus.fromApi(status);

  int get days {
    final s = DateTime.tryParse(startDate ?? ''), e = DateTime.tryParse(endDate ?? '');
    return s == null || e == null ? 0 : e.difference(s).inDays + 1;
  }
}
