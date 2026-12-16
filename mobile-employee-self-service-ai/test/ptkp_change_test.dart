import 'package:flutter_test/flutter_test.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptkp/controller/controller_ptkp.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptkp/model/model_ptkp.dart';
import 'package:mobile_employee_self_service/redesign/translations/id.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

PtkpOverview _overview() => PtkpOverview({
      'current_ptkp': 'TK/0',
      'effective_date': '2027-01-01',
      'options': ['TK/0', 'K/0', 'K/1'],
      'relations': ['Spouse', 'Child'],
      'marital_statuses': ['Nikah'],
      'family': [
        {'id': 7, 'relation': 'Spouse', 'name': 'Person Two', 'gender': 'Female', 'birth_place': null, 'birth_date': '1990-01-02', 'marital_status': null, 'dependant': ''},
      ],
      'pending': {'number': 'PDR/2026/0003', 'status': 'Open', 'is_ptkp': true},
      'history': [
        {'number': 'PDR/2026/0003', 'status': 'Open', 'request_date': '2026-12-16', 'from': 'TK/0', 'to': 'K/1', 'effective_date': '2027-01-01', 'family_added': 1, 'family_changed': 2, 'documents': ['kk.jpg'], 'note': null},
        {'number': 'PDR/2025/0001', 'status': 'Posted', 'family_added': 0},
        {'number': 'PDR/2024/0001', 'status': 'Canceled'},
      ],
      'max_files': 3,
      'max_file_mb': 2,
    });

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('the menu reads the PTKP now, the choices and the requests with their status', () {
    final d = _overview();
    expect((d.current, d.pendingNumber), ('TK/0', 'PDR/2026/0003'));
    expect(d.choices, ['K/0', 'K/1']);
    expect([for (final r in d.history) r.appStatus], [AppStatus.pending, AppStatus.approvedHr, AppStatus.canceled]);
    expect(d.history.first.footnote, 'Waiting HR');
    expect(d.history.first.familyText, '1 added · 2 changed');
    expect(d.history[1].familyText, isNull);
    expect(ptkpMeaning('TK/0'), 'Not married · no dependants');
    expect(ptkpMeaning('K/1'), 'Married · 1 dependant');
    expect(ptkpMeaning(null), '');
  });

  test('a new PTKP and the proof are required; the family is optional and only what changed is sent', () {
    final c = ControllerPtkpForm(_overview());
    expect(c.validate(), isFalse);
    expect(c.errors.keys.toSet(), {'code', 'files'});
    c.pickCode('K/1');
    c.files.add(const PtkpFile('image_picker_1.JPG', 'AAAA'));
    expect(c.validate(), isTrue);
    expect(c.toJson(), {
      'ptkp_code': 'K/1',
      'attachments': [
        {'name': 'Bukti PTKP 1.jpg', 'content': 'AAAA'},
      ],
    });

    // opened and saved without a change: still not sent
    c.family[0] = PtkpFamily.fromJson(c.family[0].toJson());
    expect(c.familyChanges, isEmpty);
    c.family[0] = PtkpFamily.fromJson({...c.family[0].toJson(), 'dependant': 'Yes'});
    c.family.add(const PtkpFamily(relation: 'Child', name: 'Person Three', gender: 'Male', birthDate: '2026-05-01'));
    c.note.text = ' Married ';
    expect(c.toJson()['family'], [
      {'id': 7, 'relation': 'Spouse', 'name': 'Person Two', 'gender': 'Female', 'birth_date': '1990-01-02', 'dependant': 'Yes'},
      {'relation': 'Child', 'name': 'Person Three', 'gender': 'Male', 'birth_date': '2026-05-01'},
    ]);
    expect(c.toJson()['note'], 'Married');
    c.onClose();
    Get.reset();
  });

  test('the texts of the menu have an Indonesian translation', () {
    for (final k in ['PTKP change', 'New request', 'New PTKP status', 'Waiting HR', 'Attach the proof of the change', 'Is this person your dependant?', 'Family data', 'Spouse', 'Child']) {
      expect(id[k], isNotNull, reason: k);
    }
  });
}
