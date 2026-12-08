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
}

const _plane = DinasTransportType(kode: 'AIRPLANE', nama: 'Airplane', isIntercity: true, locationType: 'AIRPORT');
const _train = DinasTransportType(kode: 'TRAIN', nama: 'Train', isIntercity: true, locationType: 'STATION');
const _taxi = DinasTransportType(kode: 'TAXI', nama: 'Taxi', isIntercity: false);
const _jkt = DinasOption(kode: 'JKT', nama: 'Jakarta');
const _pku = DinasOption(kode: 'PKU', nama: 'Pekanbaru');
const _boss = DinasEmployee(nik: '1000000001', nama: 'Head Person');
const _golden = DinasEmployee(nik: '1000000002', nama: 'Golden Person', goldenTicket: true);

ControllerTripForm _form(TripFor f) {
  final c = ControllerTripForm(f)
    ..types = const DinasTypes(transportTypes: [_plane, _train, _taxi]);
  c.destinations.first
    ..from = _jkt
    ..to = _pku
    ..depart = DateTime(2026, 11, 16)
    ..back = DateTime(2026, 11, 20);
  c.tickets.add(TripTicket(type: _taxi)
    ..fromPlace.text = 'Office'
    ..toPlace.text = 'Hotel'
    ..departTime = const TimeOfDay(hour: 7, minute: 0)
    ..passengers.add(c.traveller.name));
  return c;
}

