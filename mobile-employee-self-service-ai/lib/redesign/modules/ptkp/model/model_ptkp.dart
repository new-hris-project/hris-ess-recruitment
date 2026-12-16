import 'package:get/get.dart' show Trans;
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

List<Map<String, dynamic>> _maps(dynamic v) => [for (final x in (v is List ? v : const [])) if (x is Map) Map<String, dynamic>.from(x)];
List<String> _texts(dynamic v) => [for (final x in (v is List ? v : const [])) if (x != null) x.toString()];
String? _text(dynamic v) => (v?.toString().trim() ?? '').isEmpty ? null : v.toString().trim();

/// Arti kode PTKP: "K/1" = Married · 1 dependant, "TK/0" = Not married · no dependants.
String ptkpMeaning(String? code) {
  final parts = (code ?? '').split('/');
  final n = parts.length == 2 ? int.tryParse(parts[1]) : null;
  if (n == null) return '';
  final married = (parts[0] == 'K' ? 'Married' : 'Not married').tr;
  final dependants = n == 0
      ? 'no dependants'.tr
      : n == 1
          ? '1 dependant'.tr
          : '@count dependants'.trWith({'count': '$n'});
  return '$married · $dependants';
}

/// Satu anggota keluarga. [id] null = anggota baru yang diisi di form.
class PtkpFamily {
  const PtkpFamily({this.id, this.relation, this.name, this.gender, this.birthPlace, this.birthDate, this.maritalStatus, this.dependant});

  final int? id;
  final String? relation;
  final String? name;

  /// "Male" / "Female" (nilai HRIS).
  final String? gender;
  final String? birthPlace;

  /// yyyy-MM-dd
  final String? birthDate;
  final String? maritalStatus;

  /// Tanggungan: "Yes" / "No".
  final String? dependant;

  factory PtkpFamily.fromJson(Map<String, dynamic> j) => PtkpFamily(
        id: asInt(j['id']),
        relation: _text(j['relation']),
        name: _text(j['name']),
        gender: _text(j['gender']),
        birthPlace: _text(j['birth_place']),
        birthDate: _text(j['birth_date']),
        maritalStatus: _text(j['marital_status']),
        dependant: _text(j['dependant']),
      );

  /// Isian kosong tidak dikirim: data lama di HRIS tetap.
  Map<String, dynamic> toJson() => {
        if (id != null) 'id': id,
        if (relation != null) 'relation': relation,
        if (name != null) 'name': name,
        if (gender != null) 'gender': gender,
        if (birthPlace != null) 'birth_place': birthPlace,
        if (birthDate != null) 'birth_date': birthDate,
        if (maritalStatus != null) 'marital_status': maritalStatus,
        if (dependant != null) 'dependant': dependant,
      };

  bool sameAs(PtkpFamily o) => toJson().toString() == o.toJson().toString();
}

/// Satu pengajuan PTKP dari ESS. HRIS: Open → Approved → Posted, atau Canceled.
class PtkpRequest {
  PtkpRequest.fromJson(Map<String, dynamic> j)
      : number = asString(j['number']) ?? '-',
        status = asString(j['status']) ?? '',
        requestDate = _text(j['request_date']),
        effectiveDate = _text(j['effective_date']),
        from = _text(j['from']),
        to = _text(j['to']),
        familyAdded = asInt(j['family_added']) ?? 0,
        familyChanged = asInt(j['family_changed']) ?? 0,
        documents = _texts(j['documents']),
        note = _text(j['note']);

  final String number;
  final String status;
  final String? requestDate;
  final String? effectiveDate;
  final String? from;
  final String? to;
  final int familyAdded;
  final int familyChanged;
  final List<String> documents;
  final String? note;

  /// Open = menunggu HR; Approved = disetujui HR, belum masuk ke data; Posted = sudah masuk ke data karyawan.
  AppStatus get appStatus => switch (status) {
        'Open' => AppStatus.pending,
        'Approved' => AppStatus.approved,
        'Posted' => AppStatus.approvedHr,
        'Canceled' => AppStatus.canceled,
        _ => AppStatus.unknown,
      };

  String? get footnote => switch (status) {
        'Open' => 'Waiting HR'.tr,
        'Approved' => 'HR is recording it in HRIS'.tr,
        'Posted' => 'Recorded in HRIS'.tr,
        'Canceled' => 'Canceled by HR. Contact HR for the reason.'.tr,
        _ => null,
      };

  String? get familyText => familyAdded + familyChanged == 0
      ? null
      : [
          if (familyAdded > 0) '@count added'.trWith({'count': '$familyAdded'}),
          if (familyChanged > 0) '@count changed'.trWith({'count': '$familyChanged'}),
        ].join(' · ');
}

/// Isi menu PTKP change (GET /ptkp_change).
class PtkpOverview {
  PtkpOverview(Map<String, dynamic> j)
      : current = _text(j['current_ptkp']),
        effectiveDate = _text(j['effective_date']),
        options = _texts(j['options']),
        relations = _texts(j['relations']),
        maritalStatuses = _texts(j['marital_statuses']),
        family = [for (final f in _maps(j['family'])) PtkpFamily.fromJson(f)],
        pendingNumber = j['pending'] is Map ? _text(j['pending']['number']) : null,
        changedForYear = _text(j['changed_for_year']),
        history = [for (final r in _maps(j['history'])) PtkpRequest.fromJson(r)],
        maxFiles = asInt(j['max_files']) ?? 3,
        maxFileMb = asInt(j['max_file_mb']) ?? 2;

  final String? current;
  final String? effectiveDate;
  final List<String> options;
  final List<String> relations;
  final List<String> maritalStatuses;
  final List<PtkpFamily> family;

  /// Nomor perubahan data yang masih diproses HR; selama ada, HRIS menolak pengajuan baru.
  final String? pendingNumber;

  /// Tahun yang PTKP-nya sudah diubah (sekali setahun); null = masih bisa mengajukan.
  final String? changedForYear;
  final List<PtkpRequest> history;
  final int maxFiles;
  final int maxFileMb;

  /// Yang bisa dipilih: semua kode selain PTKP sekarang.
  List<String> get choices => [for (final o in options) if (o != current) o];
}
