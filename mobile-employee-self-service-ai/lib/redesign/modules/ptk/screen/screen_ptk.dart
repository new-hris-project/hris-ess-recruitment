import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/controller/controller_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/controller/controller_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/screen/screen_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/services/service_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/widgets/ptk_widgets.dart';

ControllerPtk get _c => ControllerPtk.to;

void openPtkList() {
  Get.to(() => const ScreenPtkList());
  _c.load();
}

void openPtkDetail(ModelPtk p) => Get.to(() => ScreenPtkDetail(code: p.code, initial: p), preventDuplicates: false);

/// New PTK: pilih dulu jenisnya. Staf untuk kursi kosong struktur, atau magang (di luar struktur, ditempatkan di unit
/// pemohon). Setelah terkirim: dialog sukses, lalu kembali ke daftar PTK dengan PTK baru di paling atas.
Future<void> openPtkNew() async {
  final kind = await EssBottomSheet.show<String>(
    title: 'New PTK'.tr,
    subtitle: 'What do you need?'.tr,
    child: Column(children: [
      EssActionRow(
        icon: Icons.work_outline_rounded,
        label: 'PKWTT'.tr,
        caption: 'Permanent staff for a seat in your structure that no one holds'.tr,
        onTap: () => Get.back(result: 'staff'),
      ),
      EssActionRow(
        icon: Icons.school_outlined,
        label: 'PKWT'.tr,
        caption: 'Contract or intern, outside the structure, placed in your unit'.tr,
        showDivider: false,
        onTap: () => Get.back(result: 'intern'),
      ),
    ]),
  );
  if (kind == 'staff') await _openStaff();
  if (kind == 'intern') await _openIntern();
}

/// PTK magang: unit pemohon (biasanya satu, lebih dari satu dipilih dulu) → form magang.
Future<void> _openIntern() async {
  LoadingDialog.show(message: 'Loading your unit...'.tr);
  final List<ModelPtkVacant> units;
  try {
    units = await ServicePtk().internUnits();
  } on PtkException catch (e) {
    CustomToast.error(e.message);
    return;
  } finally {
    LoadingDialog.hide();
  }
  if (units.isEmpty) {
    await ConfirmDialog.info(title: "Can't request an intern".tr, message: 'You hold no position in the structure that may request PTK.'.tr, type: ConfirmType.warning);
    return;
  }
  final unit = units.length == 1
      ? units.first
      : await SearchPickerSheet.show<ModelPtkVacant>(
          title: 'Intern joins'.tr,
          subtitle: 'Pick one of your positions'.tr,
          items: units,
          label: (u) => u.positionName,
          caption: (u) => [u.department?.name, u.location?.name].whereType<String>().join(' · '),
          isSelected: (_) => false,
          icon: Icons.apartment_outlined,
        );
  if (unit == null) return;
  Get.delete<ControllerPtkForm>(force: true);
  Get.put(ControllerPtkForm(unit));
  final r = await Get.to<Object>(() => const ScreenPtkForm());
  if (r is ModelPtk) _c.added(r);
}

/// Posisi magang: salah satu posisi di bawah unit pemohon di struktur (tidak diketik sendiri).
Future<void> _pickInternPosition(ControllerPtkForm c) async {
  if (c.internPositionsLoading.value) return;
  if (c.internPositions.isEmpty) {
    await ConfirmDialog.info(
      title: 'No position below you'.tr,
      message: 'There is no position under @positionName in the structure, so an intern cannot be placed. Ask HR to complete the structure.'.trWith({'positionName': c.vacant.positionName}),
      type: ConfirmType.warning,
    );
    return;
  }
  final p = await SearchPickerSheet.show<ModelPtkInternPosition>(
    title: 'Intern position'.tr,
    subtitle: 'Positions below you in the structure'.tr,
    items: c.internPositions,
    label: (x) => x.positionName,
    caption: (x) => ['Level @level'.trWith({'level': '${x.level}'}), x.department?.name, x.location?.name].whereType<String>().join(' · '),
    isSelected: (x) => x.idSoDetail == c.internPosition.value?.idSoDetail,
    icon: Icons.badge_outlined,
  );
  if (p != null) c.pickInternPosition(p);
}

/// PTK staf: langkah 1 (kursi kosong) → langkah 2 (form).
Future<void> _openStaff() async {
  Get.delete<ControllerPtkVacant>(force: true);
  Get.put(ControllerPtkVacant());
  final sent = await Get.to<ModelPtk>(() => const ScreenPtkVacant());
  if (sent == null) return;
  _c.added(sent);
}

Future<void> _openForm(ModelPtkVacant v) async {
  Get.delete<ControllerPtkForm>(force: true);
  Get.put(ControllerPtkForm(v));
  // ModelPtk = terkirim, false = Cancel (tutup alur), null = kembali ke langkah 1 (Change / back).
  final r = await Get.to<Object>(() => const ScreenPtkForm());
  if (r is ModelPtk) {
    Get.back(result: r);
  } else if (r == false) {
    Get.back();
  }
}

/// Tanpa "All": status selalu dipilih (default Waiting approval) supaya daftar tidak campur.
const _chips = <PtkState>[PtkState.pending, PtkState.approved, PtkState.closed, PtkState.canceled];

/// Daftar PTK (canvas PtkList; PtkListClosed = user tanpa hak approve: tanpa "From your structure").
class ScreenPtkList extends StatelessWidget {
  const ScreenPtkList({super.key});

