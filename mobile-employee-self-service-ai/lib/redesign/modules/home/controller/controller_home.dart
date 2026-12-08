import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/model/model_dashboard.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/services/service_home.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/controller/controller_notification.dart';

class ControllerHome extends GetxController {
  final isLoading = true.obs;
  final failed = false.obs;
  final dashboard = Rxn<ModelDashboard>();

  /// Penanda request terakhir; respons dari request lama diabaikan (pola web-hris).
  int _requestId = 0;

  @override
  void onInit() {
    getDashboard();
    // Notifikasi dan libur diperbarui di belakang layar saat Home dibuka (badge lonceng, Next holiday).
    ControllerNotification.to.sync();
    super.onInit();
  }

  Future<void> getDashboard() async {
    final requestId = ++_requestId;
    if (dashboard.value == null) isLoading.value = true;
    final result = await ServiceHome().getDashboard();
    if (requestId != _requestId) return;
    if (result != null) dashboard.value = result;
    failed.value = result == null && dashboard.value == null;
    isLoading.value = false;
  }
}
