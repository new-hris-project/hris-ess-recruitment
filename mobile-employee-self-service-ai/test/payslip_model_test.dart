import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/payslip/services/service_payslip.dart';

void main() {
  test('reads payslip_gaji data (docs/api/payslip.md)', () {
    final p = ModelPayslip.fromJson({
      'periode': '2026-10-15',
      'tanggal_posting': '2026-10-19',
      'rapel': 2,
      'total_income': 13034800,
      'total_deduction': 63540,
      'total_thp': 12971260,
      'income': [
        {'kode': 'I01', 'nama': 'Basic Salary', 'upah': 12000000},
      ],
      'deduction': [
        {'kode': 'D04', 'nama': 'PPh-21', 'upah': '63540'},
      ],
    });

    // periode, not the requested month, says which payslip came back
    expect(p.year, 2026);
    expect(p.month, 10);
    expect(p.postedAt, DateTime(2026, 10, 19));
    expect(p.rapel, 2);
    expect(p.takeHomePay, 12971260);
    expect(p.income.single.name, 'Basic Salary');
    expect(p.deduction.single.amount, 63540);
  });

  test('missing lines and totals do not throw', () {
    final p = ModelPayslip.fromJson({'periode': '2026-11-15'});
    expect(p.income, isEmpty);
    expect(p.deduction, isEmpty);
    expect(p.totalIncome, 0);
    expect(p.rapel, 0);
  });
}
