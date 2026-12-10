import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/face_card/model/model_face_card.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_online.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';

/// Pencarian Face Card (canvas FaceCardSearch): satu daftar, dicari dari nama atau jabatan.
/// Offline mode: data hasil Download. Online mode: langsung dari server setiap kali dibuka (Informance getEmpOnline).
class ControllerFaceCardSearch extends GetxController {
  InformanceStore get store => InformanceStore.to;

  final query = ''.obs;

  @override
  void onInit() {
    super.onInit();
    reload();
    ever(store.onlineMode, (_) => reload());
  }

  /// Online mode: muat daftar dari server (dibuka, tarik ke bawah, Try again).
  Future<void> reload() async {
    if (store.onlineMode.value) await InformanceOnline.to.loadEmployees();
  }

  List<InfEmployee> get results => store.searchEmployees(query.value);
}

/// Satu Face Card: tab Basic Info · PDR · PA, sama dengan Facecard HRIS (pengguna 10-12-2026: tanpa KPI, Assessment, IDP).
/// Hanya dibaca.
class ControllerFaceCard extends GetxController {
  ControllerFaceCard(this.nik, {int tab = 0}) : tab = tab.obs;

  static const tabs = ['Basic Info', 'PDR', 'PA'];

  final String nik;
  final RxInt tab;

  InformanceStore get store => InformanceStore.to;

  @override
  void onInit() {
    reload();
    super.onInit();
  }

  /// Online mode: Face Card orang ini langsung dari server setiap kali dibuka.
  Future<void> reload() async {
    if (!store.onlineMode.value) return;
    await InformanceOnline.to.loadEmployee(nik);
  }
}
