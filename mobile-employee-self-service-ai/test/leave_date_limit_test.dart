import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/controller/controller_leave.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/model/model_leave.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  DateTime day(int n) {
    final t = DateTime.now();
    return DateTime(t.year, t.month, t.day + n);
  }

  ModelLeaveType type(Map<String, dynamic> extra) => ModelLeaveType.fromJson({'kode': 'ACT009', 'nama': 'Cuti Naik Haji', 'max_day': 45, ...extra});

  test('30 days ahead, further for a long leave of the server', () {
    final c = ControllerLeaveForm();
    expect(c.isDateAllowed(day(30)), isTrue);
    expect(c.isDateAllowed(day(31)), isFalse);
    c.pickType(type({'days_ahead': 98}));
    expect(c.isDateAllowed(day(98)), isTrue);
    expect(c.isDateAllowed(day(99)), isFalse);
    expect(c.isDateAllowed(day(-15)), isFalse);
    c.pickType(type({})); // an older server sends no days_ahead
    expect(c.isDateAllowed(day(31)), isFalse);
  });

  test('changing to a type with a shorter limit drops the days beyond it and moves the calendar back', () {
    final c = ControllerLeaveForm();
    c.pickType(type({'days_ahead': 98}));
    c.toggleDay(day(5));
    c.toggleDay(day(90));
    c.month.value = day(90);
    c.pickType(type({'days_ahead': 30}));
    expect(c.dates, [day(5)]);
    expect(c.month.value.isAfter(c.lastDate), isFalse);
  });
}