void main() {
  setUp(() => Get.put<ControllerApprover>(_Approver()));
  tearDown(Get.reset);

  group('Other airline or provider', () {
    const list = [DinasOption(kode: 'GA', nama: 'Garuda Indonesia')];

    test('a name already in the list is found whatever the case, spaces or punctuation', () {
      for (final name in ['garuda indonesia', 'GARUDA INDONESIA', '  Garuda   Indonesia ', 'Garuda-Indonesia', 'garudaindonesia', 'Garuda.Indonesia!']) {
        expect(operatorExists(name, list), isTrue, reason: name);
      }
    });

    test('a new name or an empty box passes', () {
      expect(operatorExists('Pelita Air', list), isFalse);
      expect(operatorExists('', list), isFalse);
      expect(operatorExists(' - ', list), isFalse);
    });

    test('the text is sent instead of the code', () {
      final c = _form(TripFor.myself);
      final t = c.tickets.first
        ..isOtherOperator = true
        ..otherOperator.text = ' Pelita Air ';
      expect(t.operatorText, 'Pelita Air');
      final row = (c.buildBodyForTest()['destinations'] as List).first['transports'].first;
      expect(row['operator_requested_text'], 'Pelita Air');
      expect(row.containsKey('kode_operator_requested'), isFalse);
    });

    test('Other left empty sends nothing', () {
      final c = _form(TripFor.myself);
      c.tickets.first.isOtherOperator = true;
      final row = (c.buildBodyForTest()['destinations'] as List).first['transports'].first;
      expect(row.containsKey('operator_requested_text'), isFalse);
    });
  });

  group('Other transport', () {
    test('a flight cannot be added as other transport', () {
      expect(_form(TripFor.myself).extraTransportTypes.map((x) => x.kode), ['TRAIN', 'TAXI']);
    });

    test('it is sent after the main ticket, with its own date, as free text and no return', () {
      final c = _form(TripFor.myself)..routeType.value = TripRouteType.round;
      final t = c.tickets.first..backTime = const TimeOfDay(hour: 17, minute: 0);
      c.addExtra(t);
      final x = t.extras.first
        ..date = DateTime(2026, 11, 18)
        ..departTime = const TimeOfDay(hour: 9, minute: 30)
        // A train picks stations by city; free text is the "Other" choice.
        ..fromOther = true
        ..toOther = true
        ..fromPlace.text = 'Hotel'
        ..toPlace.text = 'Client office';
      expect(x.type.kode, 'TRAIN');
      expect(c.hasReturn(x), isFalse);
      final rows = (c.buildBodyForTest()['destinations'] as List).first['transports'] as List;
      expect(rows, hasLength(2));
      expect(rows.last['is_extra'], 1);
      expect(rows.last['departure_at'], '2026-11-18 09:30:00');
      expect(rows.last['origin_text'], 'Hotel');
      expect(rows.last.containsKey('origin_location'), isFalse);
      expect(rows.last.containsKey('return_at'), isFalse);
    });

    test('changing the type at the top leaves other transport alone', () {
      final c = _form(TripFor.myself);
      c.addExtra(c.tickets.first);
      c.setTransportTypeAll(_plane);
      expect(c.tickets.first.type.kode, 'AIRPLANE');
      expect(c.tickets.first.extras.first.type.kode, 'TRAIN');
    });
  });

  group('Employee trip', () {
    test('the picked person travels, and the server decides the approver and company', () {
      final c = _form(TripFor.employee)..setEmployee(_boss);
      expect(c.traveller.nik, _boss.nik);
      expect(c.approver, 'Their superior');
      expect(c.company, '');
      expect(c.hotelNik, _boss.nik);
      expect(c.tickets.first.passengers, {'Head Person'});
      final body = c.buildBodyForTest();
      expect(body['nik'], _boss.nik);
      expect(body['employee_travels'], 1);
    });

    test('changing the employee clears the partner hotel, because the level may differ', () {
      final c = _form(TripFor.employee);
      c.stays.add(TripStay()..hotel = const DinasOption(kode: 'H1', nama: 'Hotel One'));
      c.setEmployee(_boss);
      expect(c.stays.first.hotel, isNull);
    });

    test('the list comes from the server without the user', () {
      final list = [DinasEmployee.fromJson(const {'nik': '1', 'nama': 'Me'}), DinasEmployee.fromJson(const {'nik': '2', 'nama': 'Other', 'is_golden_ticket': true})];
      final others = DinasEmployee.others(list, '1');
      expect(others.map((x) => x.nik), ['2']);
      expect(others.first.goldenTicket, isTrue);
      expect(DinasEmployee.others([list.first], '1'), isEmpty);
    });

    test('a golden ticket shows as no approval, only as a preview', () {
      final c = _form(TripFor.employee)..setEmployee(_golden);
      expect(c.approver, 'No approval needed');
      expect(c.approvalText, 'No approval needed. Office Management books next.');
    });

    test('on Myself the preview follows the user\'s own ticket', () {
      final c = _form(TripFor.myself)..selfGolden.value = true;
      expect(c.approver, 'No approval needed');
      expect(c.approvalText, 'No approval needed. Office Management books next.');
    });

    test('someone who can no longer be picked is cleared, and the trip never falls back to the user', () {
      final c = _form(TripFor.employee)..setEmployee(_boss);
      c.applyEmployees(const [_boss, _golden]);
      expect(c.employee.value?.nik, _boss.nik);
      c.applyEmployees(const [_golden]);
      expect(c.employee.value, isNull);
      expect(c.whoError.value, contains('Head Person'));
      expect(c.employees.map((x) => x.nik), [_golden.nik]);
    });
  });
}

extension on ControllerTripForm {
  /// Isi yang dibutuhkan buildBody di luar tiket.
  Map<String, dynamic> buildBodyForTest() {
    types = const DinasTypes(
      transportTypes: [_plane, _train, _taxi],
      tripTypes: [DinasTripType(kode: 'DOM', nama: 'Domestic', isInternational: false)],
      routeTypes: [DinasRouteType(kode: 'RT', nama: 'Round', isRoundTrip: true, endDateEstimable: false, minLegs: 1, mustReturnToOrigin: false)],
      requestTypes: [DinasRequestType(kode: 'TICKET', nama: 'Ticket', allowHotel: false, allowTicket: true)],
    );
    routeType.value = TripRouteType.round;
    setInclude(hotel: false);
    purpose.text = 'Test';
    return buildBody();
  }
}
