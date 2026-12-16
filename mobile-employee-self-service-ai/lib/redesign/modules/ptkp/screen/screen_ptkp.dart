import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptkp/controller/controller_ptkp.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptkp/model/model_ptkp.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

String _date(String? v) => Format.parse(v) == null ? '-' : DateFormat('d MMM y').format(Format.parse(v)!);

/// Menu PTKP change: status sekarang, riwayat pengajuan, tombol ajukan (pengguna 16-12-2026).
class ScreenPtkp extends StatelessWidget {
  ScreenPtkp({super.key});

  final c = findOrPutController(() => ControllerPtkp());

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final d = c.data.value;
      final canAsk = d != null && d.pendingNumber == null && d.changedForYear == null;
      return EssScaffold(
        onRefresh: c.load,
        floatingAction: canAsk ? EssFab(label: 'New request'.tr, onPressed: () => openPtkpForm(d)) : null,
        header: EssHeader(
          eyebrow: 'Request & submissions'.tr,
          title: 'PTKP change'.tr,
          subtitle: 'Your tax status for PPh 21'.tr,
          bottom: d == null ? null : EssHeaderStat('Your PTKP now'.tr, [d.current ?? '-', ptkpMeaning(d.current)].where((x) => x.isNotEmpty).join(' · '), valueSize: 15),
        ),
        children: [
          if (c.isLoading.value)
            const LoadingView(count: 3, itemHeight: 140)
          else if (d == null)
            ErrorView(title: c.error.value, onRetry: c.load)
          else ...[
            if (d.pendingNumber != null)
              EssInfoNote('Your data change @number is still being processed by HR. You can send a new one after it is finished.'.trWith({'number': d.pendingNumber!})),
            if (d.pendingNumber == null && d.changedForYear != null)
              EssInfoNote('Your PTKP for @year has been changed. PTKP can change once a year; contact HR if it needs a correction.'.trWith({'year': d.changedForYear!})),
            if (d.history.isEmpty)
              EmptyView(
                title: 'No PTKP request yet'.tr,
                message: 'Ask for a change when you marry or the number of your dependants changes.'.tr,
                icon: Icons.family_restroom_rounded,
                actionLabel: canAsk ? 'New request'.tr : null,
                onAction: canAsk ? () => openPtkpForm(d) : null,
              )
            else ...[
              EssSectionLabel('Your requests'.tr),
              for (final r in d.history)
                EssRequestCard(
                  icon: Icons.family_restroom_rounded,
                  iconColor: appTeal,
                  iconBackground: appTealSoft,
                  title: r.from == null ? 'PTKP @to'.trWith({'to': r.to ?? '-'}) : 'PTKP ${r.from} → ${r.to ?? '-'}',
                  subtitle: ptkpMeaning(r.to),
                  rows: [
                    ('Request no.'.tr, r.number),
                    ('Sent'.tr, _date(r.requestDate)),
                    ('Counts from'.tr, _date(r.effectiveDate)),
                    ('Family data'.tr, r.familyText),
                    ('Attachment'.tr, r.documents.isEmpty ? null : r.documents.join(', ')),
                    ('Note'.tr, r.note),
                  ],
                  status: r.appStatus,
                  statusText: r.status,
                  footnote: r.footnote,
                ),
            ],
          ],
          SizedBox(height: 72.sp),
        ],
      );
    });
  }
}

void openPtkpForm(PtkpOverview data) {
  Get.delete<ControllerPtkpForm>(force: true);
  Get.put(ControllerPtkpForm(data));
  Get.to(() => const ScreenPtkpForm());
}

/// Form pengajuan PTKP.
class ScreenPtkpForm extends StatelessWidget {
  const ScreenPtkpForm({super.key});

  ControllerPtkpForm get c => Get.find<ControllerPtkpForm>();

  Future<void> _pickCode() async {
    final v = await SearchPickerSheet.show<String>(
      title: 'New PTKP status'.tr,
      subtitle: 'K = married, TK = not married, the number = dependants'.tr,
      items: c.data.choices,
      label: (x) => x,
      caption: ptkpMeaning,
      isSelected: (x) => x == c.code.value,
      searchable: false,
      icon: Icons.family_restroom_rounded,
    );
    if (v != null) c.pickCode(v);
  }

  Future<void> _addFile() async {
    final s = await ImageSourceSheet.show(title: 'Upload document'.tr, subtitle: 'Photo of the proof'.tr);
    if (s != null) await c.addFile(s);
  }