  @override
  Widget build(BuildContext context) {
    final c = _c;
    return Obx(() {
      final a = c.access.value;
      final canApprove = c.canApprove;
      final structure = c.structure;
      final firstTab = c.state.value == PtkState.pending;
      final reviews = ControllerScreeningReview.to;
      return EssScaffold(
        onRefresh: () => Future.wait([c.load(), reviews.load()]),
        header: EssHeader(
          eyebrow: 'Manager Self Service'.tr,
          titleWidget: Text('PTK', style: AppText.display.copyWith(fontSize: 32.sp)),
          subtitle: 'Permintaan Tenaga Kerja · staff requests'.tr,
          bottom: EssChipBar(
            labels: [for (final s in _chips) s.label],
            selected: _chips.indexOf(c.state.value ?? PtkState.pending),
            onDark: true,
            onSelected: (i) => c.pickState(_chips[i]),
          ),
        ),
        bottomBar: c.canRequest ? EssBottomBar(children: [EssButton(label: 'New PTK'.tr, icon: Icons.add_rounded, onPressed: openPtkNew)]) : null,
        children: [
          if (c.isLoading.value || a == null)
            const LoadingView(count: 3, itemHeight: 140)
          else if (c.error.value != null && c.mine.isEmpty && structure.isEmpty)
            ErrorView(title: "Couldn't load PTK".tr, message: c.error.value!, onRetry: c.load)
          else ...[
            // Kandidat yang menunggu keputusan saya tampil di semua chip: PTK-nya biasanya sudah Approved
            if (reviews.pending.isNotEmpty) ...[
              // Approval 1 yang sudah approve tetap di daftar ini (menunggu approval 2), jadi hitungan hanya tampil bila
              // masih ada yang menunggu keputusan saya.
              EssSectionLabel(
                  reviews.pendingCount > 0
                      ? 'Candidates waiting for you · @pendingCount'.trWith({'pendingCount': '${reviews.pendingCount}'})
                      : 'Candidate approvals'.tr,
                  caps: true),
              Padding(
                padding: EdgeInsets.only(bottom: 10.sp),
                child: Text('HR passed their screening. The first of the users to approve or reject decides.'.tr, style: AppText.caption),
              ),
              for (final r in reviews.pending) ScreeningReviewCard(item: r, onTap: () => openScreeningReview(r.id)),
            ],
            EssSectionLabel('My requests'.tr, caps: true),
            if (c.mine.isEmpty)
              EmptyView(
                title: firstTab ? 'No PTK waiting approval'.tr : 'Nothing here'.tr,
                message: firstTab
                    ? (c.canRequest ? 'Need someone for a vacant position below you? Tap New PTK.'.tr : 'PTKs you send show here.'.tr)
                    : 'No PTK of yours with this status.'.tr,
                icon: Icons.person_add_alt_1_outlined,
              )
            else
              for (final p in c.mine) PtkCard(item: p, onTap: () => openPtkDetail(p), waitingCandidates: reviews.waitingFor(p.code)),
            if (canApprove) ...[
              EssSectionLabel(structure.isEmpty ? 'From your structure'.tr : 'From your structure · @structureCount'.trWith({'structureCount': '${structure.length}'}), caps: true),
              Padding(
                padding: EdgeInsets.only(bottom: 10.sp),
                child: Text('PTKs you approve as one of the levels above the requester, or verify for their location.'.tr, style: AppText.caption),
              ),
              if (structure.isEmpty)
                Text('No PTK from your structure with this status.'.tr, style: AppText.caption)
              else
                for (final p in structure)
                  PtkCard(
                    item: p,
                    fromStructure: true,
                    waitingCandidates: reviews.waitingFor(p.code),
                    onTap: () => openPtkDetail(p),
                    onApprove: () => c.approve(p),
                    onCancel: () => c.cancel(p),
                  ),
            ] else
              EssInfoNote('From your structure shows the PTKs you approve or verify.'.tr),
          ],
        ],
      );
    });
  }
}

/// Langkah 1 New PTK (canvas PtkVacant).
class ScreenPtkVacant extends StatelessWidget {
  const ScreenPtkVacant({super.key});

  ControllerPtkVacant get c => Get.find<ControllerPtkVacant>();

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final groups = c.groups;
      final q = c.search.value.trim();
      return EssScaffold(
        onRefresh: c.load,
        header: EssHeader(
          eyebrow: 'New PTK · Step 1 of 2'.tr,
          titleWidget: Text('Pick a vacant position'.tr, style: AppText.display.copyWith(fontSize: 32.sp)),
          subtitle: 'Positions in your structure that no one holds today'.tr,
          inDevelopment: c.unavailable.value,
          bottom: c.unavailable.value ? null : EssSearchField(hint: 'Search position or department'.tr, text: c.search.value, onChanged: c.onSearch),
        ),
        children: [
          if (c.isLoading.value && c.items.isEmpty)
            const LoadingView(count: 4, itemHeight: 60)
          else if (c.error.value != null)
            ErrorView(title: "Couldn't load vacant positions".tr, message: c.error.value!, onRetry: c.load)
          else if (c.unavailable.value) ...[
            EmptyView(title: 'No vacant positions yet'.tr, icon: Icons.work_outline_rounded),
            EssInfoNote(
              ('Vacant positions are in development: the server has no list of vacant positions yet. '
              'Vacant = a structure position below you with no current holder.').tr,
              icon: Icons.build_outlined,
            ),
          ] else if (groups.isEmpty)
            EmptyView(
              title: q.isEmpty ? 'No vacant positions'.tr : 'No match'.tr,
              message: q.isEmpty ? 'Every position below you has someone in it today.'.tr : 'Nothing matches "@q".'.trWith({'q': q}),
              icon: Icons.work_outline_rounded,
            )
          else ...[
            for (final g in groups) ...[
              EssSectionLabel(g.$1, caps: true, trailing: Text('@n vacant'.trWith({'n': '${g.$2.length}'}), style: AppText.caption)),
              for (final v in g.$2) PtkVacantRow(item: v, onTap: () => _openForm(v)),
            ],
            if (c.items.any((v) => v.hasPending)) EssInfoNote("A seat that already has an open PTK (waiting, approved or posted) can't get a second one. Each empty seat can have its own PTK.".tr),
          ],
        ],
      );
    });
  }
}

