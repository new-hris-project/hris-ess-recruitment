import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/controller/controller_approver.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/services/service_remind.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/widgets/approver_note.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/controller/controller_home.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/controller/controller_medical.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/model/model_medical.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/screen/screen_medical_balance.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/screen/screen_medical_detail.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Riwayat klaim medical (canvas MedicalHistory, MedicalActions, MedicalExportConfirm).
class ScreenMedicalHistory extends StatelessWidget {
  ScreenMedicalHistory({super.key});

  final controller = findOrPutController(() => ControllerMedicalHistory());
  final home = findOrPutController(() => ControllerHome());

  void _actions(ModelMedicalClaim c) {
    EssBottomSheet.show(
      title: 'Medical claim actions'.tr,
      subtitle: '${c.medicalType ?? '-'} · ${Format.rupiah(c.paidAmount)} · ${c.appStatus.label}',
      child: Column(children: [
        EssActionRow(icon: Icons.visibility_outlined, label: 'View detail'.tr, onTap: () {
          Get.back();
          openMedicalDetail(c);
        }),
        if (c.image.isNotEmpty)
          EssActionRow(icon: Icons.receipt_long_outlined, label: c.image.length == 1 ? 'View receipt'.tr : 'View receipts (@imageCount)'.trWith({'imageCount': '${c.image.length}'}), onTap: () {
            Get.back();
            FileService.openAll(c.image);
          }),
        if (ServiceRemind.canRemind('medical', c.id, waiting: c.appStatus.isCancelable))
          RemindActionRow(type: 'medical', id: c.id!, onDone: Get.back, refresh: controller.load),
        EssActionRow(icon: Icons.cancel_outlined, label: 'Cancel request'.tr, danger: true, onTap: () {
          Get.back();
          controller.cancel(c);
        }),
      ]),
    );
  }

  static String _short(num? v) => v == null ? '-' : 'Rp @value'.trWith({'value': Format.rupiahShort(v)});

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final m = home.dashboard.value?.medical;
      final list = controller.visible;
      final groups = <String, List<ModelMedicalClaim>>{};
      for (final c in list) {
        final d = Format.parse(c.tglDokumen ?? c.createdAt);
        groups.putIfAbsent(d == null ? 'Other' : DateFormat('MMMM y').format(d), () => []).add(c);
      }
      return EssScaffold(
        onRefresh: () async {
          await controller.load();
          await home.getDashboard();
        },
        floatingAction: EssFab(label: 'New claim'.tr, onPressed: openMedicalForm),
        header: EssHeader(
          eyebrow: 'Request & submissions'.tr,
          title: 'Medical Claim'.tr,
          subtitle: 'Annual limit overview'.tr,
          actions: [EssHeaderPill(label: 'Medical balance'.tr, onTap: openMedicalBalance)],
          bottom: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            if (m != null) ...[
              Container(
                padding: EdgeInsets.only(top: 12.sp),
                decoration: const BoxDecoration(border: Border(top: BorderSide(color: appOnDarkCardLine))),
                child: Wrap(spacing: 22.sp, runSpacing: 8.sp, children: [
                  if (m.rawatJalan != null) EssHeaderStat('Outpatient left'.tr, _short(m.rawatJalan!.sisaPlafon), valueSize: 15),
                  if (m.rawatInap != null) EssHeaderStat('Inpatient left'.tr, _short(m.rawatInap!.sisaPlafon), valueSize: 15),
                ]),
              ),
              SizedBox(height: 14.sp),
            ],
            EssChipBar(labels: ControllerMedicalHistory.filters, selected: controller.filter.value, onDark: true, onSelected: (i) => controller.filter.value = i),
          ]),
        ),
        children: [
          if (controller.isLoading.value)
            const LoadingView(count: 3, itemHeight: 160)
          else if (controller.failed.value)
            ErrorView(title: "Couldn't load your claims".tr, onRetry: controller.load)
          else if (list.isEmpty)
            EmptyView(
              title: controller.filter.value == 0 ? 'No medical claims yet'.tr : 'Nothing here'.tr,
              message: 'Claim doctor visits, medicine and hospital stays.'.tr,
              icon: Icons.medical_services_outlined,
              actionLabel: 'New claim'.tr,
              onAction: openMedicalForm,
            )
          else
            for (final g in groups.entries) ...[
              EssSectionLabel(g.key),
              for (final c in g.value) _ClaimCard(claim: c, controller: controller, onMore: c.appStatus.isCancelable ? () => _actions(c) : null),
            ],
          SizedBox(height: 72.sp),
        ],
      );
    });
  }
}


