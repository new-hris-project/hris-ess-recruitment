import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/controller/controller_approver.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';

class _Approver extends ControllerApprover {
  @override
  Future<void> load() async {}
  @override
  String get leader => 'Test Lead or Second Lead';
  // a business trip has one approver (api-ess DinasApproverService), not "or"
  @override
  String get tripLeader => 'Test Lead';
}

const _plane = DinasTransportType(kode: 'AIRPLANE', nama: 'Airplane', isIntercity: true, locationType: 'AIRPORT');
const _car = DinasTransportType(kode: 'CAR', nama: 'Rental car', isIntercity: false);
const _jkt = DinasOption(kode: 'JKT', nama: 'Jakarta');
const _pku = DinasOption(kode: 'PKU', nama: 'Pekanbaru');
const _pnk = DinasOption(kode: 'PNK', nama: 'Pontianak');

const _types = DinasTypes(
  tripTypes: [
    DinasTripType(kode: 'DOM', nama: 'Domestic', isInternational: false),
    DinasTripType(kode: 'INT', nama: 'International', isInternational: true),
  ],
  routeTypes: [
    DinasRouteType(kode: 'ROUND', nama: 'Round trip', isRoundTrip: true, endDateEstimable: false, minLegs: 1, mustReturnToOrigin: true),
  ],
  requestTypes: [
    DinasRequestType(kode: 'TICKET', nama: 'Ticket', allowHotel: false, allowTicket: true),
    DinasRequestType(kode: 'BOTH', nama: 'Ticket & Hotel', allowHotel: true, allowTicket: true),
  ],
);

TripTicket _ticket(DinasTransportType type, Set<String> names) => TripTicket(type: type)
  ..fromLocation = const DinasLocation(kode: 'CGK', nama: 'Soekarno-Hatta')
  ..toLocation = const DinasLocation(kode: 'SIN', nama: 'Changi')
  ..fromPlace.text = 'Office'
  ..toPlace.text = 'Hotel'
  ..departTime = const TimeOfDay(hour: 7, minute: 0)
  ..backTime = const TimeOfDay(hour: 17, minute: 0)
  ..passengers.addAll(names);

/// Myself, round trip, transport saja.
ControllerTripForm _myself({TripScope scope = TripScope.international, DinasTransportType type = _plane}) {
  final c = ControllerTripForm(TripFor.myself)
    ..types = _types
    ..transportType.value = type;
  c.scope.value = scope;
  c.purpose.text = 'Test trip';
  c.setInclude(hotel: false);
  c.destinations.first
    ..from = _jkt
    ..to = _pku
    ..depart = DateTime(2026, 11, 16)
    ..back = DateTime(2026, 11, 18);
  c.tickets.add(_ticket(type, {c.traveller.name}));
  return c;
}

/// JKT → PKU → PNK → JKT. End date di semua tujuan kecuali yang terakhir.
ControllerTripForm _multi() {
  final c = ControllerTripForm(TripFor.myself)..routeType.value = TripRouteType.multi;
  c.destinations
    ..clear()
    ..addAll([
      TripDestination(from: _jkt, to: _pku, depart: DateTime(2026, 11, 16), back: DateTime(2026, 11, 18)),
      TripDestination(from: _pku, to: _pnk, depart: DateTime(2026, 11, 18), back: DateTime(2026, 11, 20)),
      TripDestination(from: _pnk, to: _jkt, depart: DateTime(2026, 11, 20)),
    ]);
  return c;
}