/// Langkah 2 New PTK: Form PTK (sheet "New (2)") bagian A, B, C. Yang bisa diambil dari struktur terkunci (Auto).
class ScreenPtkForm extends StatelessWidget {
  const ScreenPtkForm({super.key});

  ControllerPtkForm get c => Get.find<ControllerPtkForm>();

  Future<void> _date(String title, Rxn<DateTime> target, String errorKey, {DateTime? first, DateTime? last}) async {
    final d = await DatePickerSheet.show(title: title, initial: target.value, firstDate: first, lastDate: last);
    if (d == null) return;
    target.value = d;
    c.errors.remove(errorKey);
  }

  Future<void> _submit() async {
    final r = await c.submit();
    if (r != null) Get.back(result: r);
  }

  void _clear(String key) => c.errors.remove(key);

  @override
  Widget build(BuildContext context) {
    final v = c.vacant;
    final today = dateOnly(DateTime.now());
    return Obx(() {
      final o = c.options.value;
      final e = c.errors;
      // Pilihan form hanya dari server; belum ada = tampilkan memuat / error dulu.
      if (o == null) {
        return EssScaffold(
          header: EssHeader(eyebrow: 'New PTK · Step 2 of 2'.tr, titleWidget: Text('Request staff'.tr, style: AppText.display.copyWith(fontSize: 32.sp)), subtitle: v.positionName),
          children: [
            if (c.optionsFailed.value)
              ErrorView(title: "Couldn't load the PTK form".tr, message: 'The choices of the form come from HRIS. Check your connection and try again.'.tr, onRetry: c.loadOptions)
            else
              const LoadingView(count: 4, itemHeight: 64),
          ],
        );
      }
      return EssScaffold(
        header: EssHeader(
          eyebrow: c.isIntern ? 'New PTK · Intern'.tr : 'New PTK · Step 2 of 2'.tr,
          titleWidget: Text(c.isIntern ? 'Request an intern'.tr : 'Request staff'.tr, style: AppText.display.copyWith(fontSize: 32.sp)),
          subtitle: c.isIntern
              ? ['Outside the structure'.tr, if (v.department?.name != null) v.department!.name!].join(' · ')
              : [v.positionName, if (v.location?.name != null) v.location!.name!].join(' · '),
        ),
        bottomBar: EssBottomBar(children: [
          Row(children: [
            Expanded(child: EssButton(label: 'Cancel'.tr, variant: EssButtonVariant.secondary, onPressed: () => Get.back(result: false))),
            SizedBox(width: 8.sp),
            Expanded(flex: 2, child: EssButton(label: 'Send PTK'.tr, onPressed: c.isSubmitting.value ? null : _submit)),
          ]),
        ]),
        children: [
          // ---- A. Request details ----
          EssFormSection('A. Request details'.tr),
          if (c.isIntern)
            PtkPickRow(
              label: 'Intern position'.tr,
              value: c.internPosition.value?.positionName,
              placeholder: c.internPositionsLoading.value ? 'Loading positions...'.tr : 'Pick a position below you'.tr,
              caption: c.internPosition.value == null ? 'From the structure under @positionName'.trWith({'positionName': v.positionName}) : 'Level @level below you'.trWith({'level': '${c.internPosition.value!.level}'}),
              key: c.fieldKey('internPosition'),
              error: e['internPosition'],
              onTap: () => _pickInternPosition(c),
            )
          else
            PtkPickRow(
              label: 'Position'.tr,
              value: v.totalSlot > 1 ? '@positionName · seat @slot of @totalSlot'.trWith({'positionName': v.positionName, 'slot': '${v.slot}', 'totalSlot': '${v.totalSlot}'}) : v.positionName,
              caption: v.vacantSince == null ? null : 'Vacant since @value'.trWith({'value': DateFormat('d MMM y').format(v.vacantSince!)}),
              action: 'Change'.tr,
              onTap: Get.back,
            ),
          PtkLockedRow(
            label: 'Department'.tr,
            value: (c.isIntern ? c.internPosition.value?.department : null)?.name ?? v.department?.name,
            caption: c.isIntern && c.internPosition.value == null ? 'Your unit'.tr : 'From the position you picked'.tr,
          ),
          PtkLockedRow(
            label: 'Location'.tr,
            value: (c.isIntern ? c.internPosition.value?.location : null)?.name ?? v.location?.name,
            caption: c.isIntern && c.internPosition.value == null ? 'Your unit'.tr : 'From the position you picked'.tr,
          ),
          PtkLockedRow(
            label: 'Company'.tr,
            value: c.isReplacement ? v.company?.name : 'Chosen at the offering'.tr,
            caption: c.isReplacement ? 'Company of the person replaced'.tr : 'A new seat has no company yet'.tr,
          ),
          if (!c.isIntern) PtkLockedRow(label: 'Grade'.tr, value: v.group == null ? null : 'Group @group'.trWith({'group': '${v.group}'})),
          PtkLockedRow(
            label: 'Reports to'.tr,
            value: v.reportsTo,
            caption: c.isIntern ? 'The intern works under you'.tr : 'The position above it in the structure'.tr,
          ),
          PtkPickRow(
            label: 'Needed by'.tr,
            value: c.neededBy.value == null ? null : ptkDate(c.neededBy.value!),
            caption: 'Today or later'.tr,
            placeholder: 'Select date'.tr,
            icon: Icons.calendar_today_outlined,
            key: c.fieldKey('neededBy'),
            error: e['neededBy'],
            onTap: () => _date('Needed by'.tr, c.neededBy, 'neededBy', first: today, last: DateTime(today.year + 2, today.month, today.day)),
          ),
          if (!c.isIntern && c.hireTypeChoices.length == 1)
            PtkLockedRow(label: 'Kind of hire'.tr, value: c.hireTypeChoices.first.name, caption: 'PKWTT: always permanent'.tr)
          else
            _Choices(
              label: 'Kind of hire'.tr,
              options: c.hireTypeChoices,
              selected: c.hireType.value?.code,
              key: c.fieldKey('hireType'),
              error: e['hireType'],
              onTap: (x) => c.pickHireType(x),
            ),
          // a permanent hire has no end date: no duration to ask (QA B7)
          if (c.isIntern || c.hireType.value?.code != 'PMN')
            EssTextField(
              key: c.fieldKey('duration'),
              label: 'Duration (months)'.tr,
              optional: true,
              controller: c.duration,
              hint: 'Empty = no end date'.tr,
              keyboardType: TextInputType.number,
              inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              error: e['duration'],
              onChanged: (_) => _clear('duration'),
            ),
          PtkLockedRow(
            label: 'Reason'.tr,
            value: c.isIntern ? 'Intern'.tr : (c.isReplacement ? 'Replacement'.tr : 'New position'.tr),
            caption: c.isIntern ? 'Outside the structure, no seat is used'.tr : (c.isReplacement ? 'Someone held this seat before'.tr : 'No one held this seat yet'.tr),
          ),
          if (c.isReplacement) ...[
            PtkLockedRow(label: 'Person replaced'.tr, value: v.lastHolderNik == null ? v.lastHolder : '${v.lastHolder ?? '-'} · ${v.lastHolderNik}', caption: 'The last person in this seat'.tr),
            _Choices(
              label: 'Why are they replaced'.tr,
              options: o.replacementReasons,
              selected: c.replacementReason.value,
              key: c.fieldKey('replacementReason'),
              error: e['replacementReason'],
              onTap: (x) {
                c.replacementReason.value = x.code;
                _clear('replacementReason');
              },
            ),
            PtkPickRow(
              label: 'Last working day'.tr,
              required: false,
              value: c.lastWorkingDay.value == null ? null : ptkDate(c.lastWorkingDay.value!),
              caption: 'Filled from the structure, change it if needed'.tr,
              placeholder: 'Select date'.tr,
              icon: Icons.calendar_today_outlined,
              onTap: () => _date('Last working day'.tr, c.lastWorkingDay, 'lastWorkingDay'),
            ),
          ],
          EssTextField(
            label: c.isReplacement ? 'Reason for the request'.tr : 'Why this new position is needed'.tr,
            required: true,
            controller: c.reason,
            hint: c.isReplacement ? 'Why does your team need this replacement?'.tr : 'Explain the new headcount'.tr,
            maxLines: 3,
            key: c.fieldKey('reason'),
            error: e['reason'],
            onChanged: (_) => _clear('reason'),
          ),
          PtkLockedRow(
            label: 'Budgeted'.tr,
            value: c.isIntern ? 'No'.tr : 'Yes'.tr,
            caption: c.isIntern ? 'An intern is outside the structure budget'.tr : 'This seat is in the structure budget'.tr,
          ),
          _YesNo(label: 'Confidential position'.tr, value: c.confidential.value, onChanged: (b) => c.confidential.value = b),
          _YesNo(label: 'May be advertised openly'.tr, value: c.advertised.value, onChanged: (b) => c.advertised.value = b),

          // ---- B. Scope of work ----
          EssFormSection('B. Scope of work'.tr),
          _PrefillNote(c),
          EssTextField(label: 'Tasks and responsibilities'.tr, optional: true, controller: c.jobDescription, hint: 'Full job description for a new position'.tr, maxLines: 8),
          _ResetToMaster(c, c.jobDescription, c.prefill.value?.jobDescription),

          // ---- C. Competencies ----
          EssFormSection('C. Competencies'.tr),
          EssTextField(label: 'Must-have competencies'.tr, optional: true, controller: c.mustHave, maxLines: 8),
          _ResetToMaster(c, c.mustHave, c.prefill.value?.mustHave),
          EssTextField(label: 'Nice-to-have competencies'.tr, optional: true, controller: c.niceToHave, maxLines: 4),
          _ResetToMaster(c, c.niceToHave, c.prefill.value?.niceToHave),
          _Choices(
            label: 'Minimum education'.tr,
            required: false,
            options: o.education,
            selected: c.education.value,
            onTap: (x) => c.education.value = c.education.value == x.code ? null : x.code,
          ),
          EssTextField(label: 'Major'.tr, optional: true, controller: c.major, hint: 'e.g. Accounting'.tr),
          EssTextField(
            label: 'Years of experience'.tr,
            required: true,
            controller: c.experience,
            hint: '0 if none'.tr,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            key: c.fieldKey('experience'),
            error: e['experience'],
            onChanged: (_) => _clear('experience'),
          ),
          _Choices(
            label: 'Marital status'.tr,
            required: false,
            options: o.marital,
            selected: c.marital.value,
            onTap: (x) => c.marital.value = c.marital.value == x.code ? null : x.code,
          ),
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(
              child: EssTextField(
                label: 'Minimum age'.tr,
                optional: true,
                controller: c.ageMin,
                keyboardType: TextInputType.number,
                inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                onChanged: (_) => _clear('age'),
              ),
            ),
            SizedBox(width: 12.sp),
            Expanded(
              child: EssTextField(
                label: 'Maximum age'.tr,
                optional: true,
                controller: c.ageMax,
                keyboardType: TextInputType.number,
                inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                onChanged: (_) => _clear('age'),
              ),
            ),
          ]),
          if (e['age'] != null) Padding(key: c.fieldKey('age'), padding: EdgeInsets.only(top: 6.sp), child: Text(e['age']!, style: AppText.caption.copyWith(color: appDanger))),
          EssFormSection('Languages'.tr, note: 'optional'.tr, caption: 'Written and spoken level, only the languages this job needs'.tr),
          for (final lang in o.languages)
            _LanguageRow(
              language: lang,
              levels: o.levels,
              value: c.languages[lang.code],
              key: c.fieldKey('lang_${lang.code}'),
              error: e['lang_${lang.code}'],
              onWritten: (x) => c.setLanguage(lang.code, written: x),
              onSpoken: (x) => c.setLanguage(lang.code, spoken: x),
              onClear: () => c.clearLanguage(lang.code),
            ),
          EssFormSection('Sourcing preference'.tr),
          EssTextField(label: 'Industries'.tr, optional: true, controller: c.prefIndustry, maxLines: 2),
          EssTextField(label: 'Regions / locations'.tr, optional: true, controller: c.prefRegion, maxLines: 2),
          EssTextField(label: 'Companies / universities'.tr, optional: true, controller: c.prefCompany, maxLines: 2),
          EssTextField(label: 'Other information'.tr, optional: true, controller: c.otherInfo, maxLines: 3),
          SizedBox(height: 8.sp),
          EssInfoNote(
            ('When you send, the app finds the approvers in the structure: the people above you from the level your company sets, one per level, as many as your company requires (levels I and J are not approvers). '
            'With fewer of them, fewer approvals are needed; with none, the PTK is approved at once. Any approver can cancel it.').tr,
            icon: Icons.how_to_reg_outlined,
          ),
        ],
      );
    });
  }
}