/// "Company (OM)" / "Employee" dari pembayaran_muka; null kalau server tidak mengirimnya.
String? medicalPaidBy(ModelMedicalClaim c) => (c.pembayaranMuka ?? '').isEmpty ? null : (c.paidByCompany ? 'Company (OM)'.tr : 'Employee'.tr);

/// Nama jenis medical seperti canvas: "Rawat jalan · Outpatient" (nama dari server tetap, terjemahan kalau dikenal).
String medicalTitle(String? type) {
  final t = (type ?? '').trim();
  if (t.isEmpty) return 'Medical Claim'.tr;
  final name = t[0].toUpperCase() + t.substring(1).toLowerCase();
  final en = switch (t.toLowerCase()) {
    'rawat jalan' => 'Outpatient'.tr,
    'rawat inap' => 'Inpatient'.tr,
    'kacamata' => 'Glasses'.tr,
    'melahirkan' => 'Maternity'.tr,
    'gigi' || 'perawatan gigi' => 'Dental'.tr,
    _ => null,
  };
  return en == null ? name : '$name · $en';
}

class _ClaimCard extends StatelessWidget {
  const _ClaimCard({required this.claim, required this.controller, this.onMore});

  final ModelMedicalClaim claim;
  final ControllerMedicalHistory controller;
  final VoidCallback? onMore;

  @override
  Widget build(BuildContext context) {
    final s = claim.appStatus;
    final who = (claim.hubunganKeluarga ?? '').isEmpty ? 'Self'.tr : '${claim.hubunganKeluarga} · ${claim.namaPasien ?? '-'}';
    final adjusted = claim.klaimTotalPenyesuaian != null && claim.klaimTotal != null && claim.klaimTotalPenyesuaian != claim.klaimTotal;
    final applied = Format.parse(claim.createdAt);
    return EssRequestCard(
      icon: Icons.medical_services_outlined,
      iconColor: appDanger,
      iconBackground: appDangerSoft,
      title: medicalTitle(claim.medicalType),
      subtitle: [who, if (Format.parse(claim.tglDokumen) != null) 'receipt @value'.trWith({'value': DateFormat('d MMM y').format(Format.parse(claim.tglDokumen)!)})].join(' · '),
      onMore: onMore,
      onTap: () => openMedicalDetail(claim),
      rows: [
        ('Applied'.tr, applied == null ? null : DateFormat('d MMM y').format(applied)),
        ('Paid by'.tr, medicalPaidBy(claim)),
        ('Diagnosis'.tr, claim.diagnosa),
        ('Stay'.tr, claim.hari == null ? null : '${claim.hari == 1 ? '1 day'.tr : '@days days'.trWith({'days': '${claim.hari}'})}${claim.actualBiayaKamar == null ? '' : ' · ${'@value / day'.trWith({'value': Format.rupiah(claim.actualBiayaKamar)})}'}'),
        ('Amount'.tr, adjusted ? '@value (from @value2)'.trWith({'value': Format.rupiah(claim.klaimTotalPenyesuaian), 'value2': Format.rupiah(claim.klaimTotal)}) : Format.rupiah(claim.paidAmount)),
        // Tahap final medical adalah OM, bukan HR seperti modul lain.
        for (final (k, v) in claim.decidedBy.rows) (k, v?.replaceAll('(HR)', '(OM)'.tr)),
      ],
      extra: [
        if (controller.canPrint(claim))
          Padding(
            padding: EdgeInsets.only(top: 8.sp),
            child: InkWell(
              onTap: () => controller.print(claim),
              child: Padding(
                padding: EdgeInsets.symmetric(vertical: 6.sp),
                child: Row(children: [
                  Icon(Icons.print_outlined, size: 16.sp, color: appBlue),
                  SizedBox(width: 8.sp),
                  Text('Print medical (PDF)'.tr, style: AppText.label.copyWith(color: appBlue, fontWeight: FontWeight.w500)),
                ]),
              ),
            ),
          ),
      ],
      status: s,
      statusText: claim.status,
      footnote: switch (s) {
        AppStatus.rejected => claim.rejectedSuperiorReason,
        AppStatus.rejectedHr => claim.rejectedHrdReason ?? claim.rejectedSuperiorReason,
        AppStatus.canceled => claim.canceledReason,
        AppStatus.pending => 'Waiting @leader'.trWith({'leader': ControllerApprover.to.leader}),
        // OM (Office Management) memberi approval final klaim medical.
        AppStatus.approved => 'Waiting OM'.tr,
        _ => null,
      },
    );
  }
}

