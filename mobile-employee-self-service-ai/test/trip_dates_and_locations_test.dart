import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';

/// 2026-11-17: tanggal tujuan saling menjaga, tanggal tiket utama boleh diganti, dan bandara / stasiun tidak wajib.
const _plane = DinasTransportType(kode: 'AIRPLANE', nama: 'Airplane', isIntercity: true, locationType: 'AIRPORT');

const _types = DinasTypes(
  tripTypes: [DinasTripType(kode: 'DOM', nama: 'Domestic', isInternational: false)],
  routeTypes: [DinasRouteType(kode: 'ROUND', nama: 'Round trip', isRoundTrip: true, endDateEstimable: false, minLegs: 1, mustReturnToOrigin: true)],
  requestTypes: [DinasRequestType(kode: 'TICKET', nama: 'Ticket', allowHotel: false, allowTicket: true)],
);

DateTime _d(int day) => DateTime(2026, 12, day);

/// Round trip Jakarta ⇄ Medan, 3–6 Des, satu tiket pesawat tanpa bandara.
ControllerTripForm _round() {
  final c = ControllerTripForm(TripFor.myself)
    ..types = _types
    ..transportType.value = _plane
    ..requestType.value = TripRequestType.transport;
  c.purpose.text = 'Test trip';
  c.destinations.first
    ..from = const DinasOption(kode: 'JKT', nama: 'Jakarta')
    ..to = const DinasOption(kode: 'MDN', nama: 'Medan')
    ..depart = _d(3)
    ..back = _d(6);
  c.tickets.add(TripTicket(type: _plane)
    ..departTime = const TimeOfDay(hour: 7, minute: 0)
    ..backTime = const TimeOfDay(hour: 17, minute: 0)
    ..passengers.add(c.traveller.name));
  return c;
}

Map<String, dynamic> _ticket(ControllerTripForm c) => (((c.buildBody()['destinations'] as List).first as Map)['transports'] as List).first as Map<String, dynamic>;

void main() {
  group('destination dates', () {
    test('a later destination cannot start before the one before it', () {
      final c = ControllerTripForm(TripFor.myself)..routeType.value = TripRouteType.multi;
      c.addDestination();
      c.addDestination();
      c.setDepart(c.destinations[0], _d(1));
      expect(c.earliestDepart(c.destinations[1]), _d(1));
      c.setDepart(c.destinations[1], _d(3));
      expect(c.earliestDepart(c.destinations[2]), _d(3));
    });

    test('the earliest date skips a destination that has no date yet', () {
      final c = ControllerTripForm(TripFor.myself)..routeType.value = TripRouteType.multi;
      c.addDestination();
      c.addDestination();
      c.setDepart(c.destinations[0], _d(2));
      expect(c.earliestDepart(c.destinations[2]), _d(2));
      expect(c.earliestDepart(c.destinations[0]), isNull);
    });

    test('moving a destination later clears the later dates that are now too early', () {
      final c = ControllerTripForm(TripFor.myself)..routeType.value = TripRouteType.multi;
      c.addDestination();
      c.addDestination();
      c.setDepart(c.destinations[0], _d(1));
      c.setDepart(c.destinations[1], _d(3));
      c.setDepart(c.destinations[2], _d(8));

      c.setDepart(c.destinations[0], _d(5));

      expect(c.destinations[1].depart, isNull, reason: '3 Dec is before the new 5 Dec');
      expect(c.destinations[2].depart, _d(8), reason: '8 Dec is still fine');
    });

    test('a leaving date after the return date clears the return date', () {
      final c = _round();
      c.setDepart(c.destinations.first, _d(9));
      expect(c.destinations.first.back, isNull);
    });

    test('a leaving date after the estimated return clears the estimate', () {
      final c = ControllerTripForm(TripFor.myself)..routeType.value = TripRouteType.single;
      c.estimatedReturn.value = _d(4);
      c.setDepart(c.destinations.first, _d(6));
      expect(c.estimatedReturn.value, isNull);
    });
  });

  group('main ticket dates', () {
    test('follow the destination until they are changed', () {
      final c = _round();
      final t = c.tickets.first;
      expect(c.ticketDate(t), _d(3));
      expect(c.ticketBackDate(t), _d(6));
      expect(_ticket(c)['departure_at'], startsWith('2026-12-03 07:00'));
      expect(_ticket(c)['return_at'], startsWith('2026-12-06 17:00'));
    });

    test('can be changed and are sent', () {
      final c = _round();
      final t = c.tickets.first;
      c.setTicketDate(t, _d(4));
      c.setTicketBackDate(t, _d(5));
      expect(_ticket(c)['departure_at'], startsWith('2026-12-04 07:00'));
      expect(_ticket(c)['return_at'], startsWith('2026-12-05 17:00'));
    });

    test('a ticket date after the ticket return date clears the return date', () {
      final c = _round();
      final t = c.tickets.first;
      c.setTicketBackDate(t, _d(4));
      c.setTicketDate(t, _d(5));
      expect(t.backDate, isNull);
      expect(c.ticketBackDate(t), _d(6));
    });
  });

  group('airports are optional', () {
    test('no airport picked: nothing is sent for the places', () {
      final t = _ticket(_round());
      expect(t.containsKey('origin_location'), isFalse);
      expect(t.containsKey('destination_location'), isFalse);
      expect(t.containsKey('origin_text'), isFalse);
      expect(t.containsKey('destination_text'), isFalse);
    });

    test('Other with a typed name is sent as free text, a picked airport as its code', () {
      final c = _round();
      c.tickets.first
        ..fromOther = true
        ..fromPlace.text = ' Bandara Baru '
        ..toLocation = const DinasLocation(kode: 'KNO', nama: 'Kualanamu');
      final t = _ticket(c);
      expect(t['origin_text'], 'Bandara Baru');
      expect(t.containsKey('origin_location'), isFalse);
      expect(t['destination_location'], 'KNO');
      expect(t.containsKey('destination_text'), isFalse);
    });

    test('Other without a name sends nothing, and the ticket still counts as filled', () {
      final c = _round();
      final t = c.tickets.first..toOther = true;
      expect(t.hasPlaces, isTrue);
      expect(_ticket(c).containsKey('destination_text'), isFalse);
    });

    test('changing the type of transport drops the Other choice', () {
      final c = _round();
      final t = c.tickets.first..fromOther = true;
      c.setTicketType(t, const DinasTransportType(kode: 'TRAIN', nama: 'Train', isIntercity: true, locationType: 'STATION'));
      expect(t.fromOther, isFalse);
    });
  });
}