/// Satu kandidat PTK: nama, tahap sekarang (badge), sejak kapan, dan langkah yang dipilih HR.
class _CandidateRow extends StatelessWidget {
  const _CandidateRow(this.k, {this.last = false, this.review, this.onDecided});

  final PtkCandidate k;
  final bool last;

  /// Persetujuan screening kandidat ini oleh user PTK (saya salah satunya), kalau CV-nya pernah dikirim ke saya.
  final ModelScreeningReview? review;

  /// Dipanggil setelah saya approve / reject dari detailnya (muat ulang PTK).
  final Future<void> Function()? onDecided;

  @override
  Widget build(BuildContext context) {
    final status = k.hired
        ? AppStatus.approved
        : k.closed
            ? (k.status == 'withdrawn' ? AppStatus.canceled : AppStatus.rejected)
            : null;
    final badge = k.hired ? 'Hired'.tr : (k.closed ? (k.status == 'withdrawn' ? 'Withdrawn'.tr : 'Failed'.tr) : (k.stageLabel ?? 'In process'.tr));
    final since = k.stageAt == null ? null : 'since @value'.trWith({'value': DateFormat('d MMM y').format(k.stageAt!)});
    final r = review;
    // Keputusan user PTK: menunggu saya, atau siapa yang memutuskan (sama untuk semua user PTK)
    final decision = r == null || r.status == ScreeningReviewStatus.cancelled
        ? null
        : r.pending
            ? (r.canDecide ? null : (r.decidedByMe ? 'You approved. Waiting for approval 2.'.tr : 'Waiting for the PTK users'.tr))
            : '@value by @value2@value3'.trWith({'value': r.status == ScreeningReviewStatus.approved ? 'Approved'.tr : 'Rejected'.tr, 'value2': r.decidedByName ?? '-', 'value3': r.decidedAt == null ? '' : ', ${ptkDay(r.decidedAt!)}'});
    final waitingMe = r != null && r.pending && r.canDecide;
    final row = Container(
      padding: EdgeInsets.symmetric(vertical: 10.sp),
      decoration: BoxDecoration(border: last ? null : const Border(bottom: BorderSide(color: appSurfaceMuted))),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(k.name, style: AppText.bodyStrong),
            SizedBox(height: 2.sp),
            Text([if (!k.hired && !k.closed) 'Now: @value'.trWith({'value': k.stageLabel ?? '-'}), if (k.closed && k.stageLabel != null) 'Stopped'.tr, since].whereType<String>().join(' · '),
                style: AppText.caption),
            if (decision != null) ...[SizedBox(height: 2.sp), Text(decision, style: AppText.caption.copyWith(color: appInkSoft))],
            if (k.steps.isNotEmpty) ...[SizedBox(height: 2.sp), Text('Steps: @value'.trWith({'value': k.steps.join(' › ')}), style: AppText.caption.copyWith(fontSize: 11.5.sp))],
          ]),
        ),
        SizedBox(width: 8.sp),
        if (waitingMe)
          EssBadge(label: 'Waiting your decision'.tr, color: AppStatus.pending.color, background: AppStatus.pending.background)
        else
          status == null ? EssBadge(label: badge) : EssBadge(label: badge, color: status.color, background: status.background),
        if (r != null) Icon(Icons.chevron_right_rounded, size: 18.sp, color: appTextFaint),
      ]),
    );
    if (r == null) return row;
    // CV dan data kandidat bisa dibuka semua user PTK; Approve / Reject hanya selama masih menunggu
    return InkWell(
      onTap: () async {
        if (await openScreeningReview(r.id)) await onDecided?.call();
      },
      child: row,
    );
  }
}

