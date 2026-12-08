import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_dinas_edit.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_item_edit.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';

const _taxi = DinasTransportType(kode: 'TAXI', nama: 'Taxi', isIntercity: false);

DinasTransportRow _legRow(String status, {bool someIssued = false}) => DinasTransportRow(
      id: 1,
      type: 'Bus',
      from: 'A',
      to: 'B',
      departureAt: '2026-12-01 08:00:00',
      status: status,
      passengers: [if (someIssued) DinasRowPassenger.fromJson(const {'nama': 'Budi', 'issued_at': '2026-11-05 10:00:00'}, 'nomor_tiket')],
    );

DinasLeg _leg(int id, String from, String to, String depart, {String? back, List<DinasTransportRow> rows = const []}) =>
    DinasLeg(id: id, seq: id, from: from, to: to, fromCode: from, toCode: to, departureDate: depart, returnDate: back, transports: rows);

DinasDetail _routeTrip(List<DinasLeg> legs, {bool multi = true, bool canEdit = true, String start = '2026-12-01', String end = '2026-12-10'}) => DinasDetail(
      id: 'DNS/1',
      status: 'Open',
      employeeTravels: true,
      purpose: 'Test trip',
      startDate: start,
      endDate: end,
      endDateEstimated: false,
      tripType: 'Domestic',
      routeType: 'Multi',
      requestType: 'Both',
      legs: legs,
      passengers: const [],
      approvals: const [],
      canEdit: canEdit,
      endDateEstimable: !multi,
      originCity: 'A',
    );

/// Edit rules apply only before the trip starts: a start date far ahead keeps these tests independent of today's date.
DinasDetail _notStarted(List<DinasLeg> legs, {bool multi = true, bool canEdit = true}) =>
    _routeTrip(legs, multi: multi, canEdit: canEdit, start: '2099-12-01', end: '2099-12-10');

Map<String, dynamic> _row({String status = 'Pending', Map<String, dynamic>? capabilities}) => {
      'id': 7,
      'kode_transport_type': 'TAXI',
      'nama_transport_type': 'Taxi',
      'origin_text': 'Home',
      'destination_text': 'Airport',
      'departure_at': '2026-11-16 05:00:00',
      'status': status,
      'id_current_booking_round': 45,
      'booking_cancellation': null,
      'capabilities': capabilities,
      'is_extra': 1,
      'operator_requested_text': 'Pelita Taxi',
      'passengers': [
        {'id': 901, 'id_passenger': 11, 'nama': 'A'},
      ],
    };

DinasDetail _trip({int revision = 1, String? approvedAt}) => DinasDetail.fromJson({
      'id': 'DNS/1',
      'status': 'Approved',
      'purpose': 'Test',
      'start_date': '2026-11-16',
      'end_date': '2026-11-20',
      'revision': revision,
      'approved_at': approvedAt,
      'is_round_trip': 0,
      'allow_hotel': 1,
      'passengers': [
        {'id': 11, 'passenger_type': 'employee', 'nama': 'A'},
        {'id': 12, 'passenger_type': 'guest', 'nama': 'Gone', 'canceled_at': '2026-11-01'},
      ],
      'destinations': [
        {
          'id': 3,
          'seq': 1,
          'origin_city': 'JKT',
          'destination_city': 'PKU',
          'departure_date': '2026-11-16',
          'transports': [_row()],
          'hotels': [],
        },
        {'id': 4, 'seq': 2, 'origin_city': 'PKU', 'destination_city': 'JKT', 'departure_date': '2026-11-19', 'transports': [], 'hotels': []},
      ],
    });

DinasDetail _golden({int revision = 1, int approvalRevision = 1}) => DinasDetail.fromJson({
      'id': 'DNS/2',
      'status': 'Approved',
      'approved_at': '2026-11-01',
      'revision': revision,
      'approvals': [
        {'step': 'superior', 'action': 'approved', 'is_auto': 1, 'reason': 'Golden ticket exemption', 'revision': revision == 1 ? approvalRevision : revision},
      ],
    });

