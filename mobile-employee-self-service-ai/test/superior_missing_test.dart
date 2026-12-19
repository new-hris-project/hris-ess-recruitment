import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/attendance/model/model_attendance.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/model/model_medical.dart';

/// Karyawan tanpa atasan: form medical dan koreksi kehadiran membaca superior_missing dari API (U-22, 19-12-2026).
void main() {
  test('medical type reads superior_missing', () {
    expect(ModelMedicalType.fromJson({'id': 'MT001', 'medical_type': 'Rawat Jalan', 'superior_missing': true}).superiorMissing, true);
    expect(ModelMedicalType.fromJson({'id': 'MT001', 'medical_type': 'Rawat Jalan'}).superiorMissing, false);
  });

  test('attendance correction setting reads superior_missing', () {
    expect(ModelAttendanceCorrectionSetting.fromJson({'max_days_back': 14, 'superior_missing': true}).superiorMissing, true);
    expect(ModelAttendanceCorrectionSetting.fromJson({'max_days_back': 14}).superiorMissing, false);
  });
}