/// Keterangan sumber teks deskripsi & kompetensi: dari master job description posisi, atau belum ada di master.
class _PrefillNote extends StatelessWidget {
  const _PrefillNote(this.c);

  final ControllerPtkForm c;

  @override
  Widget build(BuildContext context) {
    if (c.prefillLoading.value) return const SizedBox.shrink();
    final p = c.prefill.value;
    return Padding(
      padding: EdgeInsets.only(top: 8.sp),
      child: EssInfoNote(
        p == null || p.isEmpty
            ? "This position has no job description in HRIS yet. Write it here.".tr
            : "Filled from this position's job description in HRIS. Edit it for this request; HRIS is not changed.".tr,
        icon: Icons.description_outlined,
      ),
    );
  }
}

/// "Reset to HRIS text" di bawah isian yang diisi dari master, hanya kalau teksnya sudah diubah.
class _ResetToMaster extends StatelessWidget {
  const _ResetToMaster(this.c, this.field, this.master);

  final ControllerPtkForm c;
  final TextEditingController field;
  final String? master;

  @override
  Widget build(BuildContext context) {
    if (master == null) return const SizedBox.shrink();
    return ValueListenableBuilder<TextEditingValue>(
      valueListenable: field,
      builder: (_, v, __) => v.text == master
          ? const SizedBox.shrink()
          : Align(
              alignment: Alignment.centerRight,
              child: TextButton(onPressed: () => c.resetToMaster(field, master), child: Text('Reset to HRIS text'.tr, style: AppText.label.copyWith(color: appBlue))),
            ),
    );
  }
}