void openMedicalForm() {
  Get.delete<ControllerMedicalForm>(force: true);
  Get.put(ControllerMedicalForm());
  Get.to(() => const ScreenMedicalForm());
}

/// Form klaim medical (canvas MedicalForm, MedicalTypeSheet, ExpenseSheet, ImageSource).
class ScreenMedicalForm extends StatelessWidget {
  const ScreenMedicalForm({super.key});

  ControllerMedicalForm get c => Get.find<ControllerMedicalForm>();

  Future<void> _pickType() async {
    final t = await SearchPickerSheet.show<ModelMedicalType>(
      title: 'Medical type'.tr,
      subtitle: 'Balances are what is left of your yearly limit'.tr,
      items: c.types,
      label: (x) => x.name ?? '-',
      caption: (x) => [if (x.sisaPlafon != null) 'Remaining balance @value'.trWith({'value': Format.rupiah(x.sisaPlafon)}), if (x.needsRoomCost) 'asks total days & room cost'.tr else if (x.needsDays) 'asks total days'].join(' · '),
      isSelected: (x) => x.id == c.type.value?.id,
      icon: Icons.medical_services_outlined,
    );
    if (t != null) c.pickType(t);
  }

  Future<void> _pickMember() async {
    if (c.familyChoices.isEmpty) {
      CustomToast.info(c.familyDisabledReason ?? 'No family member is registered with HR'.tr);
      return;
    }
    final m = await SearchPickerSheet.show<ModelFamily>(
      title: 'Select family member'.tr,
      items: c.familyChoices,
      label: (x) => x.name ?? '-',
      caption: (x) => x.relation,
      isSelected: (x) => x.id == c.member.value?.id,
      icon: Icons.person_outline_rounded,
    );
    if (m != null) {
      c.member.value = m;
      c.errors.remove('member');
    }
  }

  Future<void> _addExpense() async {
    final t = c.type.value;
    if (t == null) {
      c.errors['type'] = 'Pick the medical type first'.tr;
      CustomToast.warning('Pick the medical type first'.tr);
      return;
    }
    final e = await EssBottomSheet.show<ExpenseDraft>(title: 'Expense detail'.tr, subtitle: 'Add one cost from your receipt'.tr, showClose: false, child: _ExpenseForm(types: t.expenses, typeName: t.name ?? 'this medical type'.tr));
    if (e != null) c.addExpense(e);
  }

