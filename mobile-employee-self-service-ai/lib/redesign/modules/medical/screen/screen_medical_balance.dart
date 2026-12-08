import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/widgets/home_widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/controller/controller_medical.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/model/model_medical.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/screen/screen_medical.dart';

/// Controller baru tiap kali dibuka supaya saldo selalu terbaru.
void openMedicalBalance() {
  Get.delete<ControllerMedicalBalance>(force: true);
  Get.put(ControllerMedicalBalance());
  Get.to(() => const ScreenMedicalBalance());
}

/// Saldo medical per jenis, gaya sama dengan kartu Home · Medical claims: satu kartu, satu baris per jenis
/// (sisa / plafon, bar, terpakai). Plafon tidak dijumlahkan karena tiap jenis punya peruntukan sendiri.
class ScreenMedicalBalance extends StatelessWidget {
  const ScreenMedicalBalance({super.key});

  @override
  Widget build(BuildContext context) {
    final c = Get.find<ControllerMedicalBalance>();
    return Obx(() => EssScaffold(
          onRefresh: c.load,
          header: EssHeader(
            eyebrow: 'Medical'.tr,
            title: 'Medical balance'.tr,
            subtitle: 'Annual limit @value · each type has its own limit'.trWith({'value': '${DateTime.now().year}'}),
          ),
          children: [
            if (c.isLoading.value)
              const LoadingView(count: 1, itemHeight: 260)
            else if (c.failed.value)
              ErrorView(title: "Couldn't load your medical balance".tr, onRetry: c.load)
            else if (c.types.isEmpty)
              EmptyView(title: 'No medical balance yet'.tr, message: 'Your medical balance appears here once HR issues it.'.tr, icon: Icons.medical_services_outlined)
            else ...[
              EssCard(
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  for (var i = 0; i < c.types.length; i++) ...[
                    if (i > 0) ...[SizedBox(height: 12.sp), const Divider(color: appSurfaceMuted, height: 1), SizedBox(height: 12.sp)],
                    _BalanceRow(type: c.types[i]),
                  ],
                ]),
              ),
              SizedBox(height: 12.sp),
              EssInfoNote('Pending claims already use the balance. A cancelled or rejected claim gives it back.'.tr),
            ],
            SizedBox(height: 24.sp),
          ],
        ));
  }
}

/// "Outpatient · Rawat jalan   Rp 4.200.000 / 5 jt", bar sisa, lalu "Used Rp 800.000".
class _BalanceRow extends StatelessWidget {
  const _BalanceRow({required this.type});

  final ModelMedicalType type;

  @override
  Widget build(BuildContext context) {
    final total = type.totalPlafon ?? 0;
    final left = type.sisaPlafon ?? 0;
    final used = type.totalBiaya ?? (total - left);
    final parts = medicalTitle(type.name).split(' · ');
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Expanded(
          child: Text.rich(TextSpan(
            text: parts.length > 1 ? '${parts[1]} · ' : parts.first,
            style: AppText.label.copyWith(color: appInk),
            children: [if (parts.length > 1) TextSpan(text: parts.first, style: AppText.label)],
          )),
        ),
        SizedBox(width: 8.sp),
        Text.rich(TextSpan(
          text: Format.rupiah(left),
          style: AppText.label.copyWith(color: appInk, fontWeight: FontWeight.w500),
          children: [TextSpan(text: ' / ${Format.rupiahShort(total)}', style: AppText.label)],
        )),
      ]),
      SizedBox(height: 6.sp),
      EssProgressBar(ratio: total <= 0 || !type.eligible ? 0 : (left / total).toDouble()),
      SizedBox(height: 6.sp),
      Text(total <= 0 ? 'No limit issued yet'.tr : 'Used @value'.trWith({'value': Format.rupiah(used)}), style: AppText.caption),
      if (!type.eligible) ...[
        SizedBox(height: 2.sp),
        Text(_notEligible(type), style: AppText.caption.copyWith(color: appDanger)),
      ],
    ]);
  }

  /// "Not eligible · next claim from 19 Oct 2029" (interval / batas klaim template, Frame tiap 3 tahun), saldo habis,
  /// masa tunggu, khusus karyawan menikah, atau persalinan sudah sampai anak ke-max_anak.
  static String _notEligible(ModelMedicalType t) {
    final from = t.eligibleFrom == null ? null : DateFormat('d MMM y').format(t.eligibleFrom!);
    final why = switch (t.notEligibleReason) {
      'lifetime' => from == null ? null : 'next claim from @from'.trWith({'from': from}),
      'waiting' => from == null ? null : 'available from @from'.trWith({'from': from}),
      'married' => 'for married employees'.tr,
      'frequency' => from == null ? 'claim limit reached for this period'.tr : 'next claim from @from'.trWith({'from': from}),
      'empty' => 'no balance left'.tr,
      'max_children' => t.maxAnak == null ? 'child limit reached'.tr : 'covered up to child number @n'.trWith({'n': '${t.maxAnak}'}),
      _ => null,
    };
    return why == null ? 'Not eligible'.tr : 'Not eligible · @why'.trWith({'why': why});
  }
}
