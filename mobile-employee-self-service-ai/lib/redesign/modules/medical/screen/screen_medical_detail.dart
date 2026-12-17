import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/controller/controller_approver.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/controller/controller_medical.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/model/model_medical.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/screen/screen_medical.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

void openMedicalDetail(ModelMedicalClaim claim) => Get.to(() => ScreenMedicalDetail(claim: claim));

/// Detail klaim medical (pola sama dengan detail MSS): jumlah di header, data klaim, daftar biaya, siapa yang approve,
/// kuitansi. Tombol Cancel selama masih bisa dibatalkan, Print setelah disetujui atasan.
class ScreenMedicalDetail extends StatelessWidget {
  const ScreenMedicalDetail({super.key, required this.claim});

  final ModelMedicalClaim claim;

  static String? _date(String? v, [String pattern = 'EEE d MMM y']) {
    final d = Format.parse(v);
    return d == null ? null : DateFormat(pattern).format(d);
  }

  @override
  Widget build(BuildContext context) {
    final c = claim;
    final s = c.appStatus;
    final history = findOrPutController(() => ControllerMedicalHistory());
    final patient = (c.hubunganKeluarga ?? '').isEmpty ? 'Self'.tr : '${c.namaPasien ?? '-'} (${c.hubunganKeluarga})';
    final billed = c.billedAmount;
    final details = <(String, String?)>[
      ('Type'.tr, medicalTitle(c.medicalType)),
      ('Patient'.tr, patient),
      ('Applied'.tr, _date(c.createdAt, 'EEE d MMM y, HH:mm')),
      ('Receipt date'.tr, _date(c.tglDokumen)),
      ('Paid by'.tr, medicalPaidBy(c)),
      ('Diagnosis'.tr, c.diagnosa),
      ('Stay'.tr, c.hari == null ? null : c.hari == 1 ? '1 day'.tr : '@days days'.trWith({'days': '${c.hari}'})),
      ('Room / day'.tr, c.actualBiayaKamar == null ? null : Format.rupiah(c.actualBiayaKamar)),
      ('Entitlement'.tr, c.plafonKamar == null ? null : '@value / day'.trWith({'value': Format.rupiah(c.plafonKamar)})),
    ].where((r) => (r.$2 ?? '').trim().isNotEmpty).toList();

    return EssScaffold(
      header: EssHeader(
        bright: true,
        eyebrow: 'Medical Claim@value'.trWith({'value': (c.id ?? '').isEmpty ? '' : ' · #${c.id}'}),
        actions: [s == AppStatus.unknown ? EssBadge(label: c.status ?? '-') : StatusBadge(s)],
        titleWidget: Text(Format.rupiah(c.paidAmount), style: AppText.hero),
        subtitle: [medicalTitle(c.medicalType), patient].join(' · '),
      ),
      bottomBar: c.appStatus.isCancelable || history.canPrint(c)
          ? EssBottomBar(children: [
              if (history.canPrint(c)) EssButton(label: 'Print PDF'.tr, variant: EssButtonVariant.secondary, onPressed: () => history.print(c)),
              if (c.appStatus.isCancelable)
                EssButton(
                  label: 'Cancel request'.tr,
                  variant: EssButtonVariant.dangerOutline,
                  onPressed: () async {
                    await history.cancel(c);
                    final after = history.items.firstWhereOrNull((x) => x.id == c.id)?.status;
                    if (after != c.status) Get.back();
                  },
                ),
            ])
          : null,
      children: [
        EssSectionLabel('Details'.tr),
        for (final (k, v) in details) EssKeyValue(label: k, value: v!),
        EssSectionLabel('Expenses'.tr, trailing: Text(Format.rupiah(billed), style: AppText.bodyStrong)),
        if (c.detail.isEmpty)
          Text('No expense detail.'.tr, style: AppText.label)
        else
          for (final d in c.detail)
            Container(
              padding: EdgeInsets.symmetric(vertical: 10.sp),
              decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
              child: Row(children: [
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(d.expense ?? '-', style: AppText.bodyStrong),
                    if ((d.deskripsi ?? '').isNotEmpty) Text(d.deskripsi!, style: AppText.caption),
                  ]),
                ),
                Text(Format.rupiah(d.jumlahKlaim), style: AppText.bodyStrong),
              ]),
            ),
        SizedBox(height: 8.sp),
        EssKeyValue(label: 'On receipts'.tr, value: Format.rupiah(billed)),
        EssKeyValue(label: 'Claimed'.tr, value: Format.rupiah(c.klaimTotal)),
        if (c.klaimTotalPenyesuaian != null && c.klaimTotalPenyesuaian != c.klaimTotal) EssKeyValue(label: 'After OM check'.tr, value: Format.rupiah(c.klaimTotalPenyesuaian)),
        if (c.klaimTotal != null && c.klaimTotal! < billed)
          Padding(
            padding: EdgeInsets.only(top: 8.sp),
            child: EssInfoNote(c.isProrated
                ? 'The room cost (@roomCost / day) is above your entitlement (@entitlement / day), so the claim is prorated to @percent%: @billed → @prorated.'.trWith({
                      'roomCost': Format.rupiah(c.actualBiayaKamar),
                      'entitlement': Format.rupiah(c.plafonKamar),
                      'percent': '${(c.plafonKamar! * 100 / c.actualBiayaKamar!).floor()}',
                      'billed': Format.rupiah(billed),
                      'prorated': Format.rupiah((billed * c.plafonKamar! / c.actualBiayaKamar!).round()),
                    }) +
                    (c.klaimTotal! < (billed * c.plafonKamar! / c.actualBiayaKamar!).round() ? ' ${'It is then limited by your remaining balance.'.tr}' : '')
                : 'The claimed amount is lower than the receipts because it is limited by your remaining medical balance.'.tr),
          ),
        EssSectionLabel('Approval'.tr),
        ..._approval(c),
        if (c.image.isNotEmpty) ...[
          EssSectionLabel('Receipts'.tr),
          EssActionRow(
            icon: Icons.receipt_long_outlined,
            label: c.image.length == 1 ? 'View receipt'.tr : 'View receipts (@imageCount)'.trWith({'imageCount': '${c.image.length}'}),
            onTap: () => FileService.openAll(c.image),
          ),
        ],
        SizedBox(height: 24.sp),
      ],
    );
  }

  /// Atasan lalu OM (Office Management, approval final; di API kolom *_hrd_*): nama yang memutuskan, atau "Waiting" dengan nama atasan dari GET /approver.
  List<Widget> _approval(ModelMedicalClaim c) {
    final by = c.decidedBy;
    final s = c.appStatus;
    final leader = by.approvedSuperiorBy != null
        ? 'Approved by @approvedSuperiorBy'.trWith({'approvedSuperiorBy': '${by.approvedSuperiorBy}'})
        : by.rejectedSuperiorBy != null
            ? 'Rejected by @rejectedSuperiorBy'.trWith({'rejectedSuperiorBy': '${by.rejectedSuperiorBy}'})
            : s == AppStatus.canceled
                ? '-'
                : 'Waiting · @leader'.trWith({'leader': ControllerApprover.to.leader});
    final hr = by.approvedHrdBy != null
        ? 'Approved by @approvedHrdBy'.trWith({'approvedHrdBy': '${by.approvedHrdBy}'})
        : by.rejectedHrdBy != null
            ? 'Rejected by @rejectedHrdBy'.trWith({'rejectedHrdBy': '${by.rejectedHrdBy}'})
            : (s == AppStatus.approved ? 'Waiting · OM checks the receipt'.tr : '-');
    final reason = switch (s) {
      AppStatus.rejected || AppStatus.rejectedHr => c.rejectedHrdReason ?? c.rejectedSuperiorReason,
      AppStatus.canceled => c.canceledReason,
      _ => null,
    };
    return [
      EssKeyValue(label: 'Leader'.tr, value: leader),
      EssKeyValue(label: 'OM', value: hr),
      if ((reason ?? '').isNotEmpty) EssKeyValue(label: s == AppStatus.canceled ? 'Cancel reason'.tr : 'Reason'.tr, value: reason!),
    ];
  }
}
