import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';

DinasTransportRow _row(int id, String at, {bool extra = false, bool canceled = false}) => DinasTransportRow(
      id: id,
      type: 'Airplane',
      from: 'KNO',
      to: 'CGK',
      departureAt: at,
      status: 'Issued',
      isExtra: extra,
      canceled: canceled,
      passengers: [
        DinasRowPassenger.fromJson({'id': id, 'id_passenger': 11, 'nama': 'A'}, 'nomor_tiket'),
      ],
    );

DinasLeg _leg(int seq, String from, String to, String day, List<DinasTransportRow> rows) => DinasLeg(id: seq, seq: seq, from: from, to: to, departureDate: day, transports: rows);

DinasDetail _trip(List<DinasLeg> legs) => DinasDetail(
      id: 'DNS/1',
      status: 'Open',
      employeeTravels: true,
      purpose: 'Test trip',
      startDate: '2026-11-25',
      endDate: '2026-11-27',
      endDateEstimated: false,
      tripType: 'Domestic',
      routeType: 'Single',
      requestType: 'Transport',
      legs: legs,
      passengers: const [],
      approvals: const [],
    );

void main() {
  final outbound = _trip([
    _leg(1, 'Medan', 'Jakarta', '2026-11-25', [_row(1, '2026-11-25 08:00:00')]),
  ]);

  group('a return ticket', () {
    test('at the same time as the outbound is refused', () {
      final m = outbound.ticketClash(2, DateTime(2026, 11, 25, 8), [11]);
      expect(m, contains('Medan → Jakarta'));
      expect(m, contains('Wed 25 Nov at 08:00'));
      expect(m, contains('after it'));
    });

    test('earlier on the same day is refused', () => expect(outbound.ticketClash(2, DateTime(2026, 11, 25, 7), [11]), isNotNull));
    test('later on the same day is allowed', () => expect(outbound.ticketClash(2, DateTime(2026, 11, 25, 17), [11]), isNull));
    test('on a later day is allowed', () => expect(outbound.ticketClash(2, DateTime(2026, 11, 27, 8), [11]), isNull));
    test('for a different person is allowed', () => expect(outbound.ticketClash(2, DateTime(2026, 11, 25, 8), [12]), isNull));
  });

  test('the first ticket cannot move past the next one', () {
    final two = _trip([
      _leg(1, 'Medan', 'Jakarta', '2026-11-25', [_row(1, '2026-11-25 08:00:00')]),
      _leg(2, 'Jakarta', 'Medan', '2026-11-27', [_row(2, '2026-11-27 08:00:00')]),
    ]);
    expect(two.ticketClash(1, DateTime(2026, 11, 27, 9), [11], exceptRow: 1), contains('before it'));
    expect(two.ticketClash(1, DateTime(2026, 11, 26, 9), [11], exceptRow: 1), isNull);
  });

  test('canceled and local extra tickets are ignored', () {
    final t = _trip([
      _leg(1, 'Medan', 'Jakarta', '2026-11-25', [_row(1, '2026-11-25 08:00:00', canceled: true), _row(2, '2026-11-25 08:00:00', extra: true)]),
    ]);
    expect(t.ticketClash(2, DateTime(2026, 11, 25, 8), [11]), isNull);
  });
}
