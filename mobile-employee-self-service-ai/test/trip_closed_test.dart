import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';

/// Uji 10-12-2026 (DNS/2026/12/00011): setelah Finish trip, detail menandai trip sudah ditutup.
void main() {
  test('a finished trip carries when and by whom it was closed', () {
    final t = DinasDetail.fromJson({
      'id': 'DNS/2026/12/00011',
      'status': 'Finished',
      'finished_at': '2026-12-10 21:02:43',
      'nama_finished_by': 'TEGUH CONTOH DUMMY',
      'actual_return_date': '2026-12-10',
    });
    expect(t.isFinished, isTrue);
    expect(t.finishedAt, '2026-12-10 21:02:43');
    expect(t.finishedByName, 'TEGUH CONTOH DUMMY');
  });

  test('an open trip is not closed', () {
    final t = DinasDetail.fromJson({'id': 'DNS/2026/12/00004', 'status': 'Approved'});
    expect(t.isFinished, isFalse);
    expect(t.finishedAt, isNull);
  });

  test('the status alone also marks the trip closed', () {
    expect(DinasDetail.fromJson({'id': 'DNS/1', 'status': 'Finished'}).isFinished, isTrue);
  });
}
