import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/controller/controller_approver.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/model/model_approver.dart';

void main() {
  group('ModelDecidedBy.rows', () {
    test('cuti potong gaji: atasan lalu penyetuju final', () {
      final d = ModelDecidedBy.fromJson({'approved_by_name': 'EVAN', 'approved_final_by_name': 'ISEN', 'rejected_by_name': null});
      expect(d.rows, [('Approved by', 'EVAN, then ISEN (unpaid leave)')]);
    });

    test('cuti biasa: final sama dengan atasan tidak diulang', () {
      final d = ModelDecidedBy.fromJson({'approved_by_name': 'EVAN', 'approved_final_by_name': 'EVAN'});
      expect(d.rows, [('Approved by', 'EVAN')]);
    });

    test('medical: atasan lalu HR, reject HR', () {
      expect(ModelDecidedBy.fromJson({'approved_superior_by_name': 'EVAN', 'approved_hrd_by_name': 'SARI'}).rows, [('Approved by', 'EVAN, then SARI (HR)')]);
      expect(ModelDecidedBy.fromJson({'approved_superior_by_name': 'EVAN', 'rejected_hrd_by_name': 'SARI'}).rows, [
        ('Approved by', 'EVAN'),
        ('Rejected by', 'SARI (HR)'),
      ]);
    });

    test('transport: booked dan issued, belum diputuskan = kosong', () {
      expect(ModelDecidedBy.fromJson({'booking_by_name': 'RINA', 'issued_by_name': 'RINA'}).rows, [('Booked by', 'RINA'), ('Issued by', 'RINA')]);
      expect(ModelDecidedBy.fromJson({'approved_by_name': '  '}).rows, isEmpty);
    });
  });

  group('ControllerApprover.flow', () {
    ModelApproverPerson p(String nik, String name, String position) => ModelApproverPerson(nik: nik, name: name, position: position);

    test('belum ada data: your leader', () {
      expect(ControllerApprover().flow(then: 'HR'), 'Approved by your leader, then HR.');
    });

    test('dua atasan, potong gaji, tahap HR', () {
      final c = ControllerApprover()
        ..approver.value = ModelApprover(
          superiors: [p('1', 'EVAN', 'Manager'), p('2', 'BUDI', 'GM')],
          unpaidLeaveApprover: p('3', 'ISEN', 'VP HR'),
        );
      expect(c.flow(), 'Approved by EVAN (Manager) or BUDI (GM).');
      expect(c.flow(unpaid: true), 'Approved by EVAN (Manager) or BUDI (GM), then ISEN (VP HR) for the unpaid days.');
    });

    test('penyetuju potong gaji = atasan sendiri: tidak disebut dua kali', () {
      final c = ControllerApprover()..approver.value = ModelApprover(superiors: [p('1', 'EVAN', 'Manager')], unpaidLeaveApprover: p('1', 'EVAN', 'Manager'));
      expect(c.flow(unpaid: true), 'Approved by EVAN (Manager).');
    });

    test('beberapa penyetuju potong gaji (User Group + data scope): salah satu', () {
      final c = ControllerApprover()
        ..approver.value = ModelApprover.fromJson({
          'superiors': [{'nik': '1', 'nama': 'EVAN', 'jabatan': 'Manager'}],
          'unpaid_leave_approver': {'nik': '3', 'nama': 'ISEN', 'jabatan': 'VP HR'},
          'unpaid_leave_approvers': [{'nik': '3', 'nama': 'ISEN', 'jabatan': 'VP HR'}, {'nik': '4', 'nama': 'SARI', 'jabatan': 'Site Manager'}],
        });
      expect(c.flow(unpaid: true), 'Approved by EVAN (Manager), then ISEN (VP HR) or SARI (Site Manager) for the unpaid days.');
      expect(c.unpaidApproverLabel, 'ISEN (VP HR) or SARI (Site Manager)');
    });
  });
}
