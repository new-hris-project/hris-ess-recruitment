import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/services/service_push.dart';

void main() {
  group('opening a tapped push', () {
    test('a trip push gives the trip id as text', () {
      expect(ServicePush.tripIdOf({'context': 'dinas_request', 'context_id': 'DNS/2026/10/00031'}), 'DNS/2026/10/00031');
    });

    test('a trip push without an id opens nothing', () {
      expect(ServicePush.tripIdOf({'context': 'dinas_request', 'context_id': ' '}), isNull);
      expect(ServicePush.tripIdOf({'context': 'dinas_request'}), isNull);
    });

    test('another context is not a trip', () {
      expect(ServicePush.tripIdOf({'context': 'leave', 'context_id': '12'}), isNull);
    });

    test('a candidate push still gives its number', () {
      expect(ServicePush.screeningReviewIdOf({'context': 'screening_review', 'context_id': '12'}), 12);
      expect(ServicePush.screeningReviewIdOf({'context': 'screening_review', 'context_id': 'abc'}), isNull);
      expect(ServicePush.screeningReviewIdOf({'context': 'dinas_request', 'context_id': '12'}), isNull);
    });
  });

  group('payload of an alert shown while the app is open', () {
    test('reads the push data back', () {
      expect(ServicePush.pushPayload('{"context":"dinas_request","context_id":"DNS/2026/10/00031"}'), {'context': 'dinas_request', 'context_id': 'DNS/2026/10/00031'});
    });

    test('ignores an empty or broken payload', () {
      expect(ServicePush.pushPayload(null), isNull);
      expect(ServicePush.pushPayload(''), isNull);
      expect(ServicePush.pushPayload('not json'), isNull);
      expect(ServicePush.pushPayload('[1]'), isNull);
    });
  });
}
