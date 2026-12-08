import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip.dart';

void main() {
  test('an old trip with a DNS/ id still opens the old detail', () {
    final old = ModelTrip.fromJson({'id': 'DNS/2026/10/00007', 'purpose': 'Plant Visit'});
    expect(old.isNewFlow, isFalse);
  });

  test('a trip from dinas_request opens the new detail', () {
    final fresh = DinasTripItem.fromJson({'id': 'DNS/2026/11/00003', 'purpose': 'Test trip'}).toModelTrip();
    expect(fresh.isNewFlow, isTrue);
  });
}