  Future<void> _addImage() async {
    final s = await ImageSourceSheet.show(title: 'Upload document'.tr, subtitle: 'Photo of the medical receipt'.tr);
    if (s != null) await c.addImage(s);
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final t = c.type.value;
      final claimable = c.claimable;
      final left = t?.sisaPlafon == null ? null : t!.sisaPlafon! - claimable;
      final entitlement = c.roomEntitlement;
      return EssScaffold(
        header: EssHeader(
          leading: EssHeaderLeading.close,
          bright: true,
          eyebrow: 'Medical claim request'.tr,
          titleWidget: Text(Format.rupiah(claimable), style: AppText.hero),
          subtitle: t == null
              ? 'Pick the medical type, then add each cost.'.tr
              : [
                  if (claimable != c.total) 'Estimated claim, receipts @value'.trWith({'value': Format.rupiah(c.total)}),
                  left == null ? t.name : 'Remaining @value after this: @value2'.trWith({'value': '${t.name?.toLowerCase()}', 'value2': Format.rupiah(left)}),
                ].join(' · '),
        ),
        bottomBar: EssBottomBar(children: [EssButton(label: 'Submit request'.tr, onPressed: c.isLoading.value || c.isSubmitting.value ? null : c.submit)]),
        children: [
          if (c.isLoading.value)
            const LoadingView(count: 5, itemHeight: 60)
          else ...[
            if (c.superiorMissing) EssInfoNote(ControllerMedicalForm.superiorMissingText, icon: Icons.support_agent_outlined, top: 0, bottom: 6.sp),
            EssFormSection('General information'.tr),
            EssPickerRow(
              label: 'Medical type'.tr,
              required: true,
              value: t?.name,
              caption: t?.sisaPlafon == null ? null : 'Remaining balance @value'.trWith({'value': Format.rupiah(t!.sisaPlafon)}),
              error: c.errors['type'],
              onTap: _pickType,
            ),
            // Claim for baru muncul setelah jenis dipilih: siapa yang boleh jadi pasien ditentukan jenis medical
            if (t != null) ...[
              SizedBox(height: 12.sp),
              Text.rich(TextSpan(text: 'Claim for'.tr, style: AppText.label, children: [TextSpan(text: '\u00A0*', style: AppText.label.copyWith(color: appDanger))])),
              SizedBox(height: 8.sp),
              EssSegmented(
                labels: ['Self'.tr, 'Family'],
                selected: c.forFamily.value ? 1 : 0,
                disabled: {if (!c.canSelf) 0, if (!c.canFamily) 1},
                onChanged: (i) => c.setForFamily(i == 1),
              ),
              if (c.selfDisabledReason ?? c.familyDisabledReason case final reason?) EssInfoNote(reason),
              if (c.forFamily.value)
                EssPickerRow(
                  label: c.wifeOnly ? 'Wife'.tr : 'Family member'.tr,
                  required: true,
                  value: c.member.value?.name,
                  caption: c.member.value?.relation,
                  error: c.errors['member'],
                  onTap: _pickMember,
                )
              else if (c.errors['member'] != null)
                Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(c.errors['member']!, style: AppText.caption.copyWith(color: appDanger))),
            ],
            // Batas umur kuitansi ikut jenis medical, jadi tanggal baru bisa dipilih setelah jenis dipilih.
            if (t != null)
              EssPickerRow(
              label: 'Document date'.tr,
              required: true,
              value: c.documentDate.value == null ? null : DateFormat('EEE d MMM y').format(c.documentDate.value!),
              placeholder: 'Date on the receipt'.tr,
              error: c.errors['date'],
              onTap: () async {
                final d = await DatePickerSheet.show(title: 'Document date'.tr, initial: c.documentDate.value, firstDate: c.firstDocumentDate, lastDate: DateTime.now());
                if (d != null) {
                  c.documentDate.value = d;
                  c.errors.remove('date');
                }
              },
            ),
            if (t?.needsDays ?? false) ...[
              EssFormSection('Medical details'.tr),
              EssTextField(label: 'Total days'.tr, required: true, controller: c.totalDays, hint: '0', keyboardType: TextInputType.number, inputFormatters: [FilteringTextInputFormatter.digitsOnly], error: c.errors['days']),
              if (t!.needsRoomCost)
                EssTextField(label: 'Room cost / day'.tr, required: true, controller: c.roomCost, hint: '0', prefixText: 'Rp '.tr, keyboardType: TextInputType.number, inputFormatters: [RupiahInputFormatter()], error: c.errors['room']),
              if (entitlement != null)
                Padding(
                  padding: EdgeInsets.only(top: 6.sp),
                  child: Text('Your room entitlement: @value / day'.trWith({'value': Format.rupiah(entitlement)}), style: AppText.caption),
                ),
            ],
            if (!(t?.needsDays ?? false)) EssFormSection('Medical details'.tr),
            EssSectionLabel(
              'Medical expenses *'.tr,
              trailing: TextButton.icon(
                onPressed: _addExpense,
                icon: Icon(Icons.add_rounded, size: 16.sp, color: appBlue),
                label: Text('Add expense'.tr, style: AppText.label.copyWith(color: appBlue, fontWeight: FontWeight.w500)),
              ),
            ),
            if (c.expenses.isEmpty)
              Text('No expense yet. Add each cost from your receipt.'.tr, style: AppText.caption.copyWith(color: c.errors['expenses'] != null ? appDanger : appTextMuted))
            else
              for (var i = 0; i < c.expenses.length; i++)
                Container(
                  padding: EdgeInsets.symmetric(vertical: 10.sp),
                  decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
                  child: Row(children: [
                    Expanded(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text(c.expenses[i].type.name ?? '-', style: AppText.bodyStrong),
                        if ((c.expenses[i].description ?? '').isNotEmpty) Text(c.expenses[i].description!, style: AppText.caption),
                      ]),
                    ),
                    Text(Format.rupiah(c.expenses[i].amount), style: AppText.bodyStrong),
                    IconButton(tooltip: 'Remove expense'.tr, onPressed: () => c.removeExpense(i), icon: Icon(Icons.close_rounded, size: 18.sp, color: appTextMuted)),
                  ]),
                ),
            if (c.expenses.isNotEmpty && claimable != c.total)
              Padding(
                padding: EdgeInsets.only(top: 12.sp),
                child: EssInfoNote([
                  if (c.isProrated)
                    'Room cost @roomCost / day is above your entitlement of @entitlement / day, so the claim is prorated to @proratePercent%: @total → @prorated.'.trWith({
                      'roomCost': Format.rupiah(c.roomCostValue.value),
                      'entitlement': Format.rupiah(entitlement),
                      'proratePercent': '${c.proratePercent}',
                      'total': Format.rupiah(c.total),
                      'prorated': Format.rupiah((c.total * entitlement! / c.roomCostValue.value).round()),
                    }),
                  if (c.cappedByBalance) 'Limited by your remaining balance of @value.'.trWith({'value': Format.rupiah(t?.sisaPlafon)}),
                  'Estimated claim: @value. OM can still adjust it.'.trWith({'value': Format.rupiah(claimable)}),
                ].join(' ')),
              ),
            if (t?.needsDiagnosis ?? false)
              EssTextField(label: 'Diagnosis / remarks'.tr, required: true, controller: c.diagnosis, hint: 'Provide a brief explanation for faster processing.'.tr, maxLines: 3, error: c.errors['diagnosis']),
            EssFormSection('Supporting documents'.tr, required: true, caption: 'Upload a photo of the medical receipt'.tr),
            SizedBox(height: 10.sp),
            EssPhotoGrid(images: c.images.toList(), onAdd: _addImage, onRemove: c.removeImage),
            if (c.errors['documents'] != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(c.errors['documents']!, style: AppText.caption.copyWith(color: appDanger))),
            if (!c.superiorMissing) ApproverNote(then: 'OM (Office Management) checks the receipt and gives final approval'.tr),
          ],
        ],
      );
    });
  }
}

