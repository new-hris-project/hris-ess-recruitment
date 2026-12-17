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
    return s.isEmpty ? 'your leader'.tr : s.map((p) => p.label).join(' ${'or'.tr} ');
  }

  /// Penyetuju perjalanan dinas: satu orang saja, atasan langsung (atasan berikutnya hanya bila itu kosong); api-ess `DinasApproverService`.
  String get tripLeader {
    final s = approver.value?.superiors ?? const [];
    return s.isEmpty ? 'your leader'.tr : s.first.label;
  }

  /// Penyetuju cuti potong gaji (hak di User Group HRIS + data scope, salah satu cukup), null bila belum di-setting atau
  /// atasan termasuk di dalamnya (atasan langsung jadi approval final). API lama hanya mengirim satu orang.
  List<ModelApproverPerson>? get unpaidApprovers {
    final a = approver.value;
    if (a == null) return null;
    final u = a.unpaidLeaveApprovers.isNotEmpty ? a.unpaidLeaveApprovers : [if (a.unpaidLeaveApprover != null) a.unpaidLeaveApprover!];
    if (u.isEmpty || a.superiors.any((s) => u.any((p) => p.nik == s.nik))) return null;
    return u;
  }

  /// "A (VP HR) or B (HR Manager)"; null = lihat [unpaidApprovers].
  String? get unpaidApproverLabel => unpaidApprovers?.map((p) => p.label).join(' ${'or'.tr} ');

  /// Kalimat alur approval untuk form dan dialog submit:
  /// "Approved by <leader>[, then <penyetuju> for the unpaid days][, then <then>]."
  String flow({String? then, bool unpaid = false}) {
    final u = unpaid ? unpaidApproverLabel : null;
    final steps = [
      'Approved by @leader'.trWith({'leader': leader}),
      if (u != null) 'then @label for the unpaid days'.trWith({'label': u}),
      if (then != null) '${'then'.tr} $then',
    ];
    return '${steps.join(', ')}.';
  }
}
