import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/model/model_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/widgets/mss_widgets.dart';

/// F-D (12-12-2026): a reschedule approval in MSS is titled "Business Trip · Reschedule",
/// so the manager does not mistake it for a new trip.
void main() {
  test('reschedule card title names the reschedule', () {
    final r = ModelApprovalItem.fromReschedule({'id': 12, 'item_type': 'hotel', 'id_round': 9, 'reason': 'x'}, nama: 'TEGUH', tripId: 'DNS/2026/12/00004');
    expect(MssApprovalCompact.typeOf(r), 'Business Trip · Reschedule');
  });

  test('new trip card title stays Business Trip', () {
    final t = ModelApprovalItem(id: '1', type: 'dinas_request');
    expect(MssApprovalCompact.typeOf(t), 'Business Trip');
  });
}
