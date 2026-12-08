import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/offboarding/services/service_offboarding.dart';

void main() {
  test('reads the exit clearance and exit interview tasks of HRIS (GET /offboarding/tasks)', () {
    final t = OffboardingTasks({
      'my_clearance': [],
      'pic': [
        {
          'id': 7,
          'version': 3,
          'employee_no': 'E1',
          'full_name': 'Leaver',
          'progress': '2/3',
          'deadline': '2026-12-23',
          'activities': [
            {
              'no': 2,
              'kegiatan': 'Serah Terima Dengan Bagian IT',
              'pic_role': 'Bagian IT',
              'status': 'Done',
              'comment': 'Email dihapus',
              'tanggal': '2026-12-05',
              'submitted_name': 'It Two',
              'via': 'ESS',
              'items': [
                {'kode': '2.1', 'nama': 'Email', 'wajib': true},
                {'kode': '2.2', 'nama': 'Laptop', 'wajib': false},
              ],
            },
          ],
        },
      ],
      'confirm': [],
      'my_interview': [
        {
          'id': 9,
          'version': 1,
          'part': 'employee',
          'questions': [
            {'kode': 'Q1', 'bagian_no': 1, 'bagian': 'Alasan', 'pertanyaan': 'Kenapa?', 'jenis': 'Checkboxes', 'pilihan': ['Keluarga', 'Gaji'], 'wajib': true},
            {'kode': 'Q1F', 'bagian_no': 1, 'pertanyaan': 'Sebutkan', 'jenis': 'Text', 'parent': 'Q1', 'kapan': 'Gaji'},
          ],
        },
      ],
      'interview': [],
    });
    expect(t.isEmpty, false);
    final s = t.pic.single;
    expect([s.id, s.version, s.progress], [7, 3, '2/3']);
    final a = s.activities.single;
    expect([a.no, a.done, a.comment, a.submittedBy, a.via, a.pic], [2, true, 'Email dihapus', 'It Two', 'ESS', 'Bagian IT']);
    expect(a.items.map((i) => i.required), [true, false]);
    final q = t.myInterview.single.questions;
    expect([q[0].many, q[0].choices, q[1].parent, q[1].when], [true, ['Keluarga', 'Gaji'], 'Q1', 'Gaji']);
    expect(OffboardingTasks({}).isEmpty, true);
  });
}
