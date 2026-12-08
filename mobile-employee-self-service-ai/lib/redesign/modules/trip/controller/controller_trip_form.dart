import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/controller/controller_approver.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_dinas.dart';

/// Form Business trip (canvas TripV2Main → TripV2Transport → TripV2Hotel → TripV2Review), urutan field dari tim.
/// Aturan tim: untuk siapa trip ini dipilih dulu ([tripFor]). Myself dan Employee (atasan pemohon) membawa tepat
/// satu karyawan; Guest membawa satu atau lebih tamu (mis. keluarga), tanpa karyawan. Dikirim ke POST /dinas_request.
class ControllerTripForm extends GetxController {
  ControllerTripForm(this.tripFor);

  final TripFor tripFor;
  final api = ServiceDinas();

  // ---------- Data dari server ----------
  final loading = true.obs;
  final loadFailed = false.obs;
  DinasTypes types = const DinasTypes();
  final companies = <DinasOption>[];
  final employees = <DinasEmployee>[];
  final _hotels = <String, List<DinasOption>>{};
  final _locations = <String, List<DinasLocation>>{};
  final _operators = <String, List<DinasOption>>{};

  final step = 0.obs;
  final requestDate = dateOnly(DateTime.now());

  final guestCompany = Rxn<DinasOption>();
  final employee = Rxn<DinasEmployee>();

  /// Pengguna sendiri punya golden ticket (Myself dan Guest).
  final selfGolden = false.obs;
  final purpose = TextEditingController();
  final description = TextEditingController();
  final scope = TripScope.domestic.obs;

  /// Domestic: National (antar provinsi, kota daftar National) atau Regional (kota/kabupaten di [province]).
  final area = TripDomesticArea.national.obs;
  final province = Rxn<DinasProvince>();
  final provinceError = RxnString();
  final transportType = Rxn<DinasTransportType>();
  final requestType = TripRequestType.both.obs;
  final routeType = TripRouteType.round.obs;
  final estimatedReturn = Rxn<DateTime>();
  final destinations = <TripDestination>[TripDestination()].obs;
  final guests = <TripGuest>[].obs;
  final tickets = <TripTicket>[].obs;
  final stays = <TripStay>[].obs;

  /// Employee / Myself: paspor karyawan yang berangkat. Paspor tamu ada di [TripGuest].
  final employeePassport = TripPassport();

  final purposeError = RxnString();
  final estimateError = RxnString();
  final whoError = RxnString();

  @override
  void onInit() {
    ControllerApprover.to.load();
    purpose.addListener(() {
      if (purpose.text.trim().isNotEmpty) purposeError.value = null;
    });
    // Server menolak trip Domestic yang punya tujuan di luar Indonesia, dan aplikasi tidak tahu negara tiap kota
    // (kota impor tanpa negara). Jadi pindah ke Domestic mengosongkan kota From / To agar dipilih lagi dari daftar Domestic.
    ever(scope, (s) {
      if (s != TripScope.domestic) return;
      for (final d in destinations) {
        d.from = null;
        d.to = null;
        d.error = null;
      }
      destinations.refresh();
    });
    load();
    super.onInit();
  }

  /// Master trip, kota, serta daftar karyawan (Employee) atau perusahaan (Guest).
  Future<void> load() async {
    loading.value = true;
    loadFailed.value = false;
    final r = await Future.wait([
      api.types(),
      if (isGuest) api.companies(),
      if (isEmployee) api.employees(),
    ]);
    final t = r[0] as DinasTypes?;
    final extra = r.length > 1 ? r[1] : const [];
    if (t == null || extra == null) {
      loadFailed.value = true;
      loading.value = false;
      return;
    }
    types = t;
    if (isGuest) {
      companies
        ..clear()
        ..addAll(extra as List<DinasOption>);
    }
    if (isEmployee) {
      employees
        ..clear()
        ..addAll(DinasEmployee.others(extra as List<DinasEmployee>, Session.user?.nik));
    }
    transportType.value ??= types.transportTypes.firstWhereOrNull((x) => x.kode == 'AIRPLANE') ?? types.transportTypes.firstOrNull;
    loading.value = false;
    if (!isEmployee) _loadSelfGolden();
  }

  /// Hanya pratinjau, jadi kegagalan tidak menahan form.
  Future<void> _loadSelfGolden() async {
    final list = await api.employees();
    selfGolden.value = list?.firstWhereOrNull((x) => x.nik == Session.user?.nik)?.goldenTicket ?? false;
  }

  bool get isGuest => tripFor == TripFor.guest;
  bool get isEmployee => tripFor == TripFor.employee;

  TripPerson get self {
    final u = Session.user;
    return TripPerson(nik: u?.nik ?? '', name: (u?.nama ?? '').trim().isEmpty ? 'You'.tr : u!.nama!.trim(), isSelf: true);
  }

  /// Myself: diri sendiri. Employee: karyawan yang dipilih. Guest: yang mengajukan (tidak ikut berangkat).
  TripPerson get traveller {
    final e = employee.value;
    return e == null ? self : TripPerson(nik: e.nik, name: e.nama);
  }

  /// Golden ticket milik orang yang berangkat atau sponsor, bukan pembuat trip. Pratinjau saja:
  /// status sebenarnya dari server sesudah submit.
  bool get skipsApproval => isEmployee ? (employee.value?.goldenTicket ?? false) : selfGolden.value;

  /// Employee: server menentukan atasannya sesudah submit. Selain itu atasan orang yang membuat trip ini, juga untuk trip tamu.
  String get approver => skipsApproval ? 'No approval needed'.tr : (isEmployee ? 'Their superior'.tr : ControllerApprover.to.leader);

