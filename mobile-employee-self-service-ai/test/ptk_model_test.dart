import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/services/service_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/widgets/ptk_widgets.dart';

/// Baris seperti `talentRequestRow` hari ini (belum ada can_approve, is_me, created_by_nama, ...).
Map<String, dynamic> row({
  String kode = 'PTK2026100005',
  String? state = 'pending',
  String createdBy = '2020040010',
  String? approvedAtA,
  String? approvedAtB,
  String? canceledBy,
  String? canceledAt,
}) =>
    {
      'kode': kode,
      'id_struktur_organisasi_detail': '77',
      'department': {'kode': '880101030000000', 'nama': 'PLANTATION ESTATE MEDAN'},
      'lokasi': {'kode': 'EM01-03', 'nama': 'Estate Medan · Rayon C'},
      'posisi': {'kode': 'JD000', 'nama': 'Field Assistant'},
      'tanggal_dibutuhkan': '2026-12-01',
      'kategori_kebutuhan': 'penggantian',
      'alasan_permohonan': 'Two field assistants resigned.',
      'jumlah_kebutuhan': '2',
      'aktif': 1,
      'state': state,
      'approvals': {'approved': [approvedAtA, approvedAtB].whereType<String>().length, 'required': 2},
      'approvers': [
        {'nik': 9900000010, 'nama': 'Hendra Gunawan', 'id_struktur_organisasi_detail': 15, 'approved_at': approvedAtA},
        {'nik': '9900000012', 'nama': null, 'id_struktur_organisasi_detail': '9', 'approved_at': approvedAtB},
      ],
      'canceled_by': canceledBy,
      'canceled_at': canceledAt,
      'created_by': createdBy,
      'created_at': '2026-10-20 14:20:00',
    };

