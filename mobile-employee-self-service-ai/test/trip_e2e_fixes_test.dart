import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';

/// E2E test 2026-11-10 (DNS/2026/11/00016): rejected booking, reschedule fee, cancellation on the list.
void main() {
  test('a rejected booking waits for a new offer, an accepted one does not', () {
    expect(needsNewOffer('Book', 'rejected'), isTrue);
    expect(needsNewOffer('Book', 'needs_offer'), isTrue);
    expect(needsNewOffer('Book', 'pending'), isFalse);
    expect(needsNewOffer('Book', 'confirmed'), isFalse);
    expect(needsNewOffer('Issued', 'rejected'), isFalse);
  });

  test('the reschedule fee is read from the open reschedule and from each passenger', () {
    final row = DinasTransportRow.fromJson({
      'id': 1,
      'status': 'Issued',
      'after_issue_request': {'status': 'waiting_confirmation', 'biaya_reschedule': 150000},
      'passengers': [
        {'nama': 'HARVEY YEO', 'biaya_reschedule': 150000},
      ],
    });
    expect(row.reschedule?.fee, 150000);
    expect(row.passengers.single.rescheduleFee, 150000);
  });

  test('the list shows a pending cancellation once the server sends it', () {
    final trip = DinasTripItem.fromJson({'id': 'DNS/2026/11/00016', 'status': 'Approved', 'badges': ['Trip Approved'], 'cancellation_pending': true});
    expect(trip.badges, ['Trip Approved', tripBadgeCancelPending]);
    expect(DinasTripItem.fromJson({'id': 1, 'badges': ['Trip Approved']}).badges, ['Trip Approved']);
  });

  test('an open reschedule shows who holds it', () {
    final trip = DinasTripItem.fromJson({
      'id': 'DNS/2026/11/00016',
      'badges': ['Trip Approved'],
      'transport_summary': {
        'counts': {'waiting_acceptance': 0},
        'reschedule_open': {'waiting_superior': 0, 'waiting_om': 1, 'waiting_acceptance': 0},
      },
      'hotel_summary': {
        'counts': {'waiting_acceptance': 0},
        'reschedule_open': {'waiting_superior': 1, 'waiting_om': 0, 'waiting_acceptance': 0},
      },
    });
    expect(trip.badges, ['Trip Approved', tripBadgeRescheduleLeader, tripBadgeRescheduleOm]);
  });
}
