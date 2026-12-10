import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/offline_data/model/model_offline.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance_api.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance_online.dart';

/// Face Card dari Facecard HRIS (`GET face_card`, pengguna 10-12-2026): bukan database informance, tanpa Assessment.
void main() {
  final card = {
    'employee': {
      'nik': '9959542361',
      'nama': 'TEGUH CONTOH DUMMY',
      'nama_jabatan': 'Juru Mudi',
      'nama_lokasi': 'Kapal Bintang Sejahtera 03',
      'tgl_lahir': '1997-03-03',
      'tempat_lahir': 'Surabaya',
      'tgl_bergabung': '2010-08-01',
      'kode_tingkat_jabatan': 'A1',
      'nama_tingkat_jabatan': 'NON STAFF',
      'kode_tipe_karyawan': 'CON',
      'nama_tipe_karyawan': 'CONTRACT',
      'ptkp': 'TK/0',
    },
    'job_history': [
      {'id': '1', 'nik': '9959542361', 'tgl_awal': '2010-08-01', 'tgl_akhir': '2021-12-31', 'nama_jabatan': 'Helper', 'kode_tingkat_jabatan': 'A1', 'kode_tipe_karyawan': 'CON'},
      {'id': '2', 'nik': '9959542361', 'tgl_awal': '2022-01-01', 'tgl_akhir': null, 'nama_jabatan': 'Juru Mudi', 'kode_tingkat_jabatan': 'A2', 'kode_tipe_karyawan': 'PMN'},
    ],
    'education': [
      {'id': '9', 'nik': '9959542361', 'nama_pendidikan': 'S1', 'nama_jurusan': 'Teknik Mesin', 'nama_institusi': 'Univ', 'tahun_awal': '2015', 'tahun_akhir': '2019'}
    ],
    'experience': [
      {'id': '7', 'nik': '9959542361', 'nama_jabatan': 'Staff', 'nama_perusahaan': 'PT Lama', 'tahun_awal': '2005', 'tahun_akhir': '2010'}
    ],
    'pa': [
      {'id': '3', 'nik': '9959542361', 'year': '2024', 'performance': 'A'}
    ],
    'pdr': [
      {'id': '4', 'nik_staff': '9959542361', 'year': '2024', 'predikat': 'Ready'}
    ],
  };

  test('one Face Card from face_card/{nik} carries the HRIS Facecard data', () {
    final e = InformanceOnlineApi().cardOf('9959542361', card)!;
    expect([e.name, e.position, e.locationName, e.level, e.employmentType, e.ptkp, e.birthPlace, e.birthDate, e.joinDate],
        ['TEGUH CONTOH DUMMY', 'Juru Mudi', 'Kapal Bintang Sejahtera 03', 'A1 - NON STAFF', 'CONTRACT', 'TK/0', 'Surabaya', '1997-03-03', '2010-08-01']);
    // job history newest first, with its own job title and grade
    expect([for (final h in e.jobs) h.title], ['Juru Mudi', 'Helper']);
    expect(e.jobs.first.current, isTrue);
    expect(e.jobs.first.status, 'Gol A2 · PMN');
    expect([e.education.single.title, e.education.single.place], ['S1 · Teknik Mesin', 'Univ']);
    expect([e.experience.single.title, e.experience.single.place], ['Staff', 'PT Lama']);
    expect(e.pa, {'2024': 'A'});
    expect(e.pdr.single.predikat, 'Ready');
    // survives the copy on the phone (offline)
    expect(e.toJson()['level'], 'A1 - NON STAFF');
  });

  test('no Face Card when HRIS sends no employee', () {
    expect(InformanceOnlineApi().cardOf('X', {'employee': null}), isNull);
  });

  test('the sizes of the Face Card parts come from face_card?part=sizes, IDP and Talent from the old sizes', () {
    final s = InformanceMapper.sizes({'employees': 900, 'job_history': 2, 'pa': 40}, {'idp': 500, 'idp_images_count': 2});
    expect(s[SyncPart.employees]!.bytes, 900);
    expect(s[SyncPart.jobHistory]!.bytes, 0);
    expect(s[SyncPart.pa]!.bytes, 40);
    expect(s[SyncPart.idp]!.bytes, 500);
    expect(s[SyncPart.idpImages]!.photos, 2);
    // no Assessment package any more
    expect(SyncPart.values.map((p) => p.name), isNot(contains('assessment')));
  });
}
