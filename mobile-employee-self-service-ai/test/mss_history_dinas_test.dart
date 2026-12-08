import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/controller/controller_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/model/model_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/services/service_mss_history.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

/// Business trip baru (type dinas_request) di inbox dan riwayat approval leader.
void main() {
  Map<String, dynamic> row(String status, List<Map<String, dynamic>> timeline) => {
        'id': 'DNS/2026/11/00001',
        'request_date': '2026-11-01',
        'nik': '9900000012',
        'nama': 'Budi Santoso',
        'start_date': '2026-11-10',
        'end_date': '2026-11-12',
        'purpose': 'Test trip',
        'departure_city': ['Jakarta'],
        'arrival_city': ['Surabaya'],
        'type': 'dinas_request',
        'revision': 2,
        'status': status,
        'timeline': timeline,
      };

  const sent = {'step': 'sent', 'by_nik': '9900000012', 'by_name': 'Budi Santoso', 'at': '2026-11-01 09:00:00'};
  const leader = {'step': 'superior_approved', 'by_nik': 'ME', 'by_name': 'Leader', 'at': '2026-11-01 10:00:00'};

  group('reschedule approval', () {
    Map<String, dynamic> reschedule({String type = 'transport', Map<String, dynamic>? old, Map<String, dynamic>? fresh}) => {
          'id': 12,
          'id_dinas': 'DNS/2026/11/00001',
          'item_type': type,
          'item_id': 5,
          'id_round': 45,
          'created_by': '9900000012',
          'created_at': '2026-11-05 09:00:00',
          'reason': 'The meeting moved',
          'original_values': old ?? {'departure_at': '2026-11-20 08:00:00', 'return_at': null, 'kode_transport_type': 'AIRPLANE'},
          'requested_values': fresh ?? {'departure_at': '2026-11-22 09:30:00'},
        };

    test('a row is a trip item with old and new dates', () {
      final a = ServiceMss.rescheduleItem(reschedule(), null);
      expect(a.kind, ApprovalKind.trip);
      expect(a.isDinasReschedule, isTrue);
      expect(a.requestLabel, 'Reschedule');
      expect(a.rescheduleItem, 'Transport');
      expect(a.rescheduleFrom, contains('08:00'));
      expect(a.rescheduleTo, contains('09:30'));
      expect(a.requestReason, 'The meeting moved');
    });

    test('without the trip detail the card still shows who asked, and no trip link', () {
      final a = ServiceMss.rescheduleItem(reschedule(), null);
      expect(a.nama, '9900000012');
      expect(a.tripId, isNull);
    });

    test('a hotel shows its date range', () {
      final a = ServiceMss.rescheduleItem(reschedule(type: 'hotel', old: {'check_in': '2026-11-20', 'check_out': '2026-11-22'}, fresh: {'check_in': '2026-11-23', 'check_out': '2026-11-25'}), null);
      expect(a.rescheduleItem, 'Hotel');
      expect(a.rescheduleFrom, isNotEmpty);
      expect(a.rescheduleTo, isNotEmpty);
    });

    test('the decision sends the request id, the round and 0 or 1', () {
      final a = ServiceMss.rescheduleItem(reschedule(), null);
      expect(ServiceMss.rescheduleBody(a, approve: true), {'id': 12, 'id_round': 45, 'approve': 1});
      expect(ServiceMss.rescheduleBody(a, approve: false, reason: 'Too late'), {'id': 12, 'id_round': 45, 'approve': 0, 'reason': 'Too late'});
    });
  });

  test('inbox row is a trip that uses the dinas_request endpoints', () {
    final a = ModelApprovalItem.fromJson(row('sent', const [sent]));
    expect(a.kind, ApprovalKind.trip);
    expect(a.isDinasRequest, isTrue);
    expect(a.revision, 2);
    expect(a.route, 'Jakarta → Surabaya');
  });

  test('old dinas rows stay trips without the new endpoints', () {
    final a = ModelApprovalItem.fromJson({...row('sent', const []), 'type': 'dinas'});
    expect(a.kind, ApprovalKind.trip);
    expect(a.isDinasRequest, isFalse);
  });

  test('leader approved, waiting for Office Management', () {
    final r = ApiMssHistoryApi.fromJson(row('approved_leader', const [sent, leader]), MssArea.trip, me: 'ME');
    expect(r.status, AppStatus.approvedLeader);
    expect(r.caption, startsWith('You approved'));
    expect(r.caption, endsWith('waiting Office Management'));
    expect(r.steps.map((s) => s.label), ['Sent by Budi', 'Approved by you', 'Waiting for Office Management']);
  });

  test('rejected by Office Management after the leader approved', () {
    final r = ApiMssHistoryApi.fromJson(
      row('rejected', const [sent, leader, {'step': 'om_rejected', 'by_nik': 'OM1', 'by_name': 'Office', 'at': '2026-11-02 08:00:00', 'note': 'No budget'}]),
      MssArea.trip,
      me: 'ME',
    );
    expect(r.status, AppStatus.rejected);
    expect(r.caption, 'Reason: No budget');
    expect(r.steps.last.label, 'Rejected by Office Management');
  });

  group('trip cancellation', () {
    Map<String, dynamic> cancel(String status, List<Map<String, dynamic>> timeline) => {
          ...row(status, timeline),
          'id': '17',
          'id_dinas': 'DNS/2026/11/00001',
          'type': 'dinas_cancellation',
          'revision': 3,
          'reason': 'The meeting moved online',
        };

    const asked = {'step': 'cancellation_requested', 'by_nik': '9900000012', 'at': '2026-11-03 09:00:00', 'note': 'The meeting moved online'};

    test('is a trip in the inbox, never a medical claim', () {
      final a = ModelApprovalItem.fromJson(cancel('pending', const [asked]));
      expect(a.kind, ApprovalKind.trip);
      expect(a.isDinasCancellation, isTrue);
      expect(a.isDinasRequest, isFalse);
      expect(a.requestLabel, 'Cancellation');
      expect(a.requestReason, 'The meeting moved online');
    });

    test('a new trip and an old trip keep their own labels', () {
      expect(ModelApprovalItem.fromJson(row('sent', const [])).requestLabel, 'New trip');
      expect(ModelApprovalItem.fromJson({...row('sent', const []), 'type': 'dinas'}).requestLabel, isNull);
    });

    test('the full trip opens by the trip id, not the request id', () {
      expect(ModelApprovalItem.fromJson(cancel('pending', const [])).tripId, 'DNS/2026/11/00001');
      expect(ModelApprovalItem.fromJson(row('sent', const [])).tripId, 'DNS/2026/11/00001');
      expect(ModelApprovalItem.fromJson({...row('sent', const []), 'type': 'dinas'}).tripId, isNull);
    });

    test('the decision sends the request id and the trip revision', () {
      final a = ModelApprovalItem.fromJson(cancel('pending', const []));
      expect(ServiceMss.cancellationBody(a), {'id': 17, 'revision': 3});
      expect(ServiceMss.cancellationBody(a, 'Trip still needed'), {'id': 17, 'revision': 3, 'reason': 'Trip still needed'});
    });

    test('history reads the decision', () {
      final r = ApiMssHistoryApi.fromJson(
        cancel('rejected', const [asked, {'step': 'cancellation_rejected', 'by_nik': 'ME', 'at': '2026-11-03 10:00:00', 'note': 'Trip still needed'}]),
        MssArea.trip,
        me: 'ME',
      );
      expect(r.status, AppStatus.rejected);
      expect(r.type, 'Cancellation · Jakarta → Surabaya');
      expect(r.caption, 'Reason: Trip still needed');
      expect(r.steps.map((s) => s.label), ['Sent by Budi', 'Rejected by you']);
    });

    test('a not available answer is its own step, not a second approval', () {
      final r = ApiMssHistoryApi.fromJson(
        cancel('om_denied', const [
          asked,
          {'step': 'cancellation_approved', 'by_nik': 'ME', 'at': '2026-11-03 10:00:00', 'note': null},
          {'step': 'cancellation_om_denied', 'by_nik': 'OM1', 'at': '2026-11-04 10:00:00', 'note': 'The agent refused'},
        ]),
        MssArea.trip,
        me: 'ME',
      );
      expect(r.status, AppStatus.approved);
      expect(r.caption, startsWith('You approved'));
      expect(r.steps.map((s) => s.label), ['Sent by Budi', 'Approved by you', 'Office Management could not cancel']);
      expect(r.steps.last.note, 'The agent refused');
    });
  });
}