  /// Myself: dari profil karyawan. Employee: kosong, server mengisi perusahaan karyawan. Guest: dipilih (semua perusahaan grup).
  String get company => isGuest ? (guestCompany.value?.nama ?? '') : (isEmployee ? '' : (Session.user?.namaPerusahaan ?? '-'));

  /// Nama semua penumpang: satu karyawan, atau semua tamu.
  List<String> get passengerNames => isGuest ? [for (final g in guests) g.name] : [traveller.name];

  /// NIK karyawan yang menentukan level hotel: karyawan yang berangkat, atau pemohon pada trip tamu.
  String get hotelNik => traveller.nik;

  List<String> get steps => ['Main', if (requestType.value.hasTransport) 'Transport', if (requestType.value.hasHotel) 'Hotel', 'Summary'];
  String get stepName => steps[step.value.clamp(0, steps.length - 1)];

  bool get isInternational => scope.value == TripScope.international;

  /// Area untuk pemilih kota: null pada trip International.
  TripDomesticArea? get cityArea => isInternational ? null : area.value;

  bool get isRegional => cityArea == TripDomesticArea.regional;

  /// Ganti National / Regional atau provinsi: daftar kotanya berbeda, jadi kota From / To dipilih lagi.
  void setArea(TripDomesticArea value) {
    if (area.value == value) return;
    area.value = value;
    provinceError.value = null;
    _clearCities();
  }

  void setProvince(DinasProvince value) {
    provinceError.value = null;
    if (province.value?.kode == value.kode) return;
    province.value = value;
    _clearCities();
  }

  void _clearCities() {
    for (final d in destinations) {
      d.from = null;
      d.to = null;
      d.error = null;
    }
    destinations.refresh();
  }

  /// Paspor hanya diminta di trip internasional, untuk orang yang ada di tiket pesawat.
  /// Trip hotel saja atau tanpa penerbangan tidak memintanya.
  List<(String, TripPassport)> get passports {
    if (!isInternational || !requestType.value.hasTransport) return const [];
    final flying = {
      for (final t in tickets)
        if (t.type.kode == 'AIRPLANE') ...t.passengers,
    };
    if (isGuest) {
      return [
        for (final g in guests)
          if (flying.contains(g.name)) (g.name, g.passport),
      ];
    }
    return [
      if (flying.contains(traveller.name)) (traveller.name, employeePassport),
    ];
  }

  /// Dipakai di Summary dan popup kirim.
  String get approvalText {
    final books = requestType.value != TripRequestType.none;
    if (skipsApproval) return books ? 'No approval needed. Office Management books next.'.tr : 'No approval needed. There is nothing to book.'.tr;
    return books ? '@approver approves first, then Office Management books.'.trWith({'approver': approver}) : '@approver approves this trip. There is nothing to book.'.trWith({'approver': approver});
  }

  // ---------- Lompat ke kolom yang salah ----------
  final _fieldKeys = <Object, GlobalKey>{};
  GlobalKey fieldKey(Object field) => _fieldKeys.putIfAbsent(field, GlobalKey.new);