  Future<void> _member([int? index]) async {
    final f = await EssBottomSheet.show<PtkpFamily>(
      title: index == null ? 'Add family member'.tr : 'Family member'.tr,
      subtitle: 'HR checks this data together with your PTKP change'.tr,
      showClose: false,
      scrollable: true,
      child: _FamilyForm(data: c.data, member: index == null ? null : c.family[index]),
    );
    if (f == null) return;
    index == null ? c.family.add(f) : c.family[index] = f;
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final code = c.code.value;
      return EssScaffold(
        header: EssHeader(
          leading: EssHeaderLeading.close,
          bright: true,
          eyebrow: 'PTKP change request'.tr,
          titleWidget: Text('${c.data.current ?? '-'} → ${code ?? '?'}', style: AppText.hero),
          subtitle: 'The change counts from @date'.trWith({'date': _date(c.data.effectiveDate)}),
        ),
        bottomBar: EssBottomBar(children: [EssButton(label: 'Submit request'.tr, onPressed: c.isSubmitting.value ? null : c.submit)]),
        children: [
          EssPickerRow(label: 'New PTKP status'.tr, required: true, value: code, caption: code == null ? null : ptkpMeaning(code), error: c.errors['code'], onTap: _pickCode),
          EssFormSection('Supporting documents'.tr, required: true, caption: 'Family card, marriage certificate or birth certificate. At most @max photos.'.trWith({'max': '${c.data.maxFiles}'})),
          SizedBox(height: 10.sp),
          EssPhotoGrid(
            images: [for (final f in c.files) f.content],
            max: c.data.maxFiles,
            onAdd: _addFile,
            onRemove: (i) => c.files.removeAt(i),
            onOpen: (i) => FileService.openBase64([for (final f in c.files) f.content], index: i),
          ),
          if (c.errors['files'] != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(c.errors['files']!, style: AppText.caption.copyWith(color: appDanger))),
          EssFormSection(
            'Family data'.tr,
            note: 'optional'.tr,
            caption: 'Add a new member or correct one that has changed.'.tr,
            trailing: TextButton.icon(
              onPressed: _member,
              icon: Icon(Icons.add_rounded, size: 16.sp, color: appBlue),
              label: Text('Add member'.tr, style: AppText.label.copyWith(color: appBlue, fontWeight: FontWeight.w500)),
            ),
          ),
          if (c.family.isEmpty) Padding(padding: EdgeInsets.only(top: 8.sp), child: Text('No family member is registered with HR'.tr, style: AppText.caption)),
          for (var i = 0; i < c.family.length; i++) _memberRow(i),
          EssTextField(label: 'Note for HR'.tr, optional: true, controller: c.note, hint: 'For example: married on 10 May 2026'.tr, maxLines: 2, maxLength: 150),
          EssInfoNote('Your request goes straight to HR, without approval by your leader. PTKP can change once a year.'.tr),
        ],
      );
    });
  }

  Widget _memberRow(int i) {
    final f = c.family[i];
    return InkWell(
      onTap: () => _member(i),
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 10.sp),
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
        child: Row(children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(f.name ?? '-', style: AppText.bodyStrong),
              Text([(f.relation ?? '-').tr, if (f.birthDate != null) _date(f.birthDate)].join(' · '), style: AppText.caption),
            ]),
          ),
          if (c.isNew(f)) EssBadge(label: 'New'.tr) else if (c.isChanged(f)) EssBadge(label: 'Changed'.tr, color: appWarning, background: appWarningSoft),
          if (c.isNew(f))
            IconButton(tooltip: 'Remove'.tr, onPressed: () => c.family.removeAt(i), icon: Icon(Icons.close_rounded, size: 18.sp, color: appTextMuted))
          else
            Padding(padding: EdgeInsets.all(12.sp), child: Icon(Icons.edit_outlined, size: 18.sp, color: appTextMuted)),
        ]),
      ),
    );
  }
}

/// Isi sheet anggota keluarga. Wajib: hubungan, nama, jenis kelamin, tanggal lahir (anggota lama boleh tetap kosong).
class _FamilyForm extends StatefulWidget {
  const _FamilyForm({required this.data, this.member});

  final PtkpOverview data;
  final PtkpFamily? member;

  @override
  State<_FamilyForm> createState() => _FamilyFormState();
}

