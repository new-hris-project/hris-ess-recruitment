import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:get/get.dart' show Trans;
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';

/// Server menolak (bukan PIC-nya, sudah disubmit, diubah orang lain, jawaban wajib kosong): [message] dari server.
class OffboardingException implements Exception {
  const OffboardingException(this.message);

  final String message;

  @override
  String toString() => message;
}

Map<String, dynamic> _map(dynamic v) => v is Map ? Map<String, dynamic>.from(v) : <String, dynamic>{};
List<Map<String, dynamic>> _maps(dynamic v) => [for (final x in (v is List ? v : const [])) if (x is Map) Map<String, dynamic>.from(x)];

/// Satu item checklist (`kode`, `nama`, `wajib` = bukan "jika ada").
class ClearanceItem {
  ClearanceItem(Map<String, dynamic> j)
      : code = asString(j['kode']) ?? '',
        name = asString(j['nama']) ?? '-',
        required = j['wajib'] == true;

  final String code;
  final String name;
  final bool required;
}

/// Satu kegiatan: PIC-nya mengisi komentar lalu submit; tanggal = hari submit (HRIS).
class ClearanceActivity {
  ClearanceActivity(Map<String, dynamic> j)
      : no = asInt(j['no']) ?? 0,
        name = asString(j['kegiatan']) ?? '-',
        picRole = asString(j['pic_role']) ?? '',
        picName = asString(j['pic_name']) ?? '',
        done = asString(j['status']) == 'Done',
        comment = asString(j['comment']) ?? '',
        date = asString(j['tanggal']) ?? '',
        submittedBy = asString(j['submitted_name']) ?? asString(j['submitted_by']) ?? '',
        via = asString(j['via']) ?? '',
        items = [for (final i in _maps(j['items'])) ClearanceItem(i)];

  final int no;
  final String name;
  final String picRole;
  final String picName;
  final bool done;
  final String comment;
  final String date;
  final String submittedBy;
  final String via;
  final List<ClearanceItem> items;

  String get pic => [picRole, picName].where((x) => x.isNotEmpty).join(' · ');
}

/// Checklist exit clearance satu karyawan yang keluar (GET /offboarding/tasks).
class ClearanceSheet {
  ClearanceSheet(Map<String, dynamic> j)
      : id = asInt(j['id']) ?? 0,
        version = asInt(j['version']) ?? 1,
        nik = asString(j['employee_no']) ?? '',
        name = asString(j['full_name']) ?? '-',
        department = asString(j['bagian']) ?? '',
        position = asString(j['posisi']) ?? '',
        lastDay = asString(j['last_working_date']) ?? '',
        deadline = asString(j['deadline']) ?? '',
        progress = asString(j['progress']) ?? '',
        activities = [for (final a in _maps(j['activities'])) ClearanceActivity(a)];

  final int id;
  final int version;
  final String nik;
  final String name;
  final String department;
  final String position;
  final String lastDay;
  final String deadline;
  final String progress;
  final List<ClearanceActivity> activities;
}

/// Satu pertanyaan exit interview. [parent] + [when]: pertanyaan lanjutan, ditanya bila jawaban induk = [when]
/// (kosong = jawaban apa saja).
class InterviewQuestion {
  InterviewQuestion(Map<String, dynamic> j)
      : code = asString(j['kode']) ?? '',
        section = asInt(j['bagian_no']) ?? 0,
        sectionTitle = asString(j['bagian']) ?? '',
        text = asString(j['pertanyaan']) ?? '',
        type = asString(j['jenis']) ?? 'Text',
        choices = [for (final c in (j['pilihan'] is List ? j['pilihan'] as List : const [])) '$c'],
        required = j['wajib'] == true,
        parent = asString(j['parent']) ?? '',
        when = asString(j['kapan']) ?? '';

  final String code;
  final int section;
  final String sectionTitle;
  final String text;

  /// Single choice, Checkboxes, Text, Yes/No.
  final String type;
  final List<String> choices;
  final bool required;
  final String parent;
  final String when;

