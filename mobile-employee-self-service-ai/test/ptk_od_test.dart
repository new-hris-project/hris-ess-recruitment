import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/widgets/ptk_widgets.dart';

// OD verification of a PTK (UAT 2026-11-30): rows shaped like api-ess talentRequestRow.
Map<String, dynamic> row({required String state, Map? od, String? canceledBy, String? canceledAt}) => {
      'kode': 'PTK2026110066',
      'state': state,
      'approvals': {'approved': 1, 'required': 1},
      'approvers': [
        {'nik': '9900000014', 'nama': 'DUMMY VP HR', 'approved_at': '2026-11-30 20:00:00'},
      ],
      'created_by': '9900000004',
      'created_by_nama': 'EVAN',
      'created_at': '2026-11-30 19:00:00',
      'canceled_by': canceledBy,
      'canceled_by_nama': canceledBy == null ? null : 'DUMMY OD',
      'canceled_at': canceledAt,
      'od': od,
    };

void main() {
  test('approved, waiting for OD', () {
    final p = ModelPtk.fromJson(row(state: 'approved', od: {'status': 'waiting'}));
    expect(p.waitingOd, isTrue);
    expect(p.statusLabel, 'Waiting OD verification');
    expect(PtkCard.footer(p), contains('waiting for OD'));
    final steps = PtkStep.of(p);
    expect(steps.map((s) => s.name).toList(), ['Sent by EVAN', 'DUMMY VP HR', 'Approved', 'OD verification']);
    expect(steps.last.state, PtkStepState.waiting);
  });

  test('verified by OD', () {
    final p = ModelPtk.fromJson(row(state: 'approved', od: {'status': 'verified', 'nik': '2099300010', 'nama': 'DUMMY OD', 'at': '2026-11-30 20:03:50'}));
    expect(p.waitingOd, isFalse);
    expect(p.statusLabel, 'Approved');
    final steps = PtkStep.of(p);
    expect(steps.last.name, 'Verified by OD');
    expect(steps.last.role, 'By DUMMY OD');
    expect(steps.last.state, PtkStepState.done);
  });

  test('rejected by OD', () {
    final p = ModelPtk.fromJson(row(
      state: 'canceled',
      canceledBy: '2099300010',
      canceledAt: '2026-11-30 20:03:54',
      od: {'status': 'rejected', 'nik': '2099300010', 'nama': 'DUMMY OD', 'at': '2026-11-30 20:03:54', 'catatan': 'Belum ada di rencana manpower'},
    ));
    expect(p.rejectedByOd, isTrue);
    expect(p.statusLabel, 'Rejected by OD');
    expect(PtkCard.footer(p), startsWith('Rejected by OD'));
    final steps = PtkStep.of(p);
    expect(steps.map((s) => s.name).toList(), ['Sent by EVAN', 'DUMMY VP HR', 'Approved', 'Rejected by OD']);
    expect(steps.last.caption, contains('Reason: Belum ada di rencana manpower'));
    expect(steps.last.state, PtkStepState.canceled);
  });

  test('closed: OD step before Closed; old row without od unchanged', () {
    final closed = ModelPtk.fromJson({...row(state: 'closed', od: {'status': 'verified', 'nama': 'DUMMY OD'}), 'closed_at': '2026-12-20 10:00:00'});
    expect(PtkStep.of(closed).map((s) => s.name).toList().sublist(2), ['Verified by OD', 'Closed']);
    final old = ModelPtk.fromJson(row(state: 'approved'));
    expect(old.od, isNull);
    expect(PtkStep.of(old).last.name, 'Approved');
  });
}
