import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/model/model_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/widgets/mss_widgets.dart';

void main() {
  Map<String, dynamic> row(String type, {String by = '9900000013', List<Map<String, dynamic>>? timeline}) => {
        'id': '1',
        'id_dinas': 'DNS/2026/11/00008',
        'type': type,
        'nik': '9900000004',
        'nama': 'EVAN CRISTIAN SEMBIRING',
        'request_date': '2026-11-06',
        'requested_by': by,
        if (timeline != null) 'timeline': timeline,
      };

  test('a trip made for someone else knows it has another requester', () {
    expect(ModelApprovalItem.fromJson(row('dinas_request')).byOtherRequester, isTrue);
    expect(ModelApprovalItem.fromJson(row('dinas_cancellation')).byOtherRequester, isTrue);
  });

  test('a trip the traveller made, or another request type, has no other requester', () {
    expect(ModelApprovalItem.fromJson(row('dinas_request', by: '9900000004')).byOtherRequester, isFalse);
    expect(ModelApprovalItem.fromJson(row('attendance')).byOtherRequester, isFalse);
  });

  test('the card names the requester once the name is known', () {
    final a = ModelApprovalItem.fromJson(row('dinas_request'))..requesterName = 'DUMMY SEKRETARIS';
    expect(MssApprovalCard.rowsOf(a).first, ('Requester', 'DUMMY SEKRETARIS'));
    final c = ModelApprovalItem.fromJson(row('dinas_cancellation'))..requesterName = 'DUMMY SEKRETARIS';
    expect(MssApprovalCard.rowsOf(c).first, ('Requester', 'DUMMY SEKRETARIS'));
  });

  test('the activity row names the requester and the traveller', () {
    final a = ModelApprovalItem.fromJson(row('dinas_request'))..requesterName = 'DUMMY SEKRETARIS';
    expect(MssActivityRow.titleOf(a), 'DUMMY sent a business trip for EVAN');
    final c = ModelApprovalItem.fromJson(row('dinas_cancellation'))..requesterName = 'DUMMY SEKRETARIS';
    expect(MssActivityRow.titleOf(c), "DUMMY asked to cancel EVAN's trip");
    expect(MssActivityRow.titleOf(ModelApprovalItem.fromJson(row('dinas_request'))), 'The requester sent a business trip for EVAN');
    expect(MssActivityRow.titleOf(ModelApprovalItem.fromJson(row('dinas_request', by: '9900000004'))), 'EVAN sent a business trip');
  });

  test('a cancellation shows the day it was asked, not the day the trip was made', () {
    final a = ModelApprovalItem.fromJson(row('dinas_cancellation', timeline: [
      {'step': 'cancellation_requested', 'by_nik': '9900000013', 'at': '2026-11-07 13:01:30'},
    ]));
    expect(a.requestDate, '2026-11-07 13:01:30');
  });

  test('other rows keep the request date', () {
    expect(ModelApprovalItem.fromJson(row('dinas_request')).requestDate, '2026-11-06');
    expect(ModelApprovalItem.fromJson(row('dinas_cancellation')).requestDate, '2026-11-06');
  });
}
