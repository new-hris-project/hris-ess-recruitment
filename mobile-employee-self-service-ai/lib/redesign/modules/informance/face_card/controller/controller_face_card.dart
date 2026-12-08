import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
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

/// Satu Face Card (canvas FaceCard…FaceCardIdp): tab Basic Info · PDR · PA · KPI · Assessment · IDP. Hanya dibaca.
class ControllerFaceCard extends GetxController {
  ControllerFaceCard(this.nik, {int tab = 0}) : tab = tab.obs;

  static const tabs = ['Basic Info', 'PDR', 'PA', 'KPI', 'Assessment', 'IDP'];
  static const kpiTab = 3;

  final String nik;
  final RxInt tab;

  /// Tab IDP: IDP PDR atau IDP Talent.
  final idpKind = ProgramKind.idp.obs;

  InformanceStore get store => InformanceStore.to;

  @override
  void onInit() {
    ever(tab, (int t) {
      if (t == idpTab) loadIdpOnline();
    });
    ever(idpKind, (_) => loadIdpOnline());
    reload();
    super.onInit();
  }

  static const idpTab = 5;

  /// Online mode: Face Card orang ini langsung dari server setiap kali dibuka (Informance selectEmployee,
  /// getUserPDR, getUserPA, getUserAssesment).
  Future<void> reload() async {
    if (!store.onlineMode.value) return;
    await Future.wait([InformanceOnline.to.loadEmployee(nik), if (tab.value == idpTab) loadIdpOnline()]);
  }

  /// Online mode: tab IDP membaca IDP / Talent dari server (sama dengan My Task).
  Future<void> loadIdpOnline() async {
    if (store.onlineMode.value) await InformanceOnline.to.load(idpKind.value, force: true);
  }
}