/// Label + chip pilihan (satu yang terpilih), garis bawah merah kalau [error].
class _Choices extends StatelessWidget {
  const _Choices({super.key, required this.label, required this.options, this.selected, this.error, this.required = true, required this.onTap});

  final String label;
  final List<PtkOption> options;
  final String? selected;
  final String? error;
  final bool required;
  final ValueChanged<PtkOption> onTap;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(vertical: 12.sp),
      decoration: BoxDecoration(border: Border(bottom: BorderSide(color: error != null ? appDanger : appLine))),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text.rich(TextSpan(text: label, style: AppText.label, children: [
          if (required) TextSpan(text: ' *', style: AppText.label.copyWith(color: appDanger)) else TextSpan(text: ' · optional'.tr, style: AppText.caption),
        ])),
        SizedBox(height: 8.sp),
        Wrap(spacing: 6.sp, runSpacing: 6.sp, children: [
          for (final o in options) EssChip(label: o.name, selected: o.code == selected, onTap: () => onTap(o)),
        ]),
        if (error != null) ...[SizedBox(height: 6.sp), Text(error!, style: AppText.caption.copyWith(color: appDanger))],
      ]),
    );
  }
}

/// Pertanyaan ya / tidak (Confidential, May be advertised).
class _YesNo extends StatelessWidget {
  const _YesNo({required this.label, required this.value, required this.onChanged});

  final String label;
  final bool? value;
  final ValueChanged<bool> onChanged;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(vertical: 12.sp),
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appLine))),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text.rich(TextSpan(text: label, style: AppText.label, children: [TextSpan(text: ' *', style: AppText.label.copyWith(color: appDanger))])),
        SizedBox(height: 8.sp),
        EssSegmented(labels: ['Yes'.tr, 'No'], selected: value == null ? -1 : (value! ? 0 : 1), onChanged: (i) => onChanged(i == 0)),
      ]),
    );
  }
}

/// Satu bahasa: level tertulis dan lisan. Tidak dipilih = bahasa itu tidak diminta.
class _LanguageRow extends StatelessWidget {
  const _LanguageRow({
    super.key,
    required this.language,
    required this.levels,
    this.value,
    this.error,
    required this.onWritten,
    required this.onSpoken,
    required this.onClear,
  });

  final PtkOption language;
  final List<PtkOption> levels;
  final (String?, String?)? value;
  final String? error;
  final ValueChanged<String> onWritten;
  final ValueChanged<String> onSpoken;
  final VoidCallback onClear;

  Widget _levels(String title, String? selected, ValueChanged<String> onTap) => Padding(
        padding: EdgeInsets.only(top: 8.sp),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(title, style: AppText.caption),
          SizedBox(height: 4.sp),
          Wrap(spacing: 6.sp, runSpacing: 6.sp, children: [
            for (final l in levels) EssChip(label: l.name, selected: l.code == selected, onTap: () => onTap(l.code)),
          ]),
        ]),
      );

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(vertical: 12.sp),
      decoration: BoxDecoration(border: Border(bottom: BorderSide(color: error != null ? appDanger : appLine))),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(child: Text(language.name, style: AppText.bodyStrong)),
          if (value != null) InkWell(onTap: onClear, child: Text('Clear'.tr, style: AppText.label.copyWith(color: appBlue))),
        ]),
        _levels('Written'.tr, value?.$1, onWritten),
        _levels('Spoken'.tr, value?.$2, onSpoken),
        if (error != null) ...[SizedBox(height: 6.sp), Text(error!, style: AppText.caption.copyWith(color: appDanger))],
      ]),
    );
  }
}

