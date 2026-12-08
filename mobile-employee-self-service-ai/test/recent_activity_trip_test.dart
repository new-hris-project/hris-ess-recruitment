import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/model/model_dashboard.dart';

void main() {
  test('a new-flow trip (type dinas_request) is a business trip, not "other"', () {
    final a = ModelRecentActivity.fromJson({'type': 'dinas_request', 'activity_name': 'Dinas', 'arrival_city': ['KOTA BANDUNG']});
    expect(a.activityType, ActivityType.trip);
    expect(a.arrivalCity, 'KOTA BANDUNG');
  });

  test('an old-flow trip (type dinas) is still a business trip', () {
    expect(ModelRecentActivity.fromJson({'type': 'dinas'}).activityType, ActivityType.trip);
  });
}