void main() {
  group('ModelPtk.fromJson (server hari ini, field turunan)', () {
    test('approver yang belum approve: boleh approve dan cancel', () {
      final p = ModelPtk.fromJson(row(), me: '9900000012');
      expect(p.code, 'PTK2026100005');
      expect(p.idSoDetail, 77);
      expect(p.quantity, 2);
      expect(p.title, 'Field Assistant × 2');
      expect(p.category, PtkCategory.replacement);
      expect(p.neededBy, DateTime(2026, 12, 1));
      expect(p.createdAt, DateTime(2026, 10, 20, 14, 20));
      expect(p.state, PtkState.pending);
      expect(p.approvers.first.nik, '9900000010');
      expect(p.approvers.last.idSoDetail, 9);
      expect(p.me?.nik, '9900000012');
      expect(p.myRole, PtkRole.approver);
      expect(p.isMine, isFalse);
      expect(p.canApprove, isTrue);
      expect(p.canCancel, isTrue);
    });

    test('approver yang sudah approve: hanya cancel', () {
      final p = ModelPtk.fromJson(row(approvedAtB: '2026-10-21 08:00:00'), me: '9900000012');
      expect(p.approvedCount, 1);
      expect(p.remaining, 1);
      expect(p.canApprove, isFalse);
      expect(p.canCancel, isTrue);
      expect(PtkCard.footer(p, fromStructure: true), '1 of 2 · you approved Wed 21 Oct · waiting 1 more');
    });

    test('pemohon: tidak bisa approve atau cancel', () {
      final p = ModelPtk.fromJson(row(approvedAtA: '2026-10-20 08:30:00'), me: '2020040010');
      expect(p.isMine, isTrue);
      expect(p.myRole, PtkRole.requester);
      expect(p.canApprove, isFalse);
      expect(p.canCancel, isFalse);
      expect(PtkCard.footer(p), '1 of 2 approvals · Hendra Gunawan approved');
    });

    test('state tidak dikirim: diturunkan dari canceled_at dan jumlah approval', () {
      final canceled = ModelPtk.fromJson(row(state: null, canceledBy: '9900000010', canceledAt: '2026-08-12 09:00:00'), me: '2020040010');
      expect(canceled.state, PtkState.canceled);
      expect(canceled.canCancel, isFalse);
      expect(canceled.cancelerName, 'Hendra Gunawan');
      expect(PtkCard.footer(canceled), 'Cancelled by Hendra Gunawan · Wed 12 Aug');

      final approved = ModelPtk.fromJson(row(state: null, approvedAtA: '2026-09-30 10:00:00', approvedAtB: '2026-10-01 11:00:00'));
      expect(approved.state, PtkState.approved);
      expect(approved.approvedAt, DateTime(2026, 10, 1, 11));
      expect(PtkCard.footer(approved), '2 of 2 approvals · approved Thu 1 Oct');
    });

    test('field baru dari server mengalahkan turunan', () {
      final p = ModelPtk.fromJson({
        ...row(),
        'my_role': 'approver',
        'can_approve': false,
        'can_cancel': 'true',
        'created_by_nama': 'Andi Pratama',
        'canceled_by_nama': null,
        'approvers': [
          {'nik': '9900000010', 'nama': 'Hendra', 'posisi': {'kode': 'JD101', 'nama': 'Director Plantation'}, 'approved_at': null, 'is_me': true},
        ],
      }, me: 'someone-else');
      expect(p.me?.nik, '9900000010');
      expect(p.approvers.single.position?.name, 'Director Plantation');
      expect(p.canApprove, isFalse);
      expect(p.canCancel, isTrue);
      expect(p.createdByName, 'Andi Pratama');
    });

    test('baris kosong / null tidak membuat error', () {
      final p = ModelPtk.fromJson({'kode': 'PTK1', 'approvers': null, 'approvals': null, 'jumlah_kebutuhan': null, 'posisi': null});
      expect(p.quantity, 1);
      expect(p.requiredCount, 1);
      expect(p.approvers, isEmpty);
      expect(p.state, PtkState.pending);
      expect(p.title, 'Position × 1');
      expect(p.myRole, isNull);
      expect(p.canApprove, isFalse);
    });

    test('kategori', () {
      expect(PtkCategory.fromApi('penambahan'), PtkCategory.additional);
      expect(PtkCategory.fromApi('Penggantian'), PtkCategory.replacement);
      expect(PtkCategory.fromApi('lainnya'), isNull);
    });

    // Aturan approver per perusahaan (2026-11-09): approvals.required bisa 1-10.
    test('required dari server dipakai apa adanya (1-10)', () {
      final five = ModelPtk.fromJson({...row(), 'approvals': {'approved': 3, 'required': 5}});
      expect(five.requiredCount, 5);
      expect(five.remaining, 2);
      expect(five.state, PtkState.pending);
      expect(PtkCard.footer(five), startsWith('3 of 5'));
      final one = ModelPtk.fromJson({...row(state: 'approved'), 'approvals': {'approved': 1, 'required': 1}});
      expect(PtkCard.footer(one), startsWith('1 of 1 approvals'));
    });

    test('tanpa required: anggap semua approver yang tercantum', () {
      final p = ModelPtk.fromJson({...row(state: null), 'approvals': {'approved': 1}});
      expect(p.requiredCount, 2);
      expect(p.state, PtkState.pending);
    });
  });

  group('ServicePtk', () {
    test('filter: scope diabaikan server → disaring per NIK, kode ganda dibuang', () {
      final rows = ServicePtk.parseRows([
        row(kode: 'A', createdBy: 'me'),
        row(kode: 'B'),
        row(kode: 'A', createdBy: 'me'),
        {'kode': ''},
      ], me: 'me');
      expect(rows.length, 3);
      expect(ServicePtk.filter(rows, PtkScope.mine, me: 'me').map((p) => p.code), ['A']);
      expect(ServicePtk.filter(rows, PtkScope.approver, me: 'me'), isEmpty);
      final asApprover = ServicePtk.parseRows([row(kode: 'A', createdBy: 'me'), row(kode: 'B')], me: '9900000010');
      expect(ServicePtk.filter(asApprover, PtkScope.approver, me: '9900000010').map((p) => p.code), ['A', 'B']);
      expect(ServicePtk.filter(asApprover, PtkScope.approver, state: PtkState.approved, me: '9900000010'), isEmpty);
    });

    test('envelope: success false → pesan server', () {
      expect(() => ServicePtk.envelope('{"success":false,"message":"PTK needs at least 2 approvers"}'),
          throwsA(isA<PtkException>().having((e) => e.message, 'message', 'PTK needs at least 2 approvers')));
      expect(ServicePtk.envelope({'success': true, 'data': []})['data'], isEmpty);
    });
  });

  group('access & vacant', () {
    test('access dari server', () {
      final a = ModelPtkAccess.fromJson({'can_request': true, 'can_approve': 0, 'waiting_me': '2', 'kode_tingkat_jabatan': 'E1'});
      expect(a.canRequest, isTrue);
      expect(a.canApprove, isFalse);
      expect(a.waitingMe, 2);
      expect(a.fromServer, isTrue);
      expect(ModelPtkAccess.fallback.fromServer, isFalse);
    });

    test('vacant: PTK waiting dan id wajib', () {
      final v = ModelPtkVacant.fromJson({
        'id_struktur_organisasi_detail': '81',
        'posisi': {'nama': 'HRIS Officer'},
        'vacant_since': '2026-09-01',
        'pending_talent_request': 'PTK2026100003',
      })!;
      expect(v.idSoDetail, 81);
      expect(v.hasPending, isTrue);
      expect(v.vacantSince, DateTime(2026, 9, 1));
      expect(ModelPtkVacant.fromJson({'posisi': {'nama': 'x'}}), isNull);
    });
  });

  group('PtkStep.of', () {
    test('requester → approvers → Approved', () {
      final p = ModelPtk.fromJson(row(approvedAtA: '2026-10-20 08:30:00'), me: '9900000012');
      final steps = PtkStep.of(p);
      expect(steps.map((s) => s.name), ['Sent by NIK 2020040010', 'Hendra Gunawan', 'You', 'Approved']);
      expect(steps[1].role, 'Approver · NIK 9900000010');
      expect(steps[1].caption, 'Approved Tue 20 Oct · 08:30');
      expect(steps[2].state, PtkStepState.waiting);
      expect(steps.last.role, '1 more approval needed');
    });
  });

  test('long or multi-line values go under their label, short ones stay on the right', () {
    expect(PtkInfoRow.isLong('General:\n1. Pria/Wanita'), isTrue);
    expect(PtkInfoRow.isLong('Komunikasi yang baik dengan unit kerja dan atasan'), isTrue);
    expect(PtkInfoRow.isLong('D4/S1'), isFalse);
    expect(PtkInfoRow.isLong('3 years'), isFalse);
  });
}
