import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_calendar.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/modules/activity/model/model_activity.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/model/model_leave.dart';
import 'package:mobile_employee_self_service/redesign/modules/leave/services/service_leave.dart';

/// GET /daily_activity?date=yyyy-MM-dd. Disalin dari lib/ess_new/activity/service/service_activity.dart.
class ServiceActivity {
  Future<List<ModelActivity>?> getDailyActivity(DateTime date) async {
    try {
      final responseApi = await ClientApi().dio.get(
            '/daily_activity',
            queryParameters: {'date': DateFormat('yyyy-MM-dd').format(date)},
            options: Options(contentType: 'application/json'),
          );
      final result = json.decode(responseApi.data);
      if (result['success'] == true) return (result['data'] as List? ?? []).map((x) => ModelActivity.fromJson(x)).toList();
      return null;
    } on DioException catch (_) {
      return null;
    }
  }

  /// GET /monthly_activity?month=yyyy-MM: tanggal yang punya aktivitas / pengajuan aktif → jenisnya (cuti, izin, attendance, ...).
  Future<Map<DateTime, List<String>>?> getMonthlyActivity(DateTime month) async {
    try {
      final responseApi = await ClientApi().dio.get(
            '/monthly_activity',
            queryParameters: {'month': DateFormat('yyyy-MM').format(month)},
            options: Options(contentType: 'application/json'),
          );
      final result = json.decode(responseApi.data);
      if (result['success'] != true) return null;
      return {
        for (final x in (result['data'] as List? ?? []))
          if (DateTime.tryParse(x['date']?.toString() ?? '') != null)
            dateOnly(DateTime.parse(x['date'].toString())): [for (final t in (x['types'] as List? ?? [])) t.toString()],
      };
    } on DioException catch (_) {
      return null;
    }
  }
}

/// Kalender aktivitas (canvas Calendar): pilih hari, lihat aktivitas hari itu.
class ControllerActivity extends GetxController {
  final month = DateTime.now().obs;
  final selected = dateOnly(DateTime.now()).obs;
  final holidays = <ModelHoliday>[].obs;
  final items = <ModelActivity>[].obs;
  final isLoading = true.obs;
  final failed = false.obs;
  int _requestId = 0;

  /// Hari yang punya aktivitas / pengajuan di bulan yang tampil (titik di kalender, seperti agenda di kalender HP).
  final marked = <DateTime, List<String>>{}.obs;
  int _monthRequestId = 0;

  @override
  void onInit() {
    loadHolidays();
    select(selected.value);
    loadMonth(month.value);
    ever(month, loadMonth);
    super.onInit();
  }

  Future<void> loadMonth(DateTime m) async {
    final requestId = ++_monthRequestId;
    final result = await ServiceActivity().getMonthlyActivity(m);
    if (requestId != _monthRequestId || result == null) return;
    marked.value = result;
  }

  Future<void> loadHolidays() async => holidays.value = await ServiceLeave().getHoliday() ?? [];

  List<DateTime> get holidayDates => holidays.map((h) => h.date).whereType<DateTime>().toList();

  ModelHoliday? get selectedHoliday => holidays.firstWhereOrNull((h) => h.date != null && sameDay(h.date!, selected.value));

  Future<void> select(DateTime day) async {
    selected.value = dateOnly(day);
    final requestId = ++_requestId;
    isLoading.value = true;
    final result = await ServiceActivity().getDailyActivity(day);
    if (requestId != _requestId) return;
    items.value = result ?? [];
    failed.value = result == null;
    isLoading.value = false;
  }
}
