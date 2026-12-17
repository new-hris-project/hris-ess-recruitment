import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/services/service_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/widgets/ptk_widgets.dart';

// Verification of a PTK per location, between the superiors and OD (17-12-2026): rows shaped like api-ess talentRequestRow.
Map<String, dynamic> row({required String state, Map? v, Map? od, int approved = 1, String role = 'verifier', bool canVerify = false}) => {
      'kode': 'PTK2026120020',
      'state': state,
      'approvals': {'approved': approved, 'required': 1},
      'approvers': [
        {'nik': '1', 'nama': 'EKO', 'approved_at': approved == 1 ? '2026-12-17 10:00:00' : null},
      ],
      'created_by': '2',
      'created_by_nama': 'RINA',
      'created_at': '2026-12-17 09:00:00',
      'canceled_at': state == 'canceled' ? '2026-12-17 11:00:00' : null,
      'canceled_by': state == 'canceled' ? '3' : null,
      'my_role': role,
      'can_approve': canVerify,
      'can_cancel': canVerify,
      'can_verify': canVerify,
      'verification': v,
      'od': od,
    };
const people = [
  {'nik': '3', 'nama': 'NADIA'},
];
List<String> names(ModelPtk p) => PtkStep.of(p).map((s) => s.name).toList();

void main() {
  test('before the approvers approved, the verification is a later step', () {
    final p = ModelPtk.fromJson(row(state: 'pending', approved: 0, role: 'requester', v: {'status': 'not_yet', 'verifiers': people}));
    expect(p.statusLabel, 'Waiting approval');
    expect(names(p), ['Sent by RINA', 'EKO', 'Verification', 'Approved']);
    expect(PtkStep.of(p)[2].role, 'NADIA');
    expect(PtkStep.of(p)[2].state, PtkStepState.notYet);
  });

  test('waiting: the requester sees who verifies, the verifier may decide and keeps the row in the approver list', () {
    final mine = ModelPtk.fromJson(row(state: 'pending', role: 'requester', v: {'status': 'waiting', 'verifiers': people}));
    expect(mine.statusLabel, 'Waiting verification');
    expect(PtkCard.footer(mine), contains('waiting for verification by NADIA'));
    final p = ModelPtk.fromJson(row(state: 'pending', canVerify: true, v: {'status': 'waiting', 'verifiers': people}), me: '3');
    expect(p.canVerify, isTrue);
    expect(PtkStep.of(p)[2].state, PtkStepState.waiting);
    expect(ServicePtk.filter([p], PtkScope.approver, state: PtkState.pending, me: '3'), hasLength(1));
  });

  test('verified, then OD', () {
    final p = ModelPtk.fromJson(row(state: 'approved', v: {'status': 'verified', 'nik': '3', 'nama': 'NADIA', 'at': '2026-12-17 11:00:00'}, od: {'status': 'waiting'}));
    expect(p.waitingOd, isTrue);
    expect(names(p), ['Sent by RINA', 'EKO', 'Verified', 'Approved', 'OD verification']);
  });

  test('rejected at the verification ends with its reason', () {
    final p = ModelPtk.fromJson(row(state: 'canceled', v: {'status': 'rejected', 'nik': '3', 'nama': 'NADIA', 'at': '2026-12-17 11:00:00', 'catatan': 'Belum perlu'}));
    expect(p.statusLabel, 'Rejected');
    expect(names(p), ['Sent by RINA', 'EKO', 'Rejected at verification']);
    expect(PtkStep.of(p).last.caption, contains('Reason: Belum perlu'));
  });

  test('a location without verification is unchanged', () {
    final p = ModelPtk.fromJson(row(state: 'approved', od: {'status': 'waiting'}));
    expect(p.verification, isNull);
    expect(names(p), ['Sent by RINA', 'EKO', 'Approved', 'OD verification']);
  });
}