  bool get many => type == 'Checkboxes';
}

/// Exit interview yang harus diisi: [part] employee (karyawan sendiri) atau hrd (PIC HRD).
class InterviewTask {
  InterviewTask(Map<String, dynamic> j)
      : id = asInt(j['id']) ?? 0,
        version = asInt(j['version']) ?? 1,
        nik = asString(j['employee_no']) ?? '',
        name = asString(j['full_name']) ?? '-',
        title = asString(j['judul']) ?? 'FORM EXIT INTERVIEW',
        position = asString(j['jabatan']) ?? '',
        resignDate = asString(j['resign_date']) ?? '',
        part = asString(j['part']) ?? 'employee',
        questions = [for (final q in _maps(j['questions'])) InterviewQuestion(q)];

  final int id;
  final int version;
  final String nik;
  final String name;
  final String title;
  final String position;
  final String resignDate;
  final String part;
  final List<InterviewQuestion> questions;
}

/// Semua tugas exit clearance dan exit interview milik karyawan yang login.
class OffboardingTasks {
  OffboardingTasks(Map<String, dynamic> j)
      : myClearance = [for (final s in _maps(j['my_clearance'])) ClearanceSheet(s)],
        pic = [for (final s in _maps(j['pic'])) ClearanceSheet(s)],
        confirm = [for (final s in _maps(j['confirm'])) ClearanceSheet(s)],
        myInterview = [for (final s in _maps(j['my_interview'])) InterviewTask(s)],
        interview = [for (final s in _maps(j['interview'])) InterviewTask(s)];

  final List<ClearanceSheet> myClearance;
  final List<ClearanceSheet> pic;
  final List<ClearanceSheet> confirm;
  final List<InterviewTask> myInterview;
  final List<InterviewTask> interview;

  bool get isEmpty => myClearance.isEmpty && pic.isEmpty && confirm.isEmpty && myInterview.isEmpty && interview.isEmpty;
}

/// Exit clearance dan exit interview HRIS lewat api-ess (`/offboarding/...`, diteruskan ke HRIS 3200 dengan token ESS).
class ServiceOffboarding {
  static final _json = Options(contentType: 'application/json');

  static Map<String, dynamic> _body(dynamic data) => _map(data is String ? json.decode(data) : data);

  Future<OffboardingTasks> tasks() async {
    try {
      final body = _body((await ClientApi().dio.get('/offboarding/tasks', options: _json)).data);
      if (body['success'] != true) throw OffboardingException(body['message']?.toString() ?? "Couldn't load your tasks".tr);
      return OffboardingTasks(_map(body['data']));
    } on DioException catch (e) {
      throw OffboardingException(ClientApi.errorMessage(e));
    }
  }

  Future<String> _post(String path, Map<String, dynamic> data) async {
    try {
      final body = _body((await ClientApi().dio.post(path, data: data, options: _json)).data);
      if (body['success'] != true) throw OffboardingException(body['message']?.toString() ?? "Couldn't save. Try again.".tr);
      return body['message']?.toString() ?? '';
    } on DioException catch (e) {
      throw OffboardingException(ClientApi.errorMessage(e));
    }
  }

  /// PIC submit satu kegiatan dengan komentar.
  Future<String> submit(ClearanceSheet s, int activity, String comment) =>
      _post('/offboarding/clearance/${s.id}/submit', {'version': s.version, 'kegiatan_no': activity, 'comment': comment});

  /// Atasan langsung mengisi tanggal penyelesaian (yyyy-MM-dd).
  Future<String> confirm(ClearanceSheet s, String date) =>
      _post('/offboarding/clearance/${s.id}/confirm', {'version': s.version, 'completion_date': date});

  Future<String> answers(InterviewTask t, Map<String, dynamic> answers) =>
      _post('/offboarding/interview/${t.id}/answers', {'version': t.version, 'part': t.part, 'answers': answers});
}
