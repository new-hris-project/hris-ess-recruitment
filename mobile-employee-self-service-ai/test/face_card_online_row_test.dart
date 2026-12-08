import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance_api.dart';

void main() {
  test('online employee/{nik} row (nama_lengkap, jabatan) gives the name and position, not the NIK', () {
    final e = InformanceMapper().employees(employees: [
      {'nik': '9900000011', 'nama_lengkap': 'JIMMI SETIAWAN', 'jabatan': 'Staff IT', 'nama_lokasi': 'Sugarcane Jakarta Office'},
    ]).single;
    expect(e.name, 'JIMMI SETIAWAN');
    expect(e.position, 'Staff IT');
  });

  test('sync/employee_new row (nama, nama_jabatan) still works', () {
    final e = InformanceMapper().employees(employees: [
      {'nik': '9900000008', 'nama': 'Santri Febriani', 'nama_jabatan': 'Supervisor'},
    ]).single;
    expect(e.name, 'Santri Febriani');
    expect(e.position, 'Supervisor');
  });
}