class _FamilyFormState extends State<_FamilyForm> {
  static const _genders = ['Male', 'Female'];
  static const _yesNo = ['Yes', 'No'];

  late final _name = TextEditingController(text: widget.member?.name);
  late final _place = TextEditingController(text: widget.member?.birthPlace);
  late String? _relation = widget.member?.relation;
  late String? _gender = widget.member?.gender;
  late String? _birth = widget.member?.birthDate;
  late String? _marital = widget.member?.maritalStatus;
  late String? _dependant = widget.member?.dependant;
  final _errors = <String, String>{};

  @override
  void dispose() {
    _name.dispose();
    _place.dispose();
    super.dispose();
  }

  Future<String?> _pick(String title, List<String> items, String? now) =>
      SearchPickerSheet.show<String>(title: title, items: items, label: (x) => x.tr, isSelected: (x) => x == now, searchable: false);

  Future<void> _pickBirth() async {
    final today = DateTime.now();
    final d = await DatePickerSheet.show(title: 'Birth date'.tr, initial: Format.parse(_birth), firstDate: DateTime(1920), lastDate: DateTime(today.year, today.month, today.day - 1));
    if (d != null) setState(() => _birth = DateFormat('yyyy-MM-dd', 'en').format(d));
  }

  void _save() {
    final added = widget.member?.id == null;
    setState(() {
      _errors.clear();
      if (_relation == null) _errors['relation'] = 'Relation is required'.tr;
      if (_name.text.trim().isEmpty) _errors['name'] = 'Name is required'.tr;
      if (added && _gender == null) _errors['gender'] = 'Gender is required'.tr;
      if (added && _birth == null) _errors['birth'] = 'Birth date is required'.tr;
    });
    if (_errors.isNotEmpty) return;
    final place = _place.text.trim();
    Get.back(
      result: PtkpFamily(id: widget.member?.id, relation: _relation, name: _name.text.trim(), gender: _gender, birthPlace: place.isEmpty ? null : place, birthDate: _birth, maritalStatus: _marital, dependant: _dependant),
    );
  }

  Widget _choice(String label, List<String> values, String? now, ValueChanged<String> set, {bool required = false, String? error}) {
    return Padding(
      padding: EdgeInsets.only(top: 14.sp),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Text.rich(TextSpan(text: label, style: AppText.label, children: [if (required) TextSpan(text: ' *', style: AppText.label.copyWith(color: appDanger))])),
        SizedBox(height: 8.sp),
        Wrap(spacing: 6.sp, children: [for (final v in values) EssChip(label: v.tr, selected: v == now, onTap: () => setState(() => set(v)))]),
        if (error != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(error, style: AppText.caption.copyWith(color: appDanger))),
      ]),
    );
  }

  @override
  Widget build(BuildContext context) {
    final added = widget.member?.id == null;
    return Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      EssPickerRow(
        label: 'Relation'.tr,
        required: true,
        value: _relation?.tr,
        error: _errors['relation'],
        onTap: () async {
          final v = await _pick('Relation'.tr, widget.data.relations, _relation);
          if (v != null) setState(() => _relation = v);
        },
      ),
      EssTextField(label: 'Full name'.tr, required: true, controller: _name, hint: 'As on the family card'.tr, error: _errors['name']),
      _choice('Gender'.tr, _genders, _gender, (v) => _gender = v, required: added, error: _errors['gender']),
      EssPickerRow(label: 'Birth date'.tr, required: added, value: _birth == null ? null : _date(_birth), error: _errors['birth'], onTap: _pickBirth),
      EssTextField(label: 'Birth place'.tr, optional: true, controller: _place),
      EssPickerRow(
        label: 'Marital status'.tr,
        value: _marital,
        onTap: () async {
          final v = await _pick('Marital status'.tr, widget.data.maritalStatuses, _marital);
          if (v != null) setState(() => _marital = v);
        },
      ),
      _choice('Is this person your dependant?'.tr, _yesNo, _dependant, (v) => _dependant = v),
      SizedBox(height: 16.sp),
      Row(children: [
        Expanded(child: EssButton(label: 'Cancel'.tr, variant: EssButtonVariant.secondary, size: EssButtonSize.medium, onPressed: () => Get.back())),
        SizedBox(width: 8.sp),
        Expanded(child: EssButton(label: 'Save'.tr, size: EssButtonSize.medium, onPressed: _save)),
      ]),
    ]);
  }
}
