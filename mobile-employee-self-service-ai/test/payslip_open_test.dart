import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/payslip/screen/screen_payslip.dart';
import 'package:mobile_employee_self_service/redesign/modules/payslip/services/service_payslip.dart';

/// Payslip tanpa halaman rincian (pengguna 10-12-2026): pilih bulan → Preview / Download → password → PDF.
class _FakeService extends ServicePayslip {
  _FakeService({this.result = const PayslipResult(), this.pdfError});

  final PayslipResult result;
  final String? pdfError;
  final pdfAsked = <String>[];

  @override
  Future<PayslipResult> get(int year, int month) async => result;

  @override
  Future<Uint8List> pdf(int year, int month) async {
    pdfAsked.add('$year-$month');
    if (pdfError != null) throw PayslipException(pdfError!);
    return Uint8List.fromList([37, 80, 68, 70]);
  }
}

ModelPayslip _slip(String periode) => ModelPayslip.fromJson({'periode': periode, 'total_income': 1, 'total_deduction': 0, 'total_thp': 1});

void main() {
  test('a posted month gives its PDF', () async {
    final s = _FakeService(result: PayslipResult(payslip: _slip('2026-11-15')));
    final (file, error) = await fetchPayslipFile(s, 2026, 11);
    expect(error, isNull);
    expect(file!.fileName, 'payslip-2026-11.pdf');
    expect(file.shiftedFrom(2026, 11), isFalse);
    expect(s.pdfAsked, ['2026-11']);
  });

  test('a month not posted yet gives the slip of the month before, and the PDF of that month', () async {
    final s = _FakeService(result: PayslipResult(payslip: _slip('2026-11-15')));
    final (file, error) = await fetchPayslipFile(s, 2026, 12);
    expect(error, isNull);
    expect(file!.shiftedFrom(2026, 12), isTrue);
    expect(s.pdfAsked, ['2026-11']);
  });

  test('no posted slip: the dialog shows a message and no PDF is asked', () async {
    final s = _FakeService(result: const PayslipResult(notFound: true, message: 'not found'));
    final (file, error) = await fetchPayslipFile(s, 2026, 9);
    expect(file, isNull);
    expect(error, contains('September 2026'));
    expect(s.pdfAsked, isEmpty);
  });

  test('a server error is shown as it came', () async {
    final s = _FakeService(result: const PayslipResult(message: 'Payslip is not available right now'));
    final (file, error) = await fetchPayslipFile(s, 2026, 11);
    expect(file, isNull);
    expect(error, 'Payslip is not available right now');
  });

  test('a PDF that fails keeps the dialog open with the server message', () async {
    final s = _FakeService(result: PayslipResult(payslip: _slip('2026-11-15')), pdfError: 'HRIS answered 503');
    final (file, error) = await fetchPayslipFile(s, 2026, 11);
    expect(file, isNull);
    expect(error, 'HRIS answered 503');
  });
}
