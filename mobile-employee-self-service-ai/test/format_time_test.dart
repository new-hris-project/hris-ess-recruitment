import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/helper/format.dart';

void main() {
  test('hm drops the seconds the API sends', () {
    expect(Format.hm('08:00:00'), '08:00');
    expect(Format.hm('8:05:30'), '8:05');
    expect(Format.hm('10:00'), '10:00');
    expect(Format.hm(null), '');
  });

  test('hasTime tells a date from a date with time', () {
    expect(Format.hasTime('2026-12-05'), isFalse);
    expect(Format.hasTime('2026-12-05 09:14:00'), isTrue);
    expect(Format.hasTime(null), isFalse);
  });

  test('relative shows no 00:00 for a date without time', () {
    final now = DateTime(2026, 12, 5, 21);
    expect(Format.relative(DateTime(2026, 12, 5), now: now, hasTime: false), 'Today');
    expect(Format.relative(DateTime(2026, 12, 4), now: now, hasTime: false), 'Yesterday');
    expect(Format.relative(DateTime(2026, 12, 5, 9, 14), now: now), '09:14');
    expect(Format.relative(DateTime(2026, 12, 1), now: now, hasTime: false), '1 Dec');
  });
}
