import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/controller/controller_approver.dart';
import 'package:mobile_employee_self_service/redesign/modules/hotel/model/model_hotel.dart';
import 'package:mobile_employee_self_service/redesign/modules/transport/model/model_transport.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_travel.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_dinas.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Pola riwayat yang sama untuk trip, transport dan hotel: muat daftar, filter status, jalankan aksi.
abstract class TravelHistoryController<T> extends GetxController {
  List<String> get filters;
  Future<List<T>?> fetch();
  AppStatus statusOf(T item);

  final isLoading = true.obs;
  final failed = false.obs;
  final items = <T>[].obs;
  final filter = 0.obs;
  int _requestId = 0;

  @override
  void onInit() {
    load();
    super.onInit();
  }

  Future<void> load() async {
    final requestId = ++_requestId;
    if (items.isEmpty) isLoading.value = true;
    final result = await fetch();
    if (requestId != _requestId) return;
    if (result != null) items.value = result;
    failed.value = result == null && items.isEmpty;
    isLoading.value = false;
  }

  List<T> get visible {
    final f = filters[filter.value];
    if (f == 'All') return items;
    final want = AppStatus.fromApi(f);
    return items.where((e) => statusOf(e) == want).toList();
  }

  /// Jalankan aksi ke server dengan loading + toast, lalu muat ulang daftar.
  Future<void> run(String loading, Future<(bool, String)> Function() call, String fallbackOk, String fallbackFail) async {
    LoadingDialog.show(message: loading);
    final (success, message) = await call();
    LoadingDialog.hide();
    if (!success) {
      CustomToast.error(message.isEmpty ? fallbackFail : message);
      return;
    }
    CustomToast.success(message.isEmpty ? fallbackOk : message);
    await load();
  }

  /// Alasan cancel (wajib) → konfirmasi → kirim. Sama dengan aplikasi lama.
  Future<void> askCancel({required String what, required String subtitle, required Future<(bool, String)> Function(String reason) call}) async {
    final reason = await ReasonDialog.cancel(title: 'Cancel this @what request?'.trWith({'what': what}), subtitle: subtitle);
    if (reason == null) return;
    final ok = await ConfirmDialog.show(
      title: 'Cancel this @what request?'.trWith({'what': what}),
      message: 'Your leader and HR are told the request was cancelled. This cannot be undone.'.tr,
      confirmText: 'Cancel request'.tr,
      cancelText: 'Keep request'.tr,
      type: ConfirmType.danger,
      icon: Icons.cancel_outlined,
    );
    if (ok) await run('Canceling @what...'.trWith({'what': what}), () => call(reason), 'Request cancelled'.tr, 'Failed to cancel request'.tr);
  }

  /// Booking dari HR: alasan reject (wajib) → konfirmasi → kirim.
  Future<void> askReject({required String what, required String subtitle, required Future<(bool, String)> Function(String reason) call}) async {
    final reason = await ReasonDialog.reject(
      title: 'Reject this booking?'.tr,
      subtitle: subtitle,
      note: 'HR is told why and books again.'.tr,
    );
    if (reason == null) return;
    final ok = await ConfirmDialog.show(
      title: 'Reject this @what booking?'.trWith({'what': what}),
      message: 'Reason: @reason'.trWith({'reason': reason}),
      confirmText: 'Reject'.tr,
      cancelText: 'Back'.tr,
      type: ConfirmType.danger,
      icon: Icons.block_rounded,
    );
    if (ok) await run('Rejecting @what...'.trWith({'what': what}), () => call(reason), 'Booking rejected'.tr, 'Failed to reject booking'.tr);
  }

  /// Booking dari HR: konfirmasi → kirim.
  Future<void> askConfirm({required String what, required String detail, required String next, required Future<(bool, String)> Function() call}) async {
    final ok = await ConfirmDialog.show(
      title: 'Confirm this booking?'.tr,
      message: '$detail. $next',
      confirmText: 'Confirm'.tr,
      cancelText: 'Back'.tr,
      icon: Icons.confirmation_number_outlined,
    );
    if (ok) await run('Confirming @what...'.trWith({'what': what}), call, 'Booking confirmed'.tr, 'Failed to confirm booking'.tr);
  }
}

/// Riwayat perjalanan dinas (canvas TripHistory, TripActions).
class ControllerTripHistory extends TravelHistoryController<ModelTrip> {
  @override
  List<String> get filters => const ['All', 'Pending', 'Approved', 'Rejected', 'Canceled'];
  @override
  Future<List<ModelTrip>?> fetch() async {
    final r = await Future.wait<Object?>([ServiceTravel().getTrips(), ServiceTravel().getTransports(), ServiceTravel().getAccommodations(), ServiceDinas().list()]);
    final transports = r[1] as List<ModelTransport>?, hotels = r[2] as List<ModelAccommodation>?;
    // Hanya diperbarui kalau keduanya berhasil, supaya tanda tidak hilang karena gagal muat.
    if (transports != null && hotels != null) {
      needsConfirm.assignAll({
        for (final t in transports)
          if (t.appStatus == AppStatus.booked) t.idDinas,
        for (final h in hotels)
          if (h.appStatus == AppStatus.booked) h.idDinas,
      }.whereType<String>());
    }
    // Business trip baru (dinas_request) tampil paling atas; trip lama tetap terbaca di bawahnya.
    final fresh = r[3] as List<DinasTripItem>?;
    final old = r[0] as List<ModelTrip>?;
    if (fresh == null && old == null) return null;
    return [...?fresh?.map((t) => t.toModelTrip()), ...?old];
  }