void main() {
  setUp(() => Get.put<ControllerApprover>(_Approver()));
  tearDown(Get.reset);

  group('passport', () {
    test('international flight asks for the employee passport and sends it', () {
      final c = _myself();
      expect(c.passports, hasLength(1));
      c.employeePassport
        ..number.text = 'A123'
        ..expiry = DateTime(2030, 1, 1);
      expect(c.buildBody()['employee'], {'passport_number': 'A123', 'passport_expiry': '2030-01-01'});
    });

    test('domestic asks for no passport and sends none, even if one was typed', () {
      final c = _myself(scope: TripScope.domestic);
      c.employeePassport
        ..number.text = 'A123'
        ..expiry = DateTime(2030, 1, 1);
      expect(c.passports, isEmpty);
      expect(c.buildBody().containsKey('employee'), isFalse);
    });

    test('international without a flight asks for no passport', () {
      expect(_myself(type: _car).passports, isEmpty);
    });

    test('hotel-only international asks for no passport', () {
      final c = _myself()
        ..setInclude(transport: false)
        ..setInclude(hotel: true);
      expect(c.passports, isEmpty);
    });

    test('a guest trip is sent in the name of the person creating it, with no other employee', () {
      final c = ControllerTripForm(TripFor.guest);
      expect(c.traveller.name, c.self.name);
      expect(c.approver, 'Test Lead');
    });

    test('Employee stays hidden until someone else can be picked', () {
      expect(TripFor.values, [TripFor.myself, TripFor.employee, TripFor.guest]);
      expect(DinasEmployee.others(const [], '1'), isEmpty);
      expect(DinasEmployee.others(const [DinasEmployee(nik: '1', nama: 'Me')], '1'), isEmpty);
    });

    test('guest passport only for the guests on the flight', () {
      final c = ControllerTripForm(TripFor.guest)..scope.value = TripScope.international;
      c.guests.addAll([TripGuest(name: 'Guest A'), TripGuest(name: 'Guest B')]);
      c.tickets.add(_ticket(_plane, {'Guest A'}));
      expect(c.passports.map((p) => p.$1), ['Guest A']);
    });

    test('editing a guest keeps the passport already entered', () {
      final c = ControllerTripForm(TripFor.guest);
      final g = TripGuest(name: 'Guest A')..passport.number.text = 'A123';
      c.guests.add(g);
      c.saveGuest(TripGuest(name: 'Guest A Family', passport: g.passport), replacing: g);
      expect(c.guests.single.passport.number.text, 'A123');
    });
  });

  group('multi trip end date (2026-11-23)', () {
    test('every destination but the one back to the origin has an end date', () {
      final c = _multi();
      expect([for (final d in c.destinations) c.hasEndDate(d)], [true, true, false]);
    });

    test('the next destination starts at the earliest on the end date before it', () {
      final c = _multi();
      c.setBack(c.destinations[0], DateTime(2026, 11, 17));
      expect(c.earliestDepart(c.destinations[1]), DateTime(2026, 11, 17));
      c.destinations[0].back = null;
      expect(c.earliestDepart(c.destinations[1]), DateTime(2026, 11, 16), reason: 'no end date yet: its start date');
    });

    test('an end date after the next start clears that start', () {
      final c = _multi();
      c.setBack(c.destinations[0], DateTime(2026, 11, 19));
      expect(c.destinations[1].depart, isNull, reason: '18 Nov is before the new end date');
      expect(c.destinations[2].depart, DateTime(2026, 11, 20));
    });

    test('the last destination has an end date until it goes back to the origin', () {
      final c = _multi();
      c.removeDestination(2);
      expect(c.hasEndDate(c.destinations.last), isTrue, reason: 'Pontianak is not Jakarta');
      c.destinations.last.to = _jkt;
      expect(c.hasEndDate(c.destinations.last), isFalse);
    });
  });

  group('multi trip hotel', () {
    test('only trips with nights away are offered, and the way home is not', () {
      final c = _multi();
      expect(c.hotelLegs.map((d) => d.to!.kode), ['PKU', 'PNK']);
    });

    test('a same-day destination is not offered', () {
      final c = _multi();
      c.destinations[1].depart = DateTime(2026, 11, 16);
      expect(c.hotelLegs.map((d) => d.to!.kode), ['PNK']);
    });

    test('a new destination does not copy the previous date', () {
      final c = _multi();
      c.addDestination();
      expect(c.destinations.last.from, _jkt);
      expect(c.destinations.last.depart, isNull);
    });

    test('a hotel starts with no trip, then takes the city and dates of the chosen trip', () {
      final c = _multi()..prepareStays();
      final s = c.stays.single;
      expect(s.leg, isNull);
      expect(s.checkIn, isNull);
      c.pickStayLeg(s, c.hotelLegs.first);
      expect(c.cityOf(s), _pku);
      expect(s.checkIn, DateTime(2026, 11, 16));
      expect(s.checkOut, DateTime(2026, 11, 18));
    });

    test('changing the trip clears the hotel picked for the old city', () {
      final c = _multi()..prepareStays();
      final s = c.stays.single;
      c.pickStayLeg(s, c.hotelLegs.first);
      s.hotel = const DinasOption(kode: 'H1', nama: 'Test Hotel');
      c.pickStayLeg(s, c.hotelLegs.last);
      expect(s.hotel, isNull);
      expect(c.cityOf(s), _pnk);
    });

    test('the hotel is sent under its own destination', () {
      final c = _multi()
        ..types = const DinasTypes(
          tripTypes: [DinasTripType(kode: 'DOM', nama: 'Domestic', isInternational: false)],
          routeTypes: [DinasRouteType(kode: 'MULTI', nama: 'Multi trip', isRoundTrip: false, endDateEstimable: false, minLegs: 2, mustReturnToOrigin: true)],
          requestTypes: [DinasRequestType(kode: 'HOTEL', nama: 'Hotel', allowHotel: true, allowTicket: false)],
        )
        ..setInclude(transport: false)
        ..prepareStays();
      c.purpose.text = 'Test trip';
      final s = c.stays.single;
      c.pickStayLeg(s, c.hotelLegs.last);
      s.partner = false;
      s.otherName.text = 'Test Hotel';
      final legs = c.buildBody()['destinations'] as List;
      expect([for (final l in legs) (l['hotels'] as List).length], [0, 1, 0]);
      expect([for (final l in legs) l['return_date']], ['2026-11-18', '2026-11-20', null], reason: 'the way home has no end date');
    });
  });

  group('hotel dates follow the route', () {
    test('a later destination date moves the automatic check-out', () {
      final c = _multi()..prepareStays();
      final s = c.stays.single;
      c.pickStayLeg(s, c.hotelLegs.first);
      c.destinations[1].depart = DateTime(2026, 11, 19);
      c.prepareStays();
      expect(s.checkOut, DateTime(2026, 11, 19));
    });

    test('dates the user chose stay while they still fit', () {
      final c = _multi()..prepareStays();
      final s = c.stays.single;
      c.pickStayLeg(s, c.hotelLegs.first);
      s
        ..checkOut = DateTime(2026, 11, 17)
        ..autoDates = false;
      c.destinations[1].depart = DateTime(2026, 11, 19);
      c.prepareStays();
      expect(s.checkOut, DateTime(2026, 11, 17));
    });

    test('dates that no longer fit are reset', () {
      final c = _multi()..prepareStays();
      final s = c.stays.single;
      c.pickStayLeg(s, c.hotelLegs.first);
      s.autoDates = false;
      c.destinations[1].depart = DateTime(2026, 11, 17);
      c.prepareStays();
      expect(s.checkOut, DateTime(2026, 11, 17));
    });

    test('a trip turned into a way home loses its hotel choice', () {
      final c = _multi()..prepareStays();
      final s = c.stays.single;
      c.pickStayLeg(s, c.hotelLegs.last);
      c.destinations[1].to = _jkt;
      c.prepareStays();
      expect(s.leg, isNull);
    });
  });

  group('wording', () {
    test('no booking does not say Office Management books', () {
      final c = _myself()..setInclude(transport: false);
      expect(c.approvalText, 'Test Lead approves this trip. There is nothing to book.');
    });

    test('with a booking the superior approves first', () {
      expect(_myself().approvalText, 'Test Lead approves first, then Office Management books.');
    });
  });

  group('old errors', () {
    test('adding a destination clears the old message', () {
      final c = _multi();
      c.destinations.last.error = 'A multi trip needs at least 2 destinations';
      c.addDestination();
      expect(c.destinations.every((d) => d.error == null), isTrue);
    });

    test('changing a ticket clears its old message', () {
      final c = _myself();
      c.tickets.first.error = 'Pick the airport';
      c.setTicketType(c.tickets.first, _car);
      expect(c.tickets.first.error, isNull);
    });
  });
}