/// Isi sheet "Expense detail": jenis biaya, jumlah, keterangan.
class _ExpenseForm extends StatefulWidget {
  const _ExpenseForm({required this.types, required this.typeName});

  final List<ExpenseType> types;
  final String typeName;

  @override
  State<_ExpenseForm> createState() => _ExpenseFormState();
}

class _ExpenseFormState extends State<_ExpenseForm> {
  ExpenseType? _type;
  final _amount = TextEditingController();
  final _desc = TextEditingController();
  String? _typeError, _amountError;

  @override
  void dispose() {
    _amount.dispose();
    _desc.dispose();
    super.dispose();
  }

  void _save() {
    final n = Format.digits(_amount.text);
    setState(() {
      _typeError = _type == null ? 'Expense type is required'.tr : null;
      _amountError = (n == null || n == 0) ? 'Claim amount is required'.tr : null;
    });
    if (_typeError != null || _amountError != null) return;
    Get.back(result: ExpenseDraft(type: _type!, amount: n!, description: _desc.text.trim().isEmpty ? null : _desc.text.trim()));
  }

  @override
  Widget build(BuildContext context) {
    return Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Text.rich(TextSpan(text: 'Expense type'.tr, style: AppText.label, children: [TextSpan(text: '\u00A0*', style: AppText.label.copyWith(color: appDanger))])),
      SizedBox(height: 8.sp),
      if (widget.types.isEmpty)
        // Jenis biaya diatur HR per jenis medical (mst_expense). Kalau kosong, server memang tidak mengirim pilihan.
        EssInfoNote('No expense types are set up for @typeName yet, so this claim cannot be filled in. Ask HR to add them, or pick another medical type.'.trWith({'typeName': widget.typeName}))
      else
        Wrap(spacing: 6.sp, runSpacing: 6.sp, children: [
          for (final t in widget.types) EssChip(label: t.name ?? '-', selected: _type?.id == t.id, onTap: () => setState(() => _type = t)),
        ]),
      if (_typeError != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(_typeError!, style: AppText.caption.copyWith(color: appDanger))),
      EssTextField(label: 'Claim amount'.tr, required: true, controller: _amount, hint: '0', prefixText: 'Rp '.tr, keyboardType: TextInputType.number, inputFormatters: [RupiahInputFormatter()], error: _amountError),
      EssTextField(label: 'Description'.tr, controller: _desc, hint: 'Optional description...'.tr),
      SizedBox(height: 12.sp),
      Row(children: [
        Expanded(child: EssButton(label: 'Cancel'.tr, variant: EssButtonVariant.secondary, size: EssButtonSize.medium, onPressed: () => Get.back())),
        SizedBox(width: 8.sp),
        Expanded(child: EssButton(label: 'Add expense'.tr, size: EssButtonSize.medium, onPressed: _save)),
      ]),
    ]);
  }
}
