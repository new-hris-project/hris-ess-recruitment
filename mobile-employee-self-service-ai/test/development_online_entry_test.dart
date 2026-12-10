import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance_api.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance_online.dart';

// My Task Online mode: entri dari `idp_actual_new` / `talent_development_actual_new` (api-ess).
void main() {
  final mapper = InformanceMapper();

  test('IDP: pembuat entri dari created_by dan foto dari photo_urls', () {
    final d = mapper.onlineIdp(
      targets: [
        {'id': 'T1', 'idp_id': 'IDP1', 'target': 'Laporan', 'nik_staff': 'M1', 'nik_leader': 'L1', 'allow_mentee': 1},
      ],
      actuals: [
        {
          'id': 'A1',
          'idp_id': 'IDP1',
          'idp_target_id': 'T1',
          'actual_date': '2026-12-10',
          'keterangan_actual': 'isi',
          'created_by': 'M1',
          'creator_name': 'Mentee',
          'photo_urls': ['http://salah.host/api/idp_actual_photo/A1/1'],
          'idp_actual_reviews': [],
        },
      ],
    );
    final e = d.entries!.single;
    expect(e.authorNik, 'M1');
    expect(e.photos, isEmpty);
    expect(e.photoUrls, ['http://salah.host/api/idp_actual_photo/A1/1']);
    expect(e.hasPhotos, isTrue);
  });

  test('Talent: pembuat entri dari created_by', () {
    final d = mapper.onlineTalent(
      targets: [
        {'id': 'T1', 'talent_development_id': 'TD1', 'nik_staff': 'M1', 'nik_leader': 'L1'},
      ],
      actuals: [
        {'id': 'A1', 'talent_development_id': 'TD1', 'talent_development_target_id': 'T1', 'actual_date': '2026-12-10', 'deskripsi': 'x', 'created_by': 'M1', 'photo_urls': []},
      ],
    );
    expect(d.entries!.single.authorNik, 'M1');
    expect(d.entries!.single.hasPhotos, isFalse);
  });

  test('alamat foto dipakai relatif terhadap base URL aplikasi', () {
    expect(InformanceOnlineApi.photoPath('http://127.0.0.1:8201/api/idp_actual_photo/A1/2'), '/idp_actual_photo/A1/2');
    expect(InformanceOnlineApi.photoPath('https://x/api/talent_development_actual_photo/B/1'), '/talent_development_actual_photo/B/1');
  });

  test('photo_urls ikut toJson/fromJson, data lama tanpa photo_urls tetap terbaca', () {
    final e = InfEntry(id: 'A', targetId: 'T', programId: 'P', authorNik: 'M', authorName: 'n', date: DateTime(2026, 12, 10), text: 't', photoUrls: const ['u']);
    expect(InfEntry.fromJson(e.toJson()).photoUrls, ['u']);
    final old = e.toJson()..remove('photo_urls');
    expect(InfEntry.fromJson(old).photoUrls, isEmpty);
  });

  test('Review online: kualitas huruf besar dinormalkan, "Empty" = komentar saja, pembuat dari creator_nik', () {
    final d = mapper.onlineIdp(
      targets: [
        {'id': 'T1', 'idp_id': 'IDP1', 'target': 'Laporan', 'nik_staff': 'M1', 'nik_leader': 'L1', 'allow_mentee': 1},
      ],
      actuals: [
        {
          'id': 'A1',
          'idp_id': 'IDP1',
          'idp_target_id': 'T1',
          'actual_date': '2026-12-10',
          'keterangan_actual': 'isi',
          'created_by': 'M1',
          'idp_actual_reviews': [
            {'id': 'R2', 'review': 'Sangat Memuaskan', 'people_comment': 'bagus', 'creator_nik': 'L1', 'creator_name': 'Leader', 'created_at': '2026-12-10 10:00:00'},
            {'id': 'R1', 'review': 'Empty', 'people_comment': 'catatan saya', 'creator_nik': 'M1', 'creator_name': 'Mentee', 'created_at': '2026-12-10 09:00:00'},
          ],
        },
      ],
    );
    final e = d.entries!.single;
    expect(e.comments.map((c) => c.quality), [null, 'Sangat memuaskan']);
    expect(e.comments.map((c) => c.authorNik), ['M1', 'L1']);
    expect(e.quality, 'Sangat memuaskan');
    expect(e.reviewed, isTrue);
  });

  test('normalizeQuality', () {
    expect(normalizeQuality('Sangat Tidak Memuaskan'), 'Sangat tidak memuaskan');
    expect(normalizeQuality('memuaskan'), 'Memuaskan');
    expect(normalizeQuality('Empty'), isNull);
    expect(normalizeQuality(''), isNull);
    expect(normalizeQuality(null), isNull);
  });
}
