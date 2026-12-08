import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/controller/controller_approver.dart';

/// Catatan di form pengajuan: siapa yang akan approve (EssInfoNote, nama dari GET /approver).
/// [then] = tahap sesudah atasan ("HR checks the receipt"), [unpaid] = tambah penyetuju cuti potong gaji,
/// [suffix] = kalimat penutup ("They are notified as soon as you submit.").
class ApproverNote extends StatelessWidget {
  const ApproverNote({super.key, this.then, this.unpaid = false, this.suffix});

  final String? then;
  final bool unpaid;
  final String? suffix;

  @override
  Widget build(BuildContext context) {
    final c = ControllerApprover.to;
    return Obx(() {
      c.approver.value; // ikut berubah saat data approver selesai dimuat
      return EssInfoNote([c.flow(then: then, unpaid: unpaid), if (suffix != null) suffix!].join(' '), icon: Icons.how_to_reg_outlined);
    });
  }
}