  void _jumpTo(Object? field) {
    if (field == null) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final context = _fieldKeys[field]?.currentContext;
      if (context != null && context.mounted) Scrollable.ensureVisible(context, alignment: 0.15, duration: const Duration(milliseconds: 250));
    });
  }

  // ---------- Daftar dari server (di-cache per form) ----------
  Future<List<DinasOption>> hotelsIn(String cityCode) async => _hotels[cityCode] ??= await api.hotels(cityCode, nik: hotelNik) ?? [];

  Future<List<DinasLocation>> locationsIn(String cityCode, String locationType) async =>
      _locations['$cityCode|$locationType'] ??= await api.locations(cityCode, locationType: locationType) ?? [];

  Future<List<DinasOption>> operatorsFor(String transportType) async => _operators[transportType] ??= await api.operators(transportType) ?? [];

  // ---------- Main ----------
  /// Tanggal pulang (round trip) atau tanggal selesai tujuan (multi trip, kecuali tujuan terakhir).
  /// Multi trip: tujuan berikutnya yang berangkat sebelum tanggal ini dikosongkan supaya dipilih lagi.
  void setBack(TripDestination d, DateTime day) {
    d
      ..back = day
      ..error = null;
    if (isMulti) _clearLaterDeparts(d, day);
    destinations.refresh();
  }

  void _clearLaterDeparts(TripDestination d, DateTime day) {
    for (final x in destinations.skip(destinations.indexOf(d) + 1)) {
      if (x.depart != null && x.depart!.isBefore(day)) {
        x
          ..depart = null
          ..back = null;
      }
      if (x.back != null && x.back!.isBefore(day)) x.back = null;
    }
  }

  /// Multi trip: tujuan ini punya End date, kecuali yang kembali ke kota asal (perjalanan pulang).
  bool hasEndDate(TripDestination d) => isMulti && (d.to == null || d.to!.kode != destinations.first.from?.kode);

  /// Tanggal berangkat tujuan. Tanggal lain yang jadi tidak mungkin dikosongkan supaya dipilih lagi:
  /// tanggal pulang sebelum berangkat, tujuan berikutnya yang berangkat lebih awal, dan perkiraan pulang yang terlalu awal.
  void setDepart(TripDestination d, DateTime day) {
    d
      ..depart = day
      ..error = null;
    if (d.back != null && d.back!.isBefore(day)) d.back = null;
    _clearLaterDeparts(d, day);
    final lastDepart = destinations.last.depart ?? day;
    if (estimatedReturn.value != null && estimatedReturn.value!.isBefore(lastDepart)) estimatedReturn.value = null;
    destinations.refresh();
  }

  /// Tanggal paling awal untuk tujuan ini (multi trip): End date tujuan sebelumnya, atau tanggal berangkatnya bila End date belum diisi.
  DateTime? earliestDepart(TripDestination d) {
    final i = destinations.indexOf(d);
    for (var n = i - 1; n >= 0; n--) {
      final prev = destinations[n];
      if (prev.back != null && hasEndDate(prev)) return prev.back;
      if (prev.depart != null) return prev.depart;
    }
    return null;
  }

  /// Tanggal berangkat dan pulang tiket utama: mengikuti tujuannya sampai pemohon menggantinya.
  DateTime? ticketDate(TripTicket t) => t.isExtra ? t.date : (t.date ?? destinations[tickets.indexOf(t)].depart);
  DateTime? ticketBackDate(TripTicket t) => t.isExtra ? t.backDate : (t.backDate ?? destinations[tickets.indexOf(t)].back);

  void setTicketDate(TripTicket t, DateTime day) {
    t
      ..date = day
      ..error = null;
    if (t.backDate != null && t.backDate!.isBefore(day)) t.backDate = null;
    tickets.refresh();
  }

  void setTicketBackDate(TripTicket t, DateTime day) {
    t
      ..backDate = day
      ..error = null;
    tickets.refresh();
  }

  void setRouteType(TripRouteType t) {
    routeType.value = t;
    if (t != TripRouteType.multi && destinations.length > 1) destinations.removeRange(1, destinations.length);
    if (t != TripRouteType.round) destinations.first.back = null;
    if (t != TripRouteType.single) estimatedReturn.value = null;
    estimateError.value = null;
    _clearDestinationErrors();
  }

  void addDestination() {
    destinations.add(TripDestination(from: destinations.last.to));
    _clearDestinationErrors();
  }

  void removeDestination(int i) {
    if (destinations.length > 1) destinations.removeAt(i);
    _clearDestinationErrors();
  }

  void _clearDestinationErrors() {
    for (final d in destinations) {
      d.error = null;
    }
    destinations.refresh();
  }

  // ---------- Karyawan (hanya trip Employee) ----------
  /// Level hotel mengikuti karyawan yang berangkat, jadi daftar dan pilihan hotel partner harus diulang.
  void setEmployee(DinasEmployee e) {
    employee.value = e;
    whoError.value = null;
    _hotels.clear();
    for (final s in stays) {
      s.hotel = null;
    }
    _syncPassengers();
  }

  /// Sesudah submit ditolak: akses bisa saja dicabut admin. Yang tidak lagi boleh dipilih dilepas,
  /// supaya pengguna memilih lagi. Tidak pernah beralih menjadi trip untuk diri sendiri.
  Future<void> refreshEmployees() async {
    final list = await api.employees();
    if (list == null) return;
    applyEmployees(DinasEmployee.others(list, Session.user?.nik));
  }

  void applyEmployees(List<DinasEmployee> list) {
    employees
      ..clear()
      ..addAll(list);
    final picked = employee.value;
    if (picked != null && list.every((x) => x.nik != picked.nik)) {
      employee.value = null;
      whoError.value = 'You can no longer request a trip for @nama. Pick someone else.'.trWith({'nama': picked.nama});
    }
  }

  // ---------- Tamu (hanya trip Guest) ----------
  void saveGuest(TripGuest g, {TripGuest? replacing}) {
    if (!isGuest) return;
    whoError.value = null;
    if (replacing != null) {
      final old = replacing.name;
      final i = guests.indexOf(replacing);
      if (i >= 0) guests[i] = g;
      for (final t in allTickets) {
        if (t.passengers.remove(old)) t.passengers.add(g.name);
      }
      for (final s in stays) {
        if (s.guests.remove(old)) s.guests.add(g.name);
      }
    } else {
      guests.add(g);
      for (final t in allTickets) {
        t.passengers.add(g.name);
      }
    }
    _syncPassengers();
  }

  void removeGuest(TripGuest g) {
    guests.remove(g);
    _syncPassengers();
  }

  /// Nama tamu dipakai untuk menandai penumpang di tiket dan hotel, jadi tidak boleh kembar.
  bool nameTaken(String name, {TripGuest? except}) => guests.any((g) => g != except && g.name.trim().toLowerCase() == name.trim().toLowerCase());

  /// Penumpang yang tidak ada lagi dibuang. Employee / Myself: satu-satunya karyawan selalu ikut.
  void _syncPassengers() {
    final names = passengerNames;
    for (final t in allTickets) {
      t.passengers.removeWhere((n) => !names.contains(n));
      if (!isGuest || t.passengers.isEmpty) t.passengers.addAll(names);
    }
    for (final s in stays) {
      s.guests.removeWhere((n) => !names.contains(n));
      if (!isGuest || s.guests.isEmpty) s.guests.addAll(names);
    }
    tickets.refresh();
    stays.refresh();
  }

  void togglePassenger(TripTicket t, String name) {
    t.passengers.contains(name) ? t.passengers.remove(name) : t.passengers.add(name);
    t.error = null;
    tickets.refresh();
  }

  void toggleStayGuest(TripStay s, String name) {
    s.guests.contains(name) ? s.guests.remove(name) : s.guests.add(name);
    s.error = null;
    stays.refresh();
  }

  // ---------- Transport ----------
  /// Tiket utama tiap tujuan beserta transport tambahannya.
  List<TripTicket> get allTickets => [
        for (final t in tickets) ...[t, ...t.extras],
      ];

  /// Transport tambahan boleh jenis apa saja kecuali pesawat: satu tujuan paling banyak satu penerbangan.
  List<DinasTransportType> get extraTransportTypes => types.transportTypes.where((x) => x.kode != 'AIRPLANE').toList();

  void addExtra(TripTicket t) {
    final type = extraTransportTypes.firstOrNull;
    if (type == null) {
      CustomToast.error('No other type of transport is set up'.tr);
      return;
    }
    t.extras.add(TripTicket(type: type, isExtra: true, date: destinations[tickets.indexOf(t)].depart)..passengers.addAll(passengerNames));
    tickets.refresh();
  }

  void removeExtra(TripTicket t, TripTicket extra) {
    t.extras.remove(extra);
    tickets.refresh();
  }

  /// Satu tiket per tujuan, jenis transport dari form utama (bisa diganti per tujuan).
  void _prepareTickets() {
    while (tickets.length > destinations.length) {
      tickets.removeLast();
    }
    while (tickets.length < destinations.length) {
      tickets.add(TripTicket(type: transportType.value!)..passengers.addAll(passengerNames));
    }
    // Lokasi harus ada di kota leg itu; buang yang kotanya sudah diganti.
    for (final (i, t) in tickets.indexed) {
      final d = destinations[i];
      // Tanggal tiket yang diganti sendiri harus tetap di dalam rentang tujuannya; di luar itu kembali mengikuti tujuan.
      final end = windowEnd(i);
      if (t.date != null && (d.depart == null || t.date!.isBefore(d.depart!) || (end != null && t.date!.isAfter(end)))) t.date = null;
      if (t.backDate != null && (d.back == null || t.backDate!.isAfter(d.back!) || t.backDate!.isBefore(t.date ?? d.depart ?? t.backDate!))) t.backDate = null;
      // Stasiun / pelabuhan boleh dari kota lain (dipilih lewat daftar kota); api yang memeriksa saat simpan.
      if (!t.type.pickByCity && t.fromCity != d.from?.kode) t.fromLocation = null;
      if (!t.type.pickByCity && t.toCity != d.to?.kode) t.toLocation = null;
    }
    _syncPassengers();
  }

  void setTicketType(TripTicket t, DinasTransportType type) {
    t.error = null;
    if (t.type.kode != type.kode) {
      t.type = type;
      clearOperator(t);
      t
        ..clearLocation(from: true)
        ..clearLocation(from: false);
      if (!type.isIntercity) t.backTime = null;
      if (t.isExtra) {
        t
          ..roundTrip = false
          ..backDate = null
          ..backTime = null;
      }
    }
    tickets.refresh();
  }

  /// Bus tambahan: pilih sekali jalan atau pulang-pergi. Sekali jalan menghapus tanggal dan jam pulang.
  void setRoundTrip(TripTicket t, bool round) {
    t
      ..roundTrip = round
      ..error = null;
    if (!round) {
      t
        ..backDate = null
        ..backTime = null;
    }
    tickets.refresh();
  }

  void clearOperator(TripTicket t) {
    t
      ..operator = null
      ..isOtherOperator = false
      ..otherOperatorError = null
      ..otherOperator.clear();
  }

  /// Teks Other yang sudah ada di daftar ditolak, supaya master tidak terisi nama kembar.
  void checkOtherOperator(TripTicket t) {
    final error = operatorExists(t.otherOperatorText, _operators[t.type.kode] ?? const []) ? operatorExistsMessage(t.type) : null;
    if (error == t.otherOperatorError) return;
    t.otherOperatorError = error;
    tickets.refresh();
  }

  /// Tiket pulang hanya untuk tiket utama round trip jenis antar-kota (taksi / sewa mobil tidak punya jam pulang).
  bool hasReturn(TripTicket t) => !t.isExtra && routeType.value == TripRouteType.round && t.type.isIntercity;

  // ---------- Hotel ----------
  bool get isMulti => routeType.value == TripRouteType.multi;

  /// Multi trip: tujuan yang boleh punya hotel. Yang kembali ke kota asal tidak boleh, dan harus ada malam di kota itu.
  List<TripDestination> get hotelLegs {
    final home = destinations.first.from?.kode;
    return [
      for (final (i, d) in destinations.indexed)
        if (d.to != null && d.to!.kode != home && d.depart != null && (windowEnd(i)?.isAfter(d.depart!) ?? false)) d,
    ];
  }

  DinasOption? cityOf(TripStay s) => isMulti ? s.leg?.to : destinations.first.to;

  /// Rentang tanggal yang boleh dipakai hotel ini.
  DateTime? stayStart(TripStay s) => isMulti ? s.leg?.depart : start;
  DateTime? stayEnd(TripStay s) => !isMulti ? effectiveEnd : (s.leg == null ? null : windowEnd(destinations.indexOf(s.leg!)));

  /// Hotel mengikuti rute terbaru setiap kali langkah Hotel dibuka.
  void prepareStays() {
    if (stays.isEmpty) addStay();
    final legs = hotelLegs;
    for (final s in stays) {
      s.error = null;
      if (!isMulti) {
        s.leg = null;
      } else if (s.leg == null || !legs.contains(s.leg)) {
        s
          ..leg = null
          ..checkIn = null
          ..checkOut = null
          ..hotel = null
          ..autoDates = true;
        continue;
      }
      final from = stayStart(s);
      final to = stayEnd(s);
      final outside = s.checkIn == null || s.checkOut == null || (from != null && s.checkIn!.isBefore(from)) || (to != null && s.checkOut!.isAfter(to));
      if (s.autoDates || outside) {
        s
          ..checkIn = from
          ..checkOut = to
          ..autoDates = true;
      }
      if (s.partner && s.hotel != null && s.hotelCity != cityOf(s)?.kode) s.hotel = null;
    }
    _syncPassengers();
  }

  /// Multi trip: pilih dulu trip mana, baru isi hotelnya.
  void pickStayLeg(TripStay s, TripDestination leg) {
    final earlier = stays.where((o) => o != s && o.leg == leg && o.checkOut != null).lastOrNull;
    s
      ..leg = leg
      ..hotel = null
      ..error = null
      ..checkIn = earlier?.checkOut ?? leg.depart
      ..checkOut = windowEnd(destinations.indexOf(leg))
      ..autoDates = earlier == null;
    stays.refresh();
  }

  /// Tanggal terakhir yang boleh dipakai baris di leg itu: keberangkatan leg berikutnya, atau akhir trip.
  DateTime? windowEnd(int legIndex) {
    final next = legIndex + 1 < destinations.length ? destinations[legIndex + 1].depart : null;
    return next ?? effectiveEnd;
  }

  /// Mulai trip (start_date) tidak diisi sendiri: keberangkatan tujuan pertama.
  DateTime? get start => destinations.first.depart;

  /// Akhir trip (end_date) tidak diisi sendiri; diambil dari rute:
  /// round = tanggal pulang, single = perkiraan tanggal pulang, multi = keberangkatan tujuan terakhir (kembali ke kota asal).
  DateTime? get effectiveEnd => switch (routeType.value) {
        TripRouteType.round => destinations.first.back,
        TripRouteType.single => estimatedReturn.value,
        TripRouteType.multi => destinations.last.depart,
      };

  void addStay() {
    final stay = TripStay()..guests.addAll(passengerNames);
    if (!isMulti) {
      final prev = stays.isEmpty ? null : stays.last;
      stay
        ..checkIn = prev?.checkOut ?? start
        ..checkOut = effectiveEnd
        ..autoDates = prev == null;
    }
    stays.add(stay);
  }

  void removeStay(int i) {
    if (stays.length > 1) stays.removeAt(i);
  }

  // ---------- Langkah ----------
  bool _validateMain() {
    final intl = isInternational;
    whoError.value = switch (tripFor) {
      TripFor.employee when employee.value == null => 'Pick the employee'.tr,
      TripFor.guest when guests.isEmpty => 'Add at least one guest'.tr,
      TripFor.guest when guestCompany.value == null => 'Pick the company that pays for this trip'.tr,
      _ => null,
    };
    purposeError.value = purpose.text.trim().isEmpty ? 'Enter the purpose'.tr : null;
    final lastDepart = destinations.last.depart;
    estimateError.value = routeType.value != TripRouteType.single
        ? null
        : estimatedReturn.value == null
            ? 'Pick an estimated return date'.tr
            : lastDepart != null && estimatedReturn.value!.isBefore(lastDepart)
                ? 'The estimated return must not be before the departure'.tr
                : null;
    provinceError.value = isRegional && province.value == null ? 'Pick the province'.tr : null;
    var ok = whoError.value == null && purposeError.value == null && estimateError.value == null && provinceError.value == null;
    final round = routeType.value == TripRouteType.round;
    for (final (i, d) in destinations.indexed) {
      d.error = null;
      if (d.from == null || d.to == null || d.depart == null) {
        d.error = 'Fill in from, to and departure date'.tr;
      } else if (d.from!.kode == d.to!.kode) {
        d.error = 'From and to must be different cities'.tr;
      } else if (i > 0 && d.from!.kode != destinations[i - 1].to?.kode) {
        d.error = 'This destination must start where the previous one ends (@value)'.trWith({'value': destinations[i - 1].to?.nama ?? '-'});
      } else if (i > 0 && destinations[i - 1].depart != null && d.depart!.isBefore(destinations[i - 1].depart!)) {
        d.error = 'Departure must not be before the previous destination'.tr;
      } else if (i > 0 && destinations[i - 1].back != null && hasEndDate(destinations[i - 1]) && d.depart!.isBefore(destinations[i - 1].back!)) {
        d.error = 'The start date must not be before the end date of the previous destination'.tr;
      } else if (round && d.back == null) {
        d.error = 'Pick the return date'.tr;
      } else if (round && d.back!.isBefore(d.depart!)) {
        d.error = 'The return date must not be before the departure'.tr;
      } else if (hasEndDate(d) && d.back == null) {
        d.error = 'Pick the end date'.tr;
      } else if (hasEndDate(d) && d.back!.isBefore(d.depart!)) {
        d.error = 'The end date must not be before the start date'.tr;
      }
      ok &= d.error == null;
    }
    if (routeType.value == TripRouteType.multi) {
      final route = types.route();
      final minLegs = route?.minLegs ?? 2;
      if (destinations.length < minLegs) {
        destinations.last.error = 'A multi trip needs at least @minLegs destinations'.trWith({'minLegs': '$minLegs'});
        ok = false;
      } else if ((route?.mustReturnToOrigin ?? true) && destinations.last.to?.kode != destinations.first.from?.kode && destinations.last.error == null) {
        destinations.last.error = 'A multi trip must end back at @value'.trWith({'value': destinations.first.from?.nama ?? 'the origin city'.tr});
        ok = false;
      }
    }
    if (isGuest && guests.map((g) => g.name.trim().toLowerCase()).toSet().length != guests.length) {
      whoError.value = 'Two guests have the same name. Add the family name or a middle initial.'.tr;
      ok = false;
    }
    if (ok && isMulti && requestType.value.hasHotel && hotelLegs.isEmpty) {
      destinations.last.error = 'No nights away for a hotel. Change the dates or turn off Include hotel.'.tr;
      ok = false;
    }
    // The server needs a request type with no ticket and no hotel before this trip can be sent.
    if (ok && requestType.value == TripRequestType.none && _requestTypeCode() == null) {
      destinations.refresh();
      CustomToast.error('A trip without transport or a hotel is not available yet'.tr);
      return false;
    }
    if (types.trip(international: intl) == null || types.route(round: round, single: routeType.value == TripRouteType.single) == null || _requestTypeCode() == null) {
      CustomToast.error('This trip type is not available right now'.tr);
      ok = false;
    }
    destinations.refresh();
    if (!ok) {
      CustomToast.error(whoError.value ?? 'Check the highlighted fields'.tr);
      _jumpTo(whoError.value != null
          ? 'who'
          : (purposeError.value != null
              ? 'purpose'
              : (provinceError.value != null ? 'province' : (destinations.firstWhereOrNull((d) => d.error != null) ?? (estimateError.value != null ? 'estimate' : null)))));
    }
    return ok;
  }

  bool _validateTransport() {
    var ok = true;
    for (final t in allTickets) {
      t.error = null;
      checkOtherOperator(t);
      final legIndex = tickets.indexWhere((x) => x == t || x.extras.contains(t));
      final first = legIndex < destinations.length ? destinations[legIndex].depart : null;
      final last = legIndex < destinations.length ? windowEnd(legIndex) : null;
      // Sewa mobil utama: tanggal ambil mengikuti tanggal berangkat tujuan. Tiket lain: tanggal tiketnya sendiri.
      final pickupDay = t.isExtra ? t.date : (t.isRental ? first : (t.date ?? first));
      if (t.isRental && !t.hasPlaces) {
        t.error = t.returnAtPickup ? 'Fill in the pickup location'.tr : 'Fill in the pickup and dropoff locations'.tr;
      } else if (!t.hasPlaces) {
        t.error = t.usesLocations ? 'Pick the @placeWord to leave from and to arrive at'.trWith({'placeWord': t.type.placeWord}) : 'Fill in from, to and departure time'.tr;
      } else if (t.isExtra && t.date == null) {
        t.error = 'Pick the date'.tr;
      } else if (t.isExtra && first != null && last != null && (t.date!.isBefore(first) || t.date!.isAfter(last))) {
        t.error = 'Pick a date from @value to @value2'.trWith({'value': DateFormat('d MMM').format(first), 'value2': DateFormat('d MMM').format(last)});
      } else if (t.departTime == null) {
        t.error = t.isRental ? 'Pick the pickup time'.tr : 'Fill in from, to and departure time'.tr;
      } else if (t.isRental && (t.dropDate == null || t.dropTime == null)) {
        t.error = 'Pick the dropoff date and time'.tr;
      } else if (t.isRental && last != null && t.dropDate!.isAfter(last)) {
        t.error = 'Pick a dropoff date up to @value'.trWith({'value': DateFormat('d MMM').format(last)});
      } else if (t.isRental && pickupDay != null && !_at(t.dropDate!, t.dropTime!).isAfter(_at(pickupDay, t.departTime!))) {
        t.error = 'The dropoff must be after the pickup'.tr;
      } else if (t.isRoundExtra && (t.backDate == null || t.backTime == null)) {
        t.error = 'Pick the return date and time'.tr;
      } else if (t.isRoundExtra && last != null && t.backDate!.isAfter(last)) {
        t.error = 'Pick a return date up to @value'.trWith({'value': DateFormat('d MMM').format(last)});
      } else if (t.isRoundExtra && pickupDay != null && !_at(t.backDate!, t.backTime!).isAfter(_at(pickupDay, t.departTime!))) {
        t.error = 'The return must be after the departure'.tr;
      } else if (hasReturn(t) && t.backTime == null) {
        t.error = 'Pick the return time'.tr;
      } else if (t.passengers.isEmpty) {
        t.error = 'Pick at least one passenger'.tr;
      }
      ok &= t.error == null && t.otherOperatorError == null;
    }
    // Tiket pulang harus lebih lambat dari tiket pergi bila di hari yang sama.
    for (final (i, t) in tickets.indexed) {
      final d = destinations[i];
      final go = t.date ?? d.depart, back = t.backDate ?? d.back;
      if (t.error == null && hasReturn(t) && go != null && back != null && t.departTime != null && t.backTime != null && go == back) {
        if (_minutes(t.backTime!) <= _minutes(t.departTime!)) {
          t.error = 'The return time must be after the departure time'.tr;
          ok = false;
        }
      }
    }
    // Satu orang tidak bisa berada di dua tiket sekaligus: di hari yang sama, tiket berikutnya berangkat lebih lambat.
    for (final (i, t) in tickets.indexed) {
      if (i == 0 || i >= destinations.length || t.error != null || t.departTime == null) continue;
      final prev = tickets[i - 1], d = destinations[i], pd = destinations[i - 1];
      final day = t.date ?? d.depart, prevDay = prev.date ?? pd.depart;
      if (prev.departTime == null || day == null || day != prevDay || !t.passengers.any(prev.passengers.contains)) continue;
      if (_minutes(t.departTime!) <= _minutes(prev.departTime!)) {
        t.error = 'This must depart after the @value ticket on the same day'.trWith({'value': pd.from?.nama ?? 'previous'.tr});
        ok = false;
      }
    }
    TripPassport? badPassport;
    for (final (_, p) in passports) {
      p.numberError = p.number.text.trim().isEmpty ? 'Enter the passport number'.tr : null;
      final end = effectiveEnd;
      p.expiryError = p.expiry == null ? 'Pick the expiry date'.tr : (end != null && p.expiry!.isBefore(end) ? 'This passport expires before the trip ends'.tr : null);
      if (p.numberError != null || p.expiryError != null) badPassport ??= p;
    }
    tickets.refresh();
    if (!ok || badPassport != null) {
      CustomToast.error(badPassport != null ? 'Check the passport details'.tr : 'Check the highlighted tickets'.tr);
      _jumpTo(badPassport ?? allTickets.firstWhereOrNull((t) => t.error != null || t.otherOperatorError != null));
      return false;
    }
    return true;
  }

  int _minutes(TimeOfDay t) => t.hour * 60 + t.minute;
  DateTime _at(DateTime day, TimeOfDay t) => DateTime(day.year, day.month, day.day, t.hour, t.minute);

  bool _validateHotel() {
    var ok = true;
    for (final (i, s) in stays.indexed) {
      s.error = null;
      // Hotel partner harus ada di kota tujuan hotel ini.
      if (s.partner && s.hotel != null && s.hotelCity != cityOf(s)?.kode) s.hotel = null;
      // Satu orang tidak menginap di dua hotel pada malam yang sama.
      final clash = stays.take(i).toList().indexWhere((o) =>
          o.checkIn != null && o.checkOut != null && s.checkIn != null && s.checkOut != null && s.checkIn!.isBefore(o.checkOut!) && o.checkIn!.isBefore(s.checkOut!));
      final limit = stayEnd(s);
      if (isMulti && s.leg == null) {
        s.error = 'Pick the trip for this hotel'.tr;
      } else if (s.hotelName.isEmpty || s.hotelName == '-') {
        s.error = s.partner ? 'Pick the hotel (the city may have changed)'.tr : 'Type the hotel name'.tr;
      } else if (s.checkIn == null || s.checkOut == null || !s.checkOut!.isAfter(s.checkIn!)) {
        s.error = 'Check-out must be after check-in'.tr;
      } else if (limit != null && s.checkOut!.isAfter(limit)) {
        s.error = 'This stay must end by @value, when the next part of the trip starts'.trWith({'value': DateFormat('d MMM').format(limit)});
      } else if (clash >= 0) {
        s.error = 'These nights overlap with hotel @value'.trWith({'value': '${clash + 1}'});
      } else if (s.guests.isEmpty) {
        s.error = 'Pick at least one guest'.tr;
      }
      ok &= s.error == null;
    }
    stays.refresh();
    if (!ok) {
      CustomToast.error('Check the highlighted hotels'.tr);
      _jumpTo(stays.firstWhereOrNull((s) => s.error != null));
    }
    return ok;
  }

  Future<void> next() async {
    final ok = switch (stepName) {
      'Main' => _validateMain(),
      'Transport' => _validateTransport(),
      'Hotel' => _validateHotel(),
      _ => true,
    };
    if (!ok) return;
    if (stepName == 'Main' && !await _nationalLeavesProvince()) return;
    final upcoming = steps[(step.value + 1).clamp(0, steps.length - 1)];
    if (upcoming == 'Transport') _prepareTickets();
    if (upcoming == 'Hotel') prepareStays();
    step.value++;
  }

  /// National berarti antar provinsi. Bila semua kota satu provinsi, tawarkan Regional (server menolaknya sebagai National).
  /// "Use Regional" memindah trip ke Regional provinsi itu dengan kota yang sama; pengguna mengecek lalu menekan Next lagi.
  Future<bool> _nationalLeavesProvince() async {
    if (cityArea != TripDomesticArea.national) return true;
    final cities = [for (final d in destinations) ...[d.from, d.to]].whereType<DinasOption>().toList();
    final provinces = cities.map((x) => x.provinceCode).toSet();
    if (cities.isEmpty || provinces.length != 1 || (provinces.first ?? '').isEmpty) return true;
    final name = cities.first.provinceName ?? provinces.first!;
    final useRegional = await ConfirmDialog.show(
      title: 'All cities are in @province'.trWith({'province': name}),
      message: 'A trip inside one province is a Regional trip.'.tr,
      confirmText: 'Use Regional'.tr,
      cancelText: 'Change city'.tr,
      type: ConfirmType.warning,
      icon: Icons.map_outlined,
    );
    if (useRegional) {
      area.value = TripDomesticArea.regional;
      province.value = DinasProvince(kode: provinces.first!, nama: name);
      provinceError.value = null;
    }
    return false;
  }

  void back() {
    if (step.value > 0) step.value--;
  }

  /// "Include transport" / "Include hotel". Both may be off: nothing is booked.
  void setInclude({bool? transport, bool? hotel}) {
    final t = transport ?? requestType.value.hasTransport;
    final h = hotel ?? requestType.value.hasHotel;
    requestType.value = t && h ? TripRequestType.both : (t ? TripRequestType.transport : (h ? TripRequestType.hotel : TripRequestType.none));
  }

  /// Type of transport at the top of the Transport step: used for every ticket.
  void setTransportTypeAll(DinasTransportType type) {
    transportType.value = type;
    for (final t in tickets) {
      setTicketType(t, type);
    }
  }

  void goTo(String name) {
    final i = steps.indexOf(name);
    if (i >= 0) step.value = i;
  }

  // ---------- Kirim ----------
  String? _requestTypeCode() => types.request(ticket: requestType.value.hasTransport, hotel: requestType.value.hasHotel)?.kode;

  static final _date = DateFormat('yyyy-MM-dd');
  String _d(DateTime d) => _date.format(d);
  String _dt(DateTime d, TimeOfDay t) => '${_d(d)} ${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}:00';

  /// Kode penumpang di body: "employee" atau "guest_n" (urutan tamu).
  Map<String, String> get _refs => isGuest ? {for (final (i, g) in guests.indexed) g.name: 'guest_${i + 1}'} : {traveller.name: 'employee'};

  Map<String, dynamic> _transportBody(TripTicket t, TripDestination d, Map<String, String> refs) => {
        'kode_transport_type': t.type.kode,
        if (t.operator != null) 'kode_operator_requested': t.operator!.kode,
        if (t.otherOperatorText.isNotEmpty) 'operator_requested_text': t.otherOperatorText,
        if (t.isExtra) 'is_extra': 1,
        // Lokasi tidak wajib: kode lokasi bila dipilih, teks "Other" bila diketik, atau kosong (OM yang menentukan saat booking).
        if (t.usesLocations) ...{
          if (t.fromLocation != null) 'origin_location': t.fromLocation!.kode else if (t.fromOtherText.isNotEmpty) 'origin_text': t.fromOtherText,
          if (t.toLocation != null) 'destination_location': t.toLocation!.kode else if (t.toOtherText.isNotEmpty) 'destination_text': t.toOtherText,
        } else ...{'origin_text': t.fromText, 'destination_text': t.toText},
        'departure_at': _dt(t.isExtra || t.isRental ? (t.isExtra ? t.date! : d.depart!) : (t.date ?? d.depart!), t.departTime!),
        if (hasReturn(t)) 'return_at': _dt(t.backDate ?? d.back!, t.backTime!),
        if (t.isRental) 'return_at': _dt(t.dropDate!, t.dropTime!),
        if (t.note.text.trim().isNotEmpty) 'deskripsi': t.note.text.trim(),
        'passengers': [for (final n in t.passengers) refs[n]!],
      };

  /// Bus tambahan pulang-pergi: perjalanan pulang dikirim sebagai transport tambahan kedua, arah dibalik.
  Map<String, dynamic> _returnBody(TripTicket t, Map<String, String> refs) => {
        'kode_transport_type': t.type.kode,
        if (t.operator != null) 'kode_operator_requested': t.operator!.kode,
        if (t.otherOperatorText.isNotEmpty) 'operator_requested_text': t.otherOperatorText,
        'is_extra': 1,
        'origin_text': t.toText,
        'destination_text': t.fromText,
        'departure_at': _dt(t.backDate!, t.backTime!),
        if (t.note.text.trim().isNotEmpty) 'deskripsi': t.note.text.trim(),
        'passengers': [for (final n in t.passengers) refs[n]!],
      };

  /// Body POST /dinas_request (docs/api/dinas.md).
  Map<String, dynamic> buildBody() {
    final rt = requestType.value;
    final round = routeType.value == TripRouteType.round;
    final refs = _refs;
    final needed = {for (final (_, p) in passports) p};
    Map<String, dynamic> passportBody(TripPassport p) => {'passport_number': p.number.text.trim(), 'passport_expiry': _d(p.expiry!)};
    final legs = <Map<String, dynamic>>[];
    for (final (i, d) in destinations.indexed) {
      final transports = <Map<String, dynamic>>[];
      if (rt.hasTransport && i < tickets.length) {
        final t = tickets[i];
        transports.addAll([
          for (final x in [t, ...t.extras]) ...[
            _transportBody(x, d, refs),
            if (x.isRoundExtra) _returnBody(x, refs),
          ],
        ]);
      }
      final hotels = <Map<String, dynamic>>[];
      if (rt.hasHotel) {
        for (final s in stays) {
          if ((isMulti ? destinations.indexOf(s.leg!) : 0) != i) continue;
          hotels.add({
            if (s.partner) 'kode_hotel': s.hotel!.kode else 'hotel_lainnya': s.otherName.text.trim(),
            'jumlah_kamar': s.rooms,
            if (s.breakfast != null) 'breakfast_requested': s.breakfast! ? 1 : 0,
            'smoking_requested': s.smoking ? 1 : 0,
            'check_in': _d(s.checkIn!),
            'check_out': _d(s.checkOut!),
            if (s.note.text.trim().isNotEmpty) 'deskripsi': s.note.text.trim(),
            'passengers': [for (final n in s.guests) refs[n]!],
          });
        }
      }
      legs.add({
        'origin_city': d.from!.kode,
        'destination_city': d.to!.kode,
        'departure_date': _d(d.depart!),
        if (round || hasEndDate(d)) 'return_date': _d(d.back!),
        'transports': transports,
        'hotels': hotels,
      });
    }
    return {
      if (isEmployee) 'nik': traveller.nik,
      'employee_travels': isGuest ? 0 : 1,
      if (!isGuest && needed.contains(employeePassport)) 'employee': passportBody(employeePassport),
      'start_date': _d(start!),
      'end_date': _d(effectiveEnd!),
      'end_date_estimated': routeType.value == TripRouteType.single ? 1 : 0,
      'purpose': purpose.text.trim(),
      if (description.text.trim().isNotEmpty) 'deskripsi': description.text.trim(),
      'kode_trip_type': types.trip(international: isInternational)!.kode,
      if (!isInternational) 'domestic_area': area.value.apiValue,
      'kode_route_type': types.route(round: round, single: routeType.value == TripRouteType.single)!.kode,
      'kode_request_type': _requestTypeCode(),
      if (isGuest) 'kode_perusahaan': guestCompany.value!.kode,
      if (isGuest)
        'guests': [
          for (final (i, g) in guests.indexed)
            {
              'ref': 'guest_${i + 1}',
              'guest_name': g.name,
              'guest_ktp': g.ktp,
              'guest_phone': g.phone,
              if (needed.contains(g.passport)) ...passportBody(g.passport),
            },
        ],
      'destinations': legs,
    };
  }

  Future<void> submit() async {
    final ok = await ConfirmDialog.show(
      title: 'Send this trip request?'.tr,
      message: approvalText,
      confirmText: 'Submit'.tr,
      cancelText: 'Check again'.tr,
      icon: Icons.flight_takeoff_rounded,
    );
    if (!ok) return;
    LoadingDialog.show(message: 'Sending request...'.tr);
    final (trip, message) = await api.create(buildBody());
    LoadingDialog.hide();
    if (trip == null) {
      CustomToast.error(message);
      if (isEmployee) await refreshEmployees();
      return;
    }
    Get.back(result: true);
    CustomToast.success(trip.autoApproved ? 'Trip approved. No approval was needed.'.tr : 'Trip request sent'.tr);
  }

  @override
  void onClose() {
    purpose.dispose();
    description.dispose();
    employeePassport.number.dispose();
    for (final g in guests) {
      g.passport.number.dispose();
    }
    for (final t in allTickets) {
      t.fromPlace.dispose();
      t.toPlace.dispose();
      t.note.dispose();
      t.otherOperator.dispose();
    }
    for (final s in stays) {
      s.otherName.dispose();
      s.note.dispose();
    }
    super.onClose();
  }
}
