import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';

void main() {
  Map<String, dynamic> row(String type, {required bool transport, required bool hotel}) => {
        'id': 'DNS/2026/11/00010',
        'nama_request_type': type,
        'is_transport': transport,
        'is_hotel': hotel,
      };

  test('a no-booking trip has no chips, whatever its type is called', () {
    final t = DinasTripItem.fromJson(row('No ticket or hotel', transport: false, hotel: false)).toModelTrip();
    expect(t.isTransport, isFalse);
    expect(t.isHotel, isFalse);
  });

  test('chips follow what the trip really has', () {
    final t = DinasTripItem.fromJson(row('Ticket & Hotel', transport: true, hotel: false)).toModelTrip();
    expect(t.isTransport, isTrue);
    expect(t.isHotel, isFalse);
  });
}
