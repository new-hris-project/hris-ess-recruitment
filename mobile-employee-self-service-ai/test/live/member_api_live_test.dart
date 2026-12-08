// Cek langsung ke server: GET /team_member_attendance, /team_member_summary dan /get_trn_approval_history.
// Tidak jalan kecuali variabel di bawah diisi, jadi aman ada di repo.
//
//   ESS_NIK=<nik leader> ESS_PASSWORD=<password> MEMBER_NIK=<nik anggota tim> [MONTH=2026-10] [OTHER_NIK=<nik bukan anggota tim>] \
//     [ESS_BASE_URL=http://127.0.0.1:8000/api] flutter test test/live/member_api_live_test.dart
//
// ESS_BASE_URL: server api-ess lokal (php artisan serve). Login tetap ke server login biasa, jadi server lokal harus
// memakai database token yang sama.
import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/config/environment.dart';
import 'package:mobile_employee_self_service/redesign/helper/encription_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/services/service_member.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/services/service_mss_history.dart';

String? _env(String k) => (Platform.environment[k] ?? '').trim().isEmpty ? null : Platform.environment[k]!.trim();

/// Balasan bisa terenkripsi (sama seperti ClientApi).
String _plain(dynamic data) {
  final s = data is String ? data : jsonEncode(data);
  final t = s.trimLeft();
  if (t.startsWith('{') || t.startsWith('[')) return s;
  try {
    return decryp(s);
  } catch (_) {
    return s;
  }
}

String _short(String s, [int max = 1500]) => s.length <= max ? s : '${s.substring(0, max)} … (${s.length} chars)';

