import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/attendance/model/model_attendance.dart';
import 'package:mobile_employee_self_service/redesign/modules/attendance/services/service_attendance.dart';
// import 'package:mobile_employee_self_service/redesign/modules/hotel/model/model_hotel.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/model/model_leave.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/services/service_leave.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/model/model_medical.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/services/service_medical.dart';
// import 'package:mobile_employee_self_service/redesign/modules/transport/model/model_transport.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_travel.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_dinas.dart';

enum RequestKind {
  leave('Leave'),
  trip('Trip'),
  medical('Medical'),
  attendance('Attendance'),
  transport('Transport'),
  hotel('Hotel');

  const RequestKind(this._label);
  final String _label;
  String get label => _label.tr;
}

/// Satu baris di daftar semua permintaan.
class RequestRow {
  const RequestRow({required this.kind, required this.title, required this.subtitle, required this.status, this.statusText, this.amount, this.date, this.trip});

  final RequestKind kind;
  final String title;
  final String subtitle;
  final AppStatus status;
  final String? statusText;

  /// Angka di kanan ("3 days", "Rp 450.000", "17:05").
  final String? amount;

  /// Tanggal untuk urutan dan kelompok bulan.
  final DateTime? date;

  /// Untuk trip: dibuka di detail trip.
  final ModelTrip? trip;
}

/// Semua permintaan saya (canvas Requests). Belum ada satu API untuk semuanya, jadi enam daftar
/// yang sudah ada (cuti, absen, medical, trip, transport, hotel) diambil bersamaan lalu digabung.
class ControllerRequests extends GetxController {
  final isLoading = true.obs;
  final failed = false.obs;
  final rows = <RequestRow>[].obs;
  final kind = Rxn<RequestKind>();

  @override
  void onInit() {
    load();
    super.onInit();
  }

  static String _n(int n, String one) => '$n ${n == 1 ? one : '${one}s'}';

  Future<void> load() async {
    if (rows.isEmpty) isLoading.value = true;
    final travel = ServiceTravel();
    final r = await Future.wait<List<Object>?>([
      ServiceLeave().getTrnLeave(),
      ServiceAttendance().getTrnAttendance(),
      ServiceMedical().getClaims(),
      travel.getTrips(),
      ServiceDinas().list(),
      // Transport dan Hotel sekarang di dalam Business trip (2026-10-31).
      // travel.getTransports(),
      // travel.getAccommodations(),
    ]);
    final out = <RequestRow>[];
    for (final l in (r[0] as List<ModelLeave>?) ?? const <ModelLeave>[]) {
      final d = l.sortedDates;
      out.add(RequestRow(
        kind: RequestKind.leave,
        title: l.activityName ?? 'Leave'.tr,
        subtitle: d.isEmpty ? '' : Format.dateRange(d.first.toIso8601String(), d.last.toIso8601String()),
        amount: l.isHourly ? '${Format.hm(l.startTime)} – ${Format.hm(l.endTime)}' : _n(l.dates.length, 'day'),
        status: l.appStatus,
        statusText: l.status,
        date: d.firstOrNull,
      ));
    }
    for (final a in (r[1] as List<ModelAttendance>?) ?? const <ModelAttendance>[]) {
      out.add(RequestRow(
        kind: RequestKind.attendance,
        title: 'Attendance Correction'.tr,
        subtitle: [Format.dayMonth(a.date), a.deskripsi].whereType<String>().where((s) => s.isNotEmpty).join(' · '),
        amount: [a.timeIn, a.timeOut].whereType<String>().join(' – '),
        status: a.appStatus,
        statusText: a.status,
        date: Format.parse(a.date),
      ));
    }
    for (final m in (r[2] as List<ModelMedicalClaim>?) ?? const <ModelMedicalClaim>[]) {
      out.add(RequestRow(
        kind: RequestKind.medical,
        title: 'Medical · @value'.trWith({'value': m.medicalType ?? 'claim'.tr}),
        subtitle: [Format.dayMonth(m.tglDokumen), m.namaPasien ?? 'self'].whereType<String>().join(' · '),
        amount: Format.rupiah(m.paidAmount),
        status: m.appStatus,
        statusText: m.status,
        date: Format.parse(m.tglDokumen) ?? Format.parse(m.createdAt),
      ));
    }
    // Business trip baru (dinas_request) dan trip lama.
    for (final trip in [for (final t in (r[4] as List<DinasTripItem>?) ?? const <DinasTripItem>[]) t.toModelTrip(), ...?(r[3] as List<ModelTrip>?)]) {
      final extras = [if (trip.isTransport ?? false) 'transport', if (trip.isHotel ?? false) 'hotel'].join(' + ');
      out.add(RequestRow(
        kind: RequestKind.trip,
        title: 'Business Trip@value'.trWith({'value': (trip.destination ?? '').isEmpty ? '' : ' · ${trip.destination}'}),
        subtitle: [Format.dateRange(trip.startDate, trip.endDate), if (extras.isNotEmpty) extras].join(' · '),
        amount: trip.days > 1 ? _n(trip.days - 1, 'night') : null,
        status: trip.appStatus,
        statusText: trip.status,
        date: Format.parse(trip.startDate),
        trip: trip,
      ));
    }
//     for (final x in (r[4] as List<ModelTransport>?) ?? const <ModelTransport>[]) {
//       out.add(RequestRow(
//         kind: RequestKind.transport,
//         title: '${x.jenisTransport ?? 'Transport'} · ${x.route}',
//         subtitle: Format.dayMonth(x.departureDate),
//         status: x.appStatus,
//         statusText: x.status,
//         date: Format.parse(x.departureDate),
//       ));
//     }
//     for (final h in (r[5] as List<ModelAccommodation>?) ?? const <ModelAccommodation>[]) {
//       out.add(RequestRow(
//         kind: RequestKind.hotel,
//         title: 'Hotel · ${h.hotelName}',
//         subtitle: Format.dateRange(h.startDate, h.endDate),
//         amount: h.nights > 0 ? _n(h.nights, 'night') : null,
//         status: h.appStatus,
//         statusText: h.status,
//         date: Format.parse(h.startDate),
//       ));
//     }
    out.sort((a, b) => (b.date ?? DateTime(1900)).compareTo(a.date ?? DateTime(1900)));
    rows.value = out;
    failed.value = r.every((x) => x == null) && rows.isEmpty;
    isLoading.value = false;
  }

  List<RequestRow> get visible => kind.value == null ? rows : rows.where((x) => x.kind == kind.value).toList();

  int count(Set<AppStatus> s) => rows.where((x) => s.contains(x.status)).length;

  static const waiting = {AppStatus.pending, AppStatus.booked};
  static const approved = {AppStatus.approved, AppStatus.approvedHr, AppStatus.confirmed, AppStatus.issued};
  static const rejected = {AppStatus.rejected, AppStatus.rejectedHr};
}