void main() {
  group('destination edits', () {
    final free = _leg(1, 'A', 'B', '2026-12-01');
    final booked = _leg(2, 'B', 'C', '2026-12-04', rows: [_legRow('Book')]);
    final issued = _leg(2, 'B', 'C', '2026-12-04', rows: [_legRow('Issued')]);
    final partly = _leg(2, 'B', 'C', '2026-12-04', rows: [_legRow('Book', someIssued: true)]);
    final back = _leg(3, 'C', 'A', '2026-12-08');

    test('a leg with nothing booked can be edited', () {
      final t = _notStarted([free, back]);
      expect(t.canEditDestination(free), isTrue);
      expect(t.canInsertBefore(free), isTrue);
    });

    // Decision (Excel, 2026-11-11, docs/handover/2026-11-11-1056-...): a booked transport or hotel changes through Reschedule,
    // so its destination, and the leg before it (whose city is its start), cannot be edited.
    test('a booked leg cannot be edited, and neither can the leg before it', () {
      final t = _notStarted([free, booked, back]);
      expect(t.canEditDestination(booked), isFalse);
      expect(t.canEditDestination(free), isFalse);
      expect(t.canInsertBefore(booked), isFalse);
    });

    test('nothing can be edited once the trip has started', () {
      final t = _routeTrip([free, back], start: '2000-01-01', end: '2000-01-10');
      expect(t.canEditDestination(free), isFalse);
      expect(t.canInsertBefore(free), isFalse);
    });

    test('an issued leg cannot be edited, and neither can the leg before it', () {
      final t = _notStarted([free, issued, back]);
      expect(t.canEditDestination(issued), isFalse);
      expect(t.canEditDestination(free), isFalse, reason: 'its city is the start of the issued leg');
      expect(t.canInsertBefore(issued), isFalse);
    });

    test('one issued passenger is enough to lock the leg', () {
      final t = _notStarted([partly, back]);
      expect(t.canEditDestination(partly), isFalse);
    });

    test('a canceled booking does not block the leg', () {
      const canceled = DinasTransportRow(id: 2, type: 'Bus', from: 'A', to: 'B', departureAt: '2026-12-01 08:00:00', status: 'Book', canceled: true, passengers: []);
      final t = _notStarted([_leg(1, 'A', 'B', '2026-12-01', rows: [canceled])]);
      expect(t.canEditDestination(t.activeLegs.first), isTrue);
    });

    test('nothing can be edited when the trip is locked', () {
      final t = _notStarted([free], canEdit: false);
      expect(t.canEditDestination(free), isFalse);
      expect(t.canInsertBefore(free), isFalse);
    });

    test('a stop can be added only on a multi trip', () {
      expect(_notStarted([free], multi: false).canInsertBefore(free), isFalse);
    });

    test('the last leg of a multi trip keeps the origin city', () {
      final t = _routeTrip([free, back]);
      expect(t.isReturnLeg(back), isTrue);
      expect(t.isReturnLeg(free), isFalse);
    });
  });

  group('trip dates move the destinations', () {
    test('a later start moves the first destination', () {
      final t = _routeTrip([_leg(1, 'A', 'B', '2026-12-01')], multi: false);
      expect(tripLegDateUpdates(t, '2026-12-03', '2026-12-10'), [{'id': 1, 'departure_date': '2026-12-03'}]);
    });

    test('a round trip return follows the end date', () {
      final t = _routeTrip([_leg(1, 'A', 'B', '2026-12-01', back: '2026-12-10')], multi: false);
      expect(tripLegDateUpdates(t, '2026-12-01', '2026-12-12'), [{'id': 1, 'return_date': '2026-12-12'}]);
    });

    test('a shorter trip pulls later destinations inside it', () {
      final t = _routeTrip([_leg(1, 'A', 'B', '2026-12-01'), _leg(2, 'B', 'A', '2026-12-09')]);
      expect(tripLegDateUpdates(t, '2026-12-01', '2026-12-07'), [{'id': 2, 'departure_date': '2026-12-07'}]);
    });

    test('destinations inside the new dates are left alone', () {
      final t = _routeTrip([_leg(1, 'A', 'B', '2026-12-03'), _leg(2, 'B', 'A', '2026-12-05')]);
      expect(tripLegDateUpdates(t, '2026-12-02', '2026-12-08'), isEmpty);
    });
  });

  test('a golden ticket trip is read from the automatic approval of this revision', () {
    expect(_golden().autoApproved, isTrue);
    expect(_golden().approverName, isNull);
    expect(_golden(approvalRevision: 2).autoApproved, isFalse);
    expect(_trip().autoApproved, isFalse);
  });

  test('editing a golden ticket trip doesn\'t warn about approval', () {
    expect(ControllerTripDinasEdit(_golden()).backToApproval, isFalse);
    expect(ControllerTripDinasEdit(_trip(approvedAt: '2026-11-01')).backToApproval, isTrue);
  });

  test('a row reads what editing, refund and reschedule need', () {
    final r = DinasTransportRow.fromJson(_row(capabilities: {'can_request_booking_cancellation': true}));
    expect(r.isExtra, isTrue);
    expect(r.idRound, 45);
    expect(r.passengerIds, [11]);
    expect(r.capabilities.canRequestCancellation, isTrue);
    expect(r.capabilities.canRequestReschedule, isFalse);
    expect(r.capabilities.canEditBooked, isFalse);
  });

  test('a new transport is sent with all live passengers, on the chosen destination', () {
    final t = _trip();
    final c = ControllerTripTransportEdit(t, t.activeLegs.first, null)
      ..type.value = _taxi
      ..day.value = DateTime(2026, 11, 17)
      ..time.value = const TimeOfDay(hour: 9, minute: 0);
    c.fromPlace.text = 'Hotel';
    c.toPlace.text = 'Client';
    expect(c.validate(), isNull);
    expect(c.body['id_destination'], 3);
    expect(c.body.containsKey('id'), isFalse);
    expect(c.body['is_extra'], 1);
    expect(c.body['passengers'], ['11']);
    expect(c.body['departure_at'], '2026-11-17 09:00:00');
    expect(c.body['origin_location'], isNull);
  });

  test('editing a row keeps its own id, and a date past the next destination is refused', () {
    final t = _trip();
    final leg = t.activeLegs.first;
    final c = ControllerTripTransportEdit(t, leg, leg.transports.first)
      ..type.value = _taxi
      ..fromPlace.text = 'Home'
      ..toPlace.text = 'Airport'
      ..time.value = const TimeOfDay(hour: 5, minute: 0)
      ..day.value = DateTime(2026, 11, 19);
    expect(c.validate(), isNull);
    expect(c.body['id'], 7);
    c.day.value = DateTime(2026, 11, 20);
    expect(c.validate(), 'This date is outside this destination');
  });

  test('a hotel cannot end after the next destination starts', () {
    final t = _trip();
    final c = ControllerTripHotelEdit(t, t.activeLegs.first, null)..partner.value = false;
    c.otherName.text = 'Hotel One';
    expect(c.checkOut.value, DateTime(2026, 11, 19));
    expect(c.validate(), isNull);
    expect(c.body['hotel_lainnya'], 'Hotel One');
    expect(c.body['kode_hotel'], isNull);
    c.checkOut.value = DateTime(2026, 11, 20);
    expect(c.validate(), 'These dates are outside this destination');
  });

  test('the message says where the change went', () {
    expect(tripSavedMessage(_trip(), null), 'Saved');
    expect(tripSavedMessage(_trip(approvedAt: '2026-11-01'), _trip(approvedAt: '2026-11-01')), 'Saved. Office Management can see this change.');
    expect(tripSavedMessage(_trip(approvedAt: '2026-11-01'), _trip(revision: 2)), 'Saved and sent for approval again');
    expect(tripSavedMessage(_trip(approvedAt: '2026-11-01'), _golden(revision: 2)), 'Saved. Office Management can see this change.');
  });
}