void main() {
  final nik = _env('ESS_NIK'), password = _env('ESS_PASSWORD'), member = _env('MEMBER_NIK');
  final loginSkip = nik == null || password == null ? 'Set ESS_NIK and ESS_PASSWORD to run' : null;
  final skip = loginSkip ?? (member == null ? 'Set MEMBER_NIK to run' : null);
  final month = DateTime.tryParse('${_env('MONTH') ?? DateFormat('yyyy-MM').format(DateTime.now())}-01')!;
  final today = DateTime.now();
  late Dio api;

  setUpAll(() async {
    if (loginSkip != null) return;
    final login = await Dio(BaseOptions(baseUrl: Environment.baseUrlLogin, responseType: ResponseType.plain, validateStatus: (_) => true)).post(
      '/login',
      data: jsonEncode({'nik': nik, 'password': password, 'app_name': 'ess_mobile', 'notification_id': ''}),
      options: Options(contentType: 'application/json'),
    );
    final r = jsonDecode(_plain(login.data));
    if (r['success'] != true) fail('Login failed (${login.statusCode}): ${r['message']}');
    api = Dio(BaseOptions(
      baseUrl: _env('ESS_BASE_URL') ?? Environment.baseUrl,
      responseType: ResponseType.plain,
      validateStatus: (_) => true,
      headers: {'Authorization': 'Bearer ${r['remember_token']}'},
    ));
  });

  Future<(int, String)> get(String path, Map<String, dynamic> q) async {
    final res = await api.get(path, queryParameters: q, options: Options(contentType: 'application/json'));
    final body = _plain(res.data);
    // ignore: avoid_print
    print('\nGET $path $q → HTTP ${res.statusCode}\n${_short(body)}');
    return (res.statusCode ?? 0, body);
  }

  test('team_member_attendance parses', () async {
    final current = month.year == today.year && month.month == today.month;
    final (code, body) = await get('/team_member_attendance', {
      'nik': member,
      'month': DateFormat('yyyy-MM').format(month),
      if (current) 'date': DateFormat('yyyy-MM-dd').format(today),
    });
    expect(code, 200);
    expect('${(jsonDecode(body)['data'] as Map?)?['nik']}', member,
        reason: 'spec: data.nik is the team member asked for (?nik=), not the leader who is logged in');
    final raw = (jsonDecode(body)['data'] as Map?)?['days'] as List? ?? const [];
    final m = ModelMemberMonth.fromJson(ApiMemberStatusApi.parseEnvelope(body), month);
    // ignore: avoid_print
    print('Parsed: ${m.days.length} of ${raw.length} days kept · until ${m.until} · shift ${m.shiftStart}–${m.shiftEnd} · '
        'on time ${m.onTime}, late ${m.late}, leave/trip ${m.leave}, absent ${m.absent} · rate ${(m.rate * 100).round()}% · '
        'avg in ${m.avgCheckIn} · total late ${m.totalLateMinutes} min');
    expect(m.days.length, raw.length, reason: 'every day should have a valid date and a known status');
    expect(m.days.where((d) => d.date.weekday > 5 && d.status != MemberDayStatus.holiday), isEmpty, reason: 'spec: no weekends');
    expect(m.days.every((d) => d.date.year == month.year && d.date.month == month.month), isTrue, reason: 'only days of the asked month');
    if (current) expect(m.until, isNotNull, reason: 'current month must send until');
    for (final d in m.days.where((d) => d.status == MemberDayStatus.late)) {
      expect(d.lateMinutes, greaterThan(0), reason: 'late day ${d.date} needs late_minutes');
    }
  }, skip: skip);

  test('team_member_summary parses', () async {
    final (code, body) = await get('/team_member_summary', {'nik': member, 'year': '${month.year}'});
    expect(code, 200);
    final s = ModelMemberSummary.fromJson(ApiMemberStatusApi.parseEnvelope(body));
    // ignore: avoid_print
    print('Parsed: leave ${s.leaveLeft}/${s.leaveQuota} (used ${s.leaveTaken}, pending ${s.leavePending}, next ${s.nextLeave}) · '
        'medical ${s.medicalUsed}/${s.medicalLimit} (${s.medicalClaims} claims, ${s.medicalPending} pending)');
    expect(s.leaveLeft, lessThanOrEqualTo(s.leaveQuota));
    expect(s.medicalUsed, lessThanOrEqualTo(s.medicalLimit));
  }, skip: skip);

  test('everyone listed by /team_activity is accepted by the new endpoints', () async {
    final (code, body) = await get('/team_activity', {'date': DateFormat('yyyy-MM-dd').format(today)});
    expect(code, 200);
    final team = ((jsonDecode(body)['data'] as Map?)?['team_status'] as List? ?? const []).cast<Map>();
    final niks = [for (final m in team) '${m['nik'] ?? ''}'];
    final dupes = niks.where((n) => niks.where((x) => x == n).length > 1).toSet();
    final refused = <String>[];
    for (final m in team) {
      final res = await api.get('/team_member_summary', queryParameters: {'nik': '${m['nik'] ?? ''}', 'year': '${today.year}'});
      final r = jsonDecode(_plain(res.data));
      if (r['success'] != true) refused.add('${m['nik']} · ${m['nama_lengkap']} · HTTP ${res.statusCode} · ${r['message']}');
    }
    // ignore: avoid_print
    print([
      '',
      '/team_activity: ${team.length} members, ${niks.where((n) => n.isEmpty).length} without nik, duplicate niks: ${dupes.isEmpty ? 'none' : dupes.join(', ')}',
      'Refused by /team_member_summary: ${refused.length}',
      ...refused.take(20),
    ].join('\n'));
    expect(refused, isEmpty, reason: 'both endpoints must use the same team rule');
  }, skip: loginSkip, timeout: const Timeout(Duration(minutes: 5)));

  test('get_trn_approval_history parses for every MSS area', () async {
    for (final area in MssArea.values) {
      final type = {
        for (final k in area.kinds)
          switch (k.name) {
            'leave' => 'cuti',
            'permission' => 'izin',
            'trip' => 'dinas',
            _ => k.name,
          }
      }.join(',');
      final (code, body) = await get('/get_trn_approval_history', {'type': type, 'page': 1, 'per_page': 50});
      expect(code, 200);
      final raw = (jsonDecode(body)['data'] as List? ?? const []).cast<Map>();
      final list = ApiMssHistoryApi.parse(body, area, me: nik);
      final doubled = raw.where((r) => (r['timeline'] as List? ?? const []).where((t) => t['step'] == 'sent').length > 1).length;
      // ignore: avoid_print
      print('Parsed ${area.name}: ${list.length} of ${raw.length} · meta ${jsonDecode(body)['meta']} · '
          'statuses ${{for (final h in list) h.status.name}} · timelines with "sent" twice: $doubled');
      expect(list.length, raw.length);
      expect(raw.every((r) => const ['approved', 'approved_hr', 'rejected', 'rejected_hr', 'canceled'].contains(r['status'])), isTrue,
          reason: 'spec: only decided requests, status from the list');
      expect(doubled, 0, reason: 'spec: timeline lists each step once');
    }
  }, skip: loginSkip);

  test('someone outside the team is refused', () async {
    final (code, body) = await get('/team_member_summary', {'nik': _env('OTHER_NIK'), 'year': '${month.year}'});
    expect(code, anyOf(403, 200));
    expect(() => ApiMemberStatusApi.parseEnvelope(body), throwsA(isA<MemberApiException>()), reason: 'must answer success:false');
  }, skip: skip ?? (_env('OTHER_NIK') == null ? 'Set OTHER_NIK to check the 403 rule' : null));
}
