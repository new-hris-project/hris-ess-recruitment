import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/services/service_mss_history.dart';

/// A notification about a decided team request opens its history detail, matched by type and id:
/// cuti and izin share the Leave area and their ids come from different tables.
void main() {
  Map<String, dynamic> row(String type) => {
        'id': '2',
        'request_date': '2026-12-06 11:23:25',
        'nik': '9900000008',
        'nama': 'SANTRI FEBRIANI',
        'type': type,
        'status': 'rejected',
        'timeline': [
          {'step': 'rejected', 'by_nik': 'ME', 'by_name': 'ROBI', 'at': '2026-12-06 11:27:04', 'note': 'Meeting'},
        ],
      };

  test('each history row keeps its server type', () {
    final list = ApiMssHistoryApi.parse({'success': true, 'data': [row('cuti'), row('izin')]}, MssArea.leave, me: 'ME');
    expect(list.map((h) => (h.id, h.apiType)), containsAll([('2', 'cuti'), ('2', 'izin')]));
    expect(list.firstWhere((h) => h.apiType == 'izin').caption, 'Reason: Meeting');
  });
}