  @override
  AppStatus statusOf(ModelTrip item) => item.appStatus;

  /// Id trip yang punya booking HR menunggu konfirmasi karyawan.
  final needsConfirm = <String>{}.obs;

  int get waiting => items.where((t) => t.appStatus == AppStatus.pending).length;
  int get comingUp {
    final today = DateTime.now();
    return items.where((t) => t.appStatus == AppStatus.approved && (DateTime.tryParse(t.startDate ?? '')?.isAfter(today) ?? false)).length;
  }

  Future<void> cancel(ModelTrip t) => askCancel(
        what: 'business trip'.tr,
        subtitle: [t.purpose, Format.dateRange(t.startDate, t.endDate)].whereType<String>().join(' · '),
        call: (r) => ServiceTravel().cancelTrip(t.id ?? '', r),
      );
}

/// Riwayat transport (canvas TransportHistory, TransportActions, BookingConfirm, RejectReason).
class ControllerTransportHistory extends TravelHistoryController<ModelTransport> {
  @override
  List<String> get filters => ['All', 'Pending', 'Booked', 'Confirmed'.tr, 'Issued', 'Canceled', 'Rejected'];
  @override
  Future<List<ModelTransport>?> fetch() => ServiceTravel().getTransports();
  @override
  AppStatus statusOf(ModelTransport item) => item.appStatus;

  Future<void> cancel(ModelTransport t) =>
      askCancel(what: 'transport', subtitle: t.route, call: (r) => ServiceTravel().cancelTransport(t.id ?? '', r));

  Future<void> reject(ModelTransport t) =>
      askReject(what: 'transport', subtitle: '${t.route} · ${t.jenisTransport ?? ''}', call: (r) => ServiceTravel().rejectTransport(t.id ?? '', r));

  Future<void> confirm(ModelTransport t) => askConfirm(
        what: 'transport',
        detail: '${t.route} · ${Format.dayMonth(t.departureDate)}',
        next: 'HR then issues your e-Ticket.'.tr,
        call: () => ServiceTravel().confirmTransport(t.id ?? ''),
      );
}

/// Riwayat hotel (canvas HotelHistory, HotelActions).
class ControllerHotelHistory extends TravelHistoryController<ModelAccommodation> {
  @override
  List<String> get filters => ['All', 'Pending', 'Booked', 'Confirmed'.tr, 'Issued', 'Canceled', 'Rejected'];
  @override
  Future<List<ModelAccommodation>?> fetch() => ServiceTravel().getAccommodations();
  @override
  AppStatus statusOf(ModelAccommodation item) => item.appStatus;

  Future<void> cancel(ModelAccommodation a) =>
      askCancel(what: 'hotel', subtitle: a.hotelName, call: (r) => ServiceTravel().cancelAccommodation(a.id ?? '', r));

  Future<void> reject(ModelAccommodation a) =>
      askReject(what: 'hotel', subtitle: a.hotelName, call: (r) => ServiceTravel().rejectAccommodation(a.id ?? '', r));

  Future<void> confirm(ModelAccommodation a) => askConfirm(
        what: 'hotel',
        detail: '${a.hotelName} · ${Format.dateRange(a.startDate, a.endDate)}',
        next: 'HR then issues your e-Voucher.'.tr,
        call: () => ServiceTravel().confirmAccommodation(a.id ?? ''),
      );
}

/// Langkah progres di detail trip (canvas RequestDetail).
enum TripStepState { done, current, upcoming, failed }

class TripStep {
  const TripStep(this.title, this.state, [this.caption]);

  final String title;
  final TripStepState state;
  final String? caption;
}

/// Detail perjalanan dinas (canvas RequestDetail): progres dari status trip, lalu transport dan hotel
/// yang terhubung ke trip ini (GET /get_transport dan /get_akomodasi, disaring id_dinas).
class ControllerTripDetail extends GetxController {
  ControllerTripDetail(this.trip);

  final ModelTrip trip;

  final isLoading = true.obs;
  final failed = false.obs;
  final transports = <ModelTransport>[].obs;
  final hotels = <ModelAccommodation>[].obs;

  @override
  void onInit() {
    load();
    super.onInit();
  }

  Future<void> load() async {
    if (!_hasBookings) {
      isLoading.value = false;
      return;
    }
    isLoading.value = true;
    final r = await Future.wait([ServiceTravel().getTransports(), ServiceTravel().getAccommodations()]);
    final t = r[0] as List<ModelTransport>?, h = r[1] as List<ModelAccommodation>?;
    transports.value = (t ?? []).where((x) => x.idDinas == trip.id).toList()..sort((a, b) => (a.departureDate ?? '').compareTo(b.departureDate ?? ''));
    hotels.value = (h ?? []).where((x) => x.idDinas == trip.id).toList()..sort((a, b) => (a.startDate ?? '').compareTo(b.startDate ?? ''));
    failed.value = t == null || h == null;
    isLoading.value = false;
  }