/// Baris Form PTK bagian A di detail (setelah posisi, department, lokasi, tanggal, kategori). Kosong untuk PTK lama.
List<(String, String?)> ptkRequestRows(PtkFormDetail f, PtkFormOptions? o) {
  String? yesNo(bool? b) => b == null ? null : (b ? 'Yes'.tr : 'No'.tr);
  return [
    ('Kind of hire'.tr, [f.hireType?.name ?? f.hireType?.code, if (f.durationMonths != null) '@n months'.trWith({'n': '${f.durationMonths}'})].whereType<String>().join(' · ')),
    ('Reason'.tr, switch (f.needReason) { 'penggantian' => 'Replacement'.tr, 'posisi_baru' => 'New position'.tr, _ => f.needReason }),
    ('Person replaced'.tr, f.replaced == null ? null : [f.replaced!.name, f.replaced!.code].whereType<String>().join(' · ')),
    ('Why replaced'.tr, PtkFormOptions.label(o?.replacementReasons ?? const [], f.replacementReason)),
    ('Last working day'.tr, f.lastWorkingDay == null ? null : ptkDate(f.lastWorkingDay!)),
    if (f.needReason != null) ...[
      ('Budgeted'.tr, yesNo(f.budgeted)),
      ('Confidential'.tr, yesNo(f.confidential)),
      ('May be advertised'.tr, yesNo(f.advertised)),
    ],
  ];
}

/// Baris Form PTK bagian C (kompetensi) di detail.
List<(String, String?)> ptkCompetencyRows(PtkFormDetail f, PtkFormOptions? o) {
  final years = f.experienceYears == null ? null : '@n years'.trWith({'n': '${f.experienceYears! % 1 == 0 ? f.experienceYears!.toInt() : f.experienceYears}'});
  final age = f.ageMin == null && f.ageMax == null ? null : [f.ageMin ?? '-', f.ageMax ?? '-'].join('–');
  return [
    ('Must have'.tr, f.mustHave),
    ('Nice to have'.tr, f.niceToHave),
    ('Education'.tr, PtkFormOptions.label(o?.education ?? const [], f.education)),
    ('Major'.tr, f.major),
    ('Experience'.tr, years),
    ('Marital status'.tr, PtkFormOptions.label(o?.marital ?? const [], f.marital)),
    ('Age'.tr, age),
    for (final l in f.languages)
      (PtkFormOptions.label(o?.languages ?? const [], l.language)!, 'Written @value · spoken @value2'.trWith({'value': '${PtkFormOptions.label(o?.levels ?? const [], l.written)}', 'value2': '${PtkFormOptions.label(o?.levels ?? const [], l.spoken)}'})),
    ('Industries'.tr, f.prefIndustry),
    ('Regions'.tr, f.prefRegion),
    ('Companies / universities'.tr, f.prefCompany),
    ('Other information'.tr, f.otherInfo),
  ];
}

/// Detail PTK: pemohon (canvas PtkDetail) dan approver (canvas PtkReview, PtkApproveConfirm, PtkCancelConfirm).
class ScreenPtkDetail extends StatelessWidget {
  ScreenPtkDetail({super.key, required this.code, ModelPtk? initial})
      : c = Get.isRegistered<ControllerPtkDetail>(tag: code) ? Get.find<ControllerPtkDetail>(tag: code) : Get.put(ControllerPtkDetail(code, initial: initial), tag: code);

