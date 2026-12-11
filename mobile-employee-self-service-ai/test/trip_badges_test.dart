import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_status_badges.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

void main() {
  test('the list keeps both badges from the server', () {
    final trip = DinasTripItem.fromJson({
      'id': 'DNS/2026/11/00003',
      'status': 'Approved',
      'badges': ['Trip Approved', 'Reschedule Rejected'],
    });
    expect(trip.badges, ['Trip Approved', 'Reschedule Rejected']);
    expect(trip.toModelTrip().badges, ['Trip Approved', 'Reschedule Rejected']);
  });

  test('the detail reads badges', () {
    final trip = DinasDetail.fromJson({
      'id': 1,
      'status': 'Canceled',
      'badges': ['Canceled'],
    });
    expect(trip.badges, ['Canceled']);
  });

  test('an API without badges leaves the list empty', () {
    expect(DinasTripItem.fromJson({'id': 1}).badges, isEmpty);
    expect(DinasDetail.fromJson({'id': 1}).badges, isEmpty);
  });

  test('each badge text takes the colour of its status', () {
    expect(dinasStatus('Pending'), AppStatus.pending);
    expect(dinasStatus('Trip Approved'), AppStatus.approved);
    expect(dinasStatus('Reschedule Rejected'), AppStatus.rejected);
    expect(dinasStatus('Rejected'), AppStatus.rejected);
    expect(dinasStatus('Canceled'), AppStatus.canceled);
    // a closed trip: "Finished" in the trip list, "Closed" on the dashboard and in the calendar (the user, 10-12-2026)
    expect(dinasStatus('Finished'), AppStatus.closed);
    expect(AppStatus.fromApi('Closed'), AppStatus.closed);
    expect(tripBadgeText('Finished'), 'Closed');
    expect(tripBadgeText('Trip Approved'), 'Trip Approved');
  });
}
