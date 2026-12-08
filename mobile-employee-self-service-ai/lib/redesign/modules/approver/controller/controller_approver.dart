import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/model/model_approver.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/services/service_approver.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Approver karyawan (GET /approver), dimuat sekali per login dan dipakai form pengajuan untuk menulis siapa yang
/// akan approve. Ikut terhapus saat logout (disposeAllControllers).
class ControllerApprover extends GetxController {
  static ControllerApprover get to => findOrPutController(() => ControllerApprover());

  final approver = Rxn<ModelApprover>();
  bool _loading = false;

  @override
  void onInit() {
    load();
    super.onInit();
  }

  Future<void> load() async {
    if (_loading || approver.value != null) return;
    _loading = true;
    approver.value = await ServiceApprover().getApprover();
    _loading = false;
  }

  /// "EVAN CRISTIAN SEMBIRING (Corp Finance Asst. Manager)", dua atasan digabung "or"; belum ada data: "your leader".
  String get leader {
    final s = approver.value?.superiors ?? const [];
    return s.isEmpty ? 'your leader'.tr : s.map((p) => p.label).join(' or ');
  }

  /// Penyetuju cuti potong gaji, null bila belum di-setting atau atasan sendiri (atasan langsung jadi approval final).
  ModelApproverPerson? get unpaidApprover {
    final a = approver.value;
    final u = a?.unpaidLeaveApprover;
    if (u == null || a!.superiors.any((s) => s.nik == u.nik)) return null;
    return u;
  }

  /// Kalimat alur approval untuk form dan dialog submit:
  /// "Approved by <leader>[, then <penyetuju> for the unpaid days][, then <then>]."
  String flow({String? then, bool unpaid = false}) {
    final u = unpaid ? unpaidApprover : null;
    final steps = [
      'Approved by @leader'.trWith({'leader': leader}),
      if (u != null) 'then @label for the unpaid days'.trWith({'label': u.label}),
      if (then != null) 'then $then',
    ];
    return '${steps.join(', ')}.';
  }
}