  bool get _hasBookings => (trip.isTransport ?? false) || (trip.isHotel ?? false);

  /// Booking HR yang menunggu konfirmasi karyawan; sesudah aksi, detail dimuat ulang.
  /// Detail dan tanda "Confirm booking" di daftar trip ikut diperbarui.
  Future<void> _reload() async {
    if (Get.isRegistered<ControllerTripHistory>()) Get.find<ControllerTripHistory>().load();
    await load();
  }

  Future<void> confirmTransport(ModelTransport t) async {
    await findOrPutController(() => ControllerTransportHistory()).confirm(t);
    await _reload();
  }

  Future<void> rejectTransport(ModelTransport t) async {
    await findOrPutController(() => ControllerTransportHistory()).reject(t);
    await _reload();
  }

  Future<void> confirmHotel(ModelAccommodation h) async {
    await findOrPutController(() => ControllerHotelHistory()).confirm(h);
    await _reload();
  }

  Future<void> rejectHotel(ModelAccommodation h) async {
    await findOrPutController(() => ControllerHotelHistory()).reject(h);
    await _reload();
  }

  /// Status semua pesanan (transport + hotel) yang masih berlaku.
  List<AppStatus> get _bookingStates =>
      [...transports.map((x) => x.appStatus), ...hotels.map((x) => x.appStatus)].where((s) => s != AppStatus.canceled && s != AppStatus.rejected).toList();

  static const _booked = {AppStatus.booked, AppStatus.confirmed, AppStatus.issued};

  /// Tanggal booking terakhir dari HR, untuk keterangan langkah "booked".
  String? get _lastBooking {
    final booked = [
      for (final x in transports) (Format.parse(x.bookingAt), x.decidedBy.bookingBy),
      for (final x in hotels) (Format.parse(x.bookingAt), x.decidedBy.bookingBy),
    ].where((b) => b.$1 != null).toList()
      ..sort((a, b) => a.$1!.compareTo(b.$1!));
    if (booked.isEmpty) return null;
    return 'By @value · @value2'.trWith({'value': booked.last.$2 ?? 'HR', 'value2': DateFormat('d MMM, HH:mm').format(booked.last.$1!)});
  }

  /// "EVAN CRISTIAN SEMBIRING · 14 Oct, 14:10": siapa dan kapan atasan memutuskan.
  static String? _decided(String? name, String? at) {
    final t = Format.parse(at);
    final parts = [if (name != null) name, if (t != null) DateFormat('d MMM, HH:mm').format(t)];
    return parts.isEmpty ? null : parts.join(' · ');
  }

  List<TripStep> get steps {
    final s = trip.appStatus;
    final steps = <TripStep>[TripStep('Submitted'.tr, TripStepState.done)];
    switch (s) {
      case AppStatus.pending:
        steps.add(TripStep('Approval by your leader'.tr, TripStepState.current, 'Waiting for @leader'.trWith({'leader': ControllerApprover.to.tripLeader})));
      case AppStatus.rejected || AppStatus.rejectedHr:
        steps.add(TripStep('Rejected', TripStepState.failed,
            [_decided(trip.decidedBy.rejectedBy, trip.rejectedAt), trip.rejectedReason].whereType<String>().join(' · ')));
        return steps;
      case AppStatus.canceled:
        steps.add(TripStep('Cancelled', TripStepState.failed, trip.canceledReason));
        return steps;
      default:
        steps.add(TripStep('Approved by leader'.tr, TripStepState.done, _decided(trip.decidedBy.approvedBy, trip.approvedAt)));
    }
    final approved = s == AppStatus.approved || s == AppStatus.approvedHr;
    if (!_hasBookings) {
      steps.add(TripStep('Ready to go'.tr, approved ? TripStepState.done : TripStepState.upcoming, 'No transport or hotel requested'.tr));
      return steps;
    }
    final states = _bookingStates;
    // HR baru memesan setelah leader menyetujui.
    final allBooked = approved && states.isNotEmpty && states.every(_booked.contains);
    final allIssued = allBooked && states.every((x) => x == AppStatus.issued);
    final what = [if (trip.isTransport ?? false) 'transport', if (trip.isHotel ?? false) 'hotel'].join(' & ');
    steps.add(TripStep(
      'HR books @value'.trWith({'value': what.isEmpty ? 'the trip'.tr : what}),
      !approved ? TripStepState.upcoming : (allBooked ? TripStepState.done : TripStepState.current),
      allBooked ? _lastBooking : (approved ? 'Usually within 1 working day'.tr : null),
    ));
    steps.add(TripStep(
      'Tickets ready to download'.tr,
      allIssued ? TripStepState.done : (allBooked ? TripStepState.current : TripStepState.upcoming),
      allIssued ? 'Open them below'.tr : (allBooked ? 'Confirm each booking so HR can issue it'.tr : null),
    ));
    return steps;
  }
}
