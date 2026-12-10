import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/face_card/model/model_face_card.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/services/service_informance_online.dart';

/// Data My Task saat Online mode: langsung dari server, hanya di memori (tidak disimpan ke HP).
/// InformanceStore membaca dari sini saat Online mode menyala.
class InformanceOnline extends GetxController {
  static InformanceOnline get to => Get.isRegistered<InformanceOnline>() ? Get.find<InformanceOnline>() : Get.put(InformanceOnline(), permanent: true);

  final programs = <InfProgram>[].obs;
  final targets = <InfTarget>[].obs;
  final entries = <InfEntry>[].obs;

  /// Jenis yang sedang dimuat, sudah dimuat, dan pesan gagal per jenis.
  final loading = <ProgramKind>{}.obs;
  final loaded = <ProgramKind>{}.obs;
  final errors = <ProgramKind, String>{}.obs;

  // ---- Face Card ----

  /// Daftar orang di Face Card (sync/employee_new) dan Face Card lengkap per NIK yang sudah dibuka.
  final employees = <InfEmployee>[].obs;
  final employeesLoading = false.obs;
  final employeesLoaded = false.obs;
  final employeesError = RxnString();
  final details = <String, InfEmployee>{}.obs;
  final detailLoading = <String>{}.obs;
  final detailErrors = <String, String>{}.obs;
  int _employeesRequest = 0;
  final _detailRequest = <String, int>{};

  /// Daftar orang Face Card langsung dari server, setiap kali layar pencarian dibuka.
  Future<void> loadEmployees() async {
    final id = ++_employeesRequest;
    employeesLoading.value = true;
    employeesError.value = null;
    try {
      final list = await InformanceOnlineApi.instance.employees();
      if (id != _employeesRequest) return;
      employees.value = list;
      employeesLoaded.value = true;
    } catch (e) {
      if (id != _employeesRequest) return;
      employeesError.value = '$e';
    } finally {
      if (id == _employeesRequest) employeesLoading.value = false;
    }
  }

  /// Face Card satu orang langsung dari server, setiap kali dibuka.
  Future<void> loadEmployee(String nik) async {
    final id = (_detailRequest[nik] ?? 0) + 1;
    _detailRequest[nik] = id;
    detailLoading.add(nik);
    detailErrors.remove(nik);
    try {
      final e = await InformanceOnlineApi.instance.employee(nik);
      if (_detailRequest[nik] != id) return;
      if (e == null) {
        detailErrors[nik] = 'This person is not on Face Card'.tr;
      } else {
        details[nik] = e;
      }
    } catch (e) {
      if (_detailRequest[nik] != id) return;
      detailErrors[nik] = '$e';
    } finally {
      if (_detailRequest[nik] == id) detailLoading.remove(nik);
    }
  }

  // Hasil permintaan lama (mis. setelah Online mode dimatikan lalu dinyalakan lagi) tidak menimpa yang baru.
  final _request = <ProgramKind, int>{};

  /// Muat jenis [kind] dari server. Tanpa [force] tidak dimuat ulang kalau sudah ada.
  Future<void> load(ProgramKind kind, {bool force = false}) async {
    if (!force && (loaded.contains(kind) || loading.contains(kind))) return;
    final id = (_request[kind] ?? 0) + 1;
    _request[kind] = id;
    loading.add(kind);
    errors.remove(kind);
    try {
      final d = await InformanceOnlineApi.instance.load(kind, InformanceStore.to.me);
      if (_request[kind] != id) return;
      final old = {for (final p in programs) if (p.kind == kind) p.id};
      final fresh = d.programs ?? const <InfProgram>[];
      final ids = {...old, ...fresh.map((p) => p.id)};
      programs.value = [...programs.where((p) => !ids.contains(p.id)), ...fresh];
      targets.value = [...targets.where((t) => !ids.contains(t.programId)), ...?d.targets];
      entries.value = [...entries.where((e) => !ids.contains(e.programId)), ...?d.entries];
      loaded.add(kind);
    } catch (e) {
      if (_request[kind] != id) return;
      errors[kind] = '$e';
    } finally {
      if (_request[kind] == id) loading.remove(kind);
    }
  }

  /// Lupakan semua data online (Online mode dimatikan, atau ganti user).
  void clear() {
    _request.updateAll((_, v) => v + 1);
    _employeesRequest++;
    _detailRequest.updateAll((_, v) => v + 1);
    InformanceOnlineApi.instance.clearPhotos();
    employees.clear();
    employeesLoading.value = false;
    employeesLoaded.value = false;
    employeesError.value = null;
    details.clear();
    detailLoading.clear();
    detailErrors.clear();
    programs.clear();
    targets.clear();
    entries.clear();
    loading.clear();
    loaded.clear();
    errors.clear();
  }
}
