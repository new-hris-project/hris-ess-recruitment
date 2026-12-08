import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';

void main() {
  test('a rental car or taxi card is named after the transport, not a ticket', () {
    expect(const DinasTransportType(kode: 'RENT', nama: 'Rental car', isIntercity: false).ticketWord, 'Rental car');
    expect(const DinasTransportType(kode: 'PLANE', nama: 'Airplane', isIntercity: true).ticketWord, 'Ticket');
  });
  test('a rental car returned at the pickup place uses the pickup place as its dropoff', () {
    final t = TripTicket(type: const DinasTransportType(kode: 'RENTAL', nama: 'Rental car', isIntercity: false));
    t.fromPlace.text = 'Kualanamu Airport';
    t.toPlace.text = 'Aston Medan';
    expect(t.isRental, isTrue);
    expect(t.toText, 'Kualanamu Airport');
    t.returnAtPickup = false;
    expect(t.toText, 'Aston Medan');
  });
}