  final String code;
  final ControllerPtkDetail c;

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final p = c.item.value;
      if (p == null) {
        return EssScaffold(
          onRefresh: c.load,
          header: EssHeader(eyebrow: code, title: 'PTK'),
          children: [
            if (c.isLoading.value)
              const LoadingView(count: 3, itemHeight: 120)
            else
              ErrorView(title: "Couldn't load this PTK".tr, message: c.error.value ?? "The server didn't respond. Check your connection and try again.".tr, onRetry: c.load),
          ],
        );
      }
      final reviewer = p.myRole == PtkRole.approver || p.myRole == PtkRole.verifier || (p.iAmApprover && !p.isMine);
      final sent = p.createdAt == null ? null : ptkDay(p.createdAt!);
      final subtitle = [
        if (p.location?.name != null) p.location!.name!,
        if (reviewer && p.createdByName != null) 'by @createdByName'.trWith({'createdByName': '${p.createdByName}'}),
        if (sent != null) reviewer ? sent : 'sent @sent'.trWith({'sent': sent}),
      ].join(' · ');
      final steps = PtkStep.of(p);
      final n = p.approvers.length;
      final rows = [
        ('Position'.tr, p.position?.name),
        if (p.isIntern) ('Request'.tr, 'Intern · outside the structure'.tr),
        ('Department'.tr, p.department?.name),
        ('Location'.tr, p.location?.name),
        ('Company'.tr, p.company?.name ?? 'Chosen at the offering'.tr),
        ('Needed by'.tr, p.neededBy == null ? null : ptkDate(p.neededBy!)),
        ('Category'.tr, p.categoryLabel),
        if (p.quantity > 1) ('Number of people'.tr, '${p.quantity}'),
        ...ptkRequestRows(p.form, ControllerPtk.to.formOptions.value),
      ].where((r) => (r.$2 ?? '').isNotEmpty).toList();
      final competencies = ptkCompetencyRows(p.form, ControllerPtk.to.formOptions.value).where((r) => (r.$2 ?? '').isNotEmpty).toList();
      final actions = p.canCancel || p.canApprove;
      final reviews = ControllerScreeningReview.to;
      final waiting = reviews.waitingFor(p.code);
      return EssScaffold(
        onRefresh: () => Future.wait([c.load(), reviews.load()]),
        header: EssHeader(
          eyebrow: p.code,
          titleWidget: Text(p.title, style: AppText.display.copyWith(fontSize: 32.sp)),
          subtitle: subtitle.isEmpty ? null : subtitle,
          bottom: PtkStatusBadge(p),
        ),
        bottomBar: actions
            ? EssBottomBar(children: [
                if (p.canCancel) EssButton(label: p.canVerify ? 'Reject'.tr : 'Cancel PTK'.tr, variant: EssButtonVariant.dangerOutline, onPressed: c.cancel),
                if (p.canApprove) EssButton(label: p.canVerify ? 'Verify'.tr : 'Approve'.tr, onPressed: c.approve),
              ])
            : null,
        children: [
          SizedBox(height: 4.sp),
          PtkSection(
            title: 'Approval tracker'.tr,
            caption: n == 0
                ? (p.autoApproved ? 'No one is above the requester in the structure, so it was approved at once.'.tr : null)
                : n > p.requiredCount
                    ? (reviewer ? 'Any @requiredCount of the @n approvers must approve. Order doesn\'t matter.' : 'Any @requiredCount of the @n approvers below must approve. Order doesn\'t matter.').trWith({'requiredCount': '${p.requiredCount}', 'n': '$n'})
                    : n == 1
                        ? (p.approvers.first.nik == p.createdBy ? 'No one is above the requester in the structure, so it was approved at once.'.tr : 'One level above the requester approves it.'.tr)
                        : 'The @n levels above the requester approve it. Order doesn\'t matter.'.trWith({'n': '$n'}),
            children: [for (var i = 0; i < steps.length; i++) PtkStepRow(step: steps[i], last: i == steps.length - 1)],
          ),
          if (p.rejectedAtVerification)
            PtkSection(title: 'Rejected at verification'.tr, children: [
              PtkInfoRow(label: 'By'.tr, value: p.verification!.name ?? p.verification!.nik ?? '-', divider: true),
              PtkInfoRow(label: 'Reason'.tr, value: p.verification!.note ?? '-', divider: false),
            ]),
          if (p.rejectedByOd)
            PtkSection(title: 'Rejected by OD'.tr, children: [
              PtkInfoRow(label: 'By'.tr, value: p.od!.name ?? p.od!.nik ?? 'OD'.tr, divider: true),
              PtkInfoRow(label: 'Reason'.tr, value: p.od!.note ?? '-', divider: false),
            ]),
          if (p.cancelReason != null)
            PtkSection(title: 'Cancellation'.tr, children: [
              PtkInfoRow(label: 'Reason'.tr, value: p.cancelReason!, divider: p.cancelNote != null),
              if (p.cancelNote != null) PtkInfoRow(label: 'Notes'.tr, value: p.cancelNote!, divider: false),
            ]),
          // Setelah approved HR menugaskan recruiter dan memproses kandidat (portal rekrutmen)
          if (p.recruiter != null || p.candidates.isNotEmpty || (p.state == PtkState.approved && !p.waitingOd))
            PtkSection(
              title: 'Recruitment'.tr,
              caption: p.candidates.isEmpty
                  ? null
                  : [
                      '@candidatesCount candidate@value processed'.trWith({'candidatesCount': '${p.candidates.length}', 'value': p.candidates.length == 1 ? '' : 's'}),
                      if (waiting > 0) '@waiting waiting for your decision'.trWith({'waiting': '$waiting'}),
                    ].join(' · '),
              children: [
                PtkInfoRow(
                  label: 'Recruiter'.tr,
                  value: p.recruiter == null ? 'Not assigned yet'.tr : [p.recruiter!.name ?? p.recruiter!.nik, if (p.recruiter!.jobId != null) p.recruiter!.jobId!].join(' · '),
                  divider: p.candidates.isNotEmpty,
                ),
                for (var i = 0; i < p.candidates.length; i++)
                  _CandidateRow(
                    p.candidates[i],
                    review: reviews.ofCandidate(p.candidates[i].code),
                    last: i == p.candidates.length - 1,
                    onDecided: c.load,
                  ),
                if (p.candidates.isEmpty)
                  Padding(padding: EdgeInsets.only(top: 10.sp), child: Text('No candidate is processed yet.'.tr, style: AppText.caption)),
              ],
            ),
          PtkSection(title: 'Request'.tr, children: [
            for (var i = 0; i < rows.length; i++) PtkInfoRow(label: rows[i].$1, value: rows[i].$2!, divider: i < rows.length - 1 || p.reason.isNotEmpty),
            if (p.reason.isNotEmpty)
              Padding(
                padding: EdgeInsets.only(top: 10.sp),
                child: Text(p.reason, style: AppText.body.copyWith(fontSize: 13.5.sp, color: appInkSoft)),
              ),
          ]),
          // Isian opsional: PTK dari form baru tetap menampilkan bagian ini saat kosong, agar approver tahu memang tidak diisi.
          if ((p.form.jobDescription ?? '').isNotEmpty || p.form.needReason != null)
            PtkSection(title: 'Tasks and responsibilities'.tr, children: [
              Text((p.form.jobDescription ?? '').isEmpty ? 'Not filled in.'.tr : p.form.jobDescription!, style: AppText.body.copyWith(fontSize: 13.5.sp, color: appInkSoft)),
            ]),
          if (competencies.isNotEmpty)
            PtkSection(title: 'Competencies'.tr, children: [
              for (var i = 0; i < competencies.length; i++) PtkInfoRow(label: competencies[i].$1, value: competencies[i].$2!, divider: i < competencies.length - 1),
            ]),
          if (!reviewer && p.state == PtkState.pending) EssInfoNote("Only an approver can cancel a PTK. If it's no longer needed, ask one of the approvers above.".tr),
        ],
      );
    });
  }
}
