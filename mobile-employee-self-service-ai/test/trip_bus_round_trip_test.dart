import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';

void main() {
  const bus = DinasTransportType(kode: 'BUS', nama: 'Bus', isIntercity: true, locationType: 'BUS_TERM');
  const taxi = DinasTransportType(kode: 'TAXI', nama: 'Taxi', isIntercity: false);

  test('only a bus added as other transport can be a round trip', () {
    expect(TripTicket(type: bus, isExtra: true).canRoundTrip, isTrue);
    expect(TripTicket(type: bus).canRoundTrip, isFalse);
    expect(TripTicket(type: taxi, isExtra: true).canRoundTrip, isFalse);
  });

  test('round trip is on only when the bus is set to round trip', () {
    final t = TripTicket(type: bus, isExtra: true);
    expect(t.isRoundExtra, isFalse);
    t.roundTrip = true;
    expect(t.isRoundExtra, isTrue);
    t.type = taxi;
    expect(t.isRoundExtra, isFalse);
  });
}
