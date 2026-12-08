import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_screening_review.dart';

/// Detail seperti `GET /screening_review/{id}` (api-ess meneruskan dari api-portal-recruitment).
Map<String, dynamic> detail({String status = 'pending', bool canDecide = true, String? decidedBy, String? alasan}) => {
      'id': 7,
      'status': status,
      'kode_candidate': 'CAND2026110001',
      'nama_kandidat': 'Rina Marpaung',
      'kode_talent_request': 'PTK2026100160',
      'posisi': 'Internal Audit Officer',
      'department': 'Internal Audit',
      'lokasi': 'Medan',
      'sent_at': '2026-11-02 09:15:00',
      'peran': 'approver',
      'can_decide': canDecide,
      'diputuskan_by': decidedBy == null ? null : '9900000004',
      'diputuskan_by_nama': decidedBy,
      'diputuskan_at': decidedBy == null ? null : '2026-11-04 10:12:00',
      'review': {
        'users': [
          {'nik': '9900000015', 'nama': 'DUMMY PTK REQUESTER', 'peran': 'requester'},
          {'nik': '9900000004', 'nama': 'EVAN CRISTIAN SEMBIRING', 'peran': 'approver'},
        ],
        'sent_by_nama': 'EVAN CRISTIAN SEMBIRING',
        'alasan': alasan,
      },
      'candidate': {'nama': 'Rina Marpaung', 'jenis_kelamin': 'P', 'usia': 29, 'domisili': 'DKI Jakarta', 'is_fresh_graduate': false, 'tahun_pengalaman': 4, 'has_cv': true},
      'pendidikan': {'jenjang': 'S1', 'institusi': 'USU', 'jurusan': 'Akuntansi', 'fakultas': 'Ekonomi', 'ipk': 3.45, 'tahun_mulai': '2015', 'tahun_selesai': '2019'},
      'pengalaman_kerja': [
        {'nama_perusahaan': 'PT Sinar Audit Nusantara', 'posisi': 'Internal Auditor', 'lokasi': 'Jakarta', 'tanggal_mulai': '2020-02', 'tanggal_selesai': '2024-06'},
      ],
      'gaji': {'saat_ini': 7500000, 'diharapkan': 9500000},
    };

void main() {
  test('the whole profile form is read (2026-11-24)', () {
    final json = detail();
    json['candidate'] = <String, Object?>{
      ...(json['candidate'] as Map<String, Object>),
      'email': 'rina@mail.com',
      'no_hp': '081234567890',
      'tanggal_lahir': '1997-05-23',
      'pendidikan_terakhir': 'S1',
      'posisi_pengalaman': 'Internal Auditor',
    };
    final d = ModelScreeningReviewDetail.fromJson(json);
    expect(d.email, 'rina@mail.com');
    expect(d.phone, '081234567890');
    expect(d.birthDate, DateTime(1997, 5, 23));
    expect(d.lastEducation, 'S1');
    expect(d.positionExperience, 'Internal Auditor');
  });

  test('an HR-sourced candidate has no application: the profile form rows stay empty', () {
    final d = ModelScreeningReviewDetail.fromJson(detail());
    expect([d.email, d.phone, d.birthDate, d.lastEducation, d.positionExperience], everyElement(isNull));
  });

  test('a pending approval I can decide', () {
    final d = ModelScreeningReviewDetail.fromJson(detail());
    expect(d.item.pending, isTrue);
    expect(d.item.canDecide, isTrue);
    expect(d.item.iAmRequester, isFalse);
    expect(d.item.ptkCode, 'PTK2026100160');
    expect(d.item.sentAt, DateTime(2026, 11, 2, 9, 15));
    expect(d.users.map((u) => u.requester), [true, false]);
    expect(d.gender, 'Female');
    expect(d.gpa, 3.45);
    expect(d.jobs.single.start, '2020-02');
    expect(d.expectedSalary, 9500000);
    expect(d.hasCv, isTrue);
  });

  test('decided by someone else: read only for every PTK user', () {
    final d = ModelScreeningReviewDetail.fromJson(
        detail(status: 'rejected', canDecide: false, decidedBy: 'DUMMY PTK REQUESTER', alasan: 'Pengalaman kurang relevan'));
    expect(d.item.status, ScreeningReviewStatus.rejected);
    expect(d.item.canDecide, isFalse);
    expect(d.item.decidedByName, 'DUMMY PTK REQUESTER');
    expect(d.reason, 'Pengalaman kurang relevan');
  });

  test('the profile form phone number is read when the API sends it, and is null when it does not', () {
    expect(ModelScreeningReviewDetail.fromJson(detail()).phone, isNull);

    final withPhone = detail();
    (withPhone['candidate'] as Map)['no_hp'] = '081234567890';
    expect(ModelScreeningReviewDetail.fromJson(withPhone).phone, '081234567890');
  });

  test('an unknown status reads as pending, missing sections stay empty', () {
    final r = ModelScreeningReviewDetail.fromJson({'id': 1, 'status': 'weird', 'nama_kandidat': 'X'});
    expect(r.item.status, ScreeningReviewStatus.pending);
    expect(r.jobs, isEmpty);
    expect(r.users, isEmpty);
    expect(r.hasCv, isFalse);
  });
}
