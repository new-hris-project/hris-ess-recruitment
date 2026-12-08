import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/offboarding/services/service_offboarding.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';

String _date(String ymd) {
  final d = DateTime.tryParse(ymd);
  return d == null ? ymd : DateFormat('d MMM y').format(d);
}

/// Exit clearance dan exit interview (HRIS): karyawan yang keluar melihat checklist-nya sendiri dan mengisi exit
/// interview; PIC mengisi komentar kegiatannya lalu submit; atasan langsung mengisi tanggal penyelesaian; PIC HRD
/// mengisi interview HRD. HR membuat terminasi di HRIS, tugasnya muncul di sini setelah diposting.
class ScreenOffboarding extends StatefulWidget {
  const ScreenOffboarding({super.key});

  @override
  State<ScreenOffboarding> createState() => _ScreenOffboardingState();
}

class _ScreenOffboardingState extends State<ScreenOffboarding> {
  final _service = ServiceOffboarding();
  OffboardingTasks? _tasks;
  String? _error;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = _tasks == null);
    try {
      final t = await _service.tasks();
      if (mounted) {
        setState(() {
          _tasks = t;
          _error = null;
          _loading = false;
        });
      }
    } on OffboardingException catch (e) {
      if (mounted) {
        setState(() {
          _error = e.message;
          _loading = false;
        });
      }
    }
  }

  Future<void> _open(Widget screen) async {
    final changed = await Get.to<bool>(() => screen);
    if (changed == true) _load();
  }

  Widget _sheetCard(ClearanceSheet s, String action, ClearanceMode mode) => EssCard(
        onTap: () => _open(ScreenClearance(sheet: s, mode: mode)),
        child: Row(children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(s.name, style: AppText.bodyStrong),
              Text([s.nik, s.position, s.department].where((x) => x.isNotEmpty).join(' · '), style: AppText.caption),
              SizedBox(height: 6.sp),
              Text('@progress items done · due @date'.trWith({'progress': s.progress, 'date': _date(s.deadline)}), style: AppText.caption),
            ]),
          ),
          EssBadge(label: action),
          Icon(Icons.chevron_right_rounded, color: appTextFaint, size: 18.sp),
        ]),
      );

  Widget _interviewCard(InterviewTask t, String action) => EssCard(
        onTap: () => _open(ScreenExitInterview(task: t)),
        child: Row(children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(t.name, style: AppText.bodyStrong),
              Text([t.nik, t.position].where((x) => x.isNotEmpty).join(' · '), style: AppText.caption),
              if (t.resignDate.isNotEmpty) Text('Leaving @date'.trWith({'date': _date(t.resignDate)}), style: AppText.caption),
            ]),
          ),
          EssBadge(label: action),
          Icon(Icons.chevron_right_rounded, color: appTextFaint, size: 18.sp),
        ]),
      );

  @override
  Widget build(BuildContext context) {
    final t = _tasks;
    return EssScaffold(
      header: EssHeader(eyebrow: 'Employee docs'.tr, title: 'Exit clearance'.tr, subtitle: 'Exit clearance and exit interview'.tr),
      onRefresh: _load,
      children: [
        if (_loading)
          const LoadingView()
        else if (t == null)
          ErrorView(message: _error ?? '', onRetry: _load)
        else if (t.isEmpty)
          EmptyView(title: 'No task'.tr, message: 'Exit clearance and exit interview tasks appear here when HR posts a termination.'.tr)
        else ...[
          if (t.myClearance.isNotEmpty) ...[
            EssSectionLabel('My exit clearance'.tr),
            for (final s in t.myClearance) _sheetCard(s, 'Follow up'.tr, ClearanceMode.mine),
          ],
          if (t.myInterview.isNotEmpty) ...[
            EssSectionLabel('My exit interview'.tr),
            for (final i in t.myInterview) _interviewCard(i, 'Fill in'.tr),
          ],
          if (t.pic.isNotEmpty) ...[
            EssSectionLabel('Clearance to submit (PIC)'.tr),
            for (final s in t.pic) _sheetCard(s, 'Submit'.tr, ClearanceMode.pic),
          ],
          if (t.confirm.isNotEmpty) ...[
            EssSectionLabel('Clearance to complete (direct superior)'.tr),
            for (final s in t.confirm) _sheetCard(s, 'Complete'.tr, ClearanceMode.confirm),
          ],
          if (t.interview.isNotEmpty) ...[
            EssSectionLabel('Exit interviews to do (HRD)'.tr),
            for (final i in t.interview) _interviewCard(i, 'Interview'.tr),
          ],
        ],
      ],
    );
  }
}

/// mine: karyawan yang keluar (hanya lihat, follow up ke PIC); pic: PIC submit kegiatannya; confirm: atasan mengisi
/// tanggal penyelesaian.
enum ClearanceMode { mine, pic, confirm }

class ScreenClearance extends StatefulWidget {
  const ScreenClearance({super.key, required this.sheet, required this.mode});

  final ClearanceSheet sheet;
  final ClearanceMode mode;

  @override
  State<ScreenClearance> createState() => _ScreenClearanceState();
}

class _ScreenClearanceState extends State<ScreenClearance> {
  final _service = ServiceOffboarding();
  final Map<int, TextEditingController> _comments = {};

  @override
  void dispose() {
    for (final c in _comments.values) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _run(String wait, Future<String> Function() call) async {
    LoadingDialog.show(message: wait);
    try {
      final message = await call();
      LoadingDialog.hide();
      // close this screen first (Get.back would close the toast instead), then tell the result
      if (mounted) Navigator.of(context).pop(true);
      CustomToast.success(message);
    } on OffboardingException catch (e) {
      LoadingDialog.hide();
      CustomToast.error(e.message);
    }
  }

  Future<void> _submit(ClearanceActivity a) async {
    final text = _comments[a.no]?.text.trim() ?? '';
    if (text.isEmpty) {
      CustomToast.error('Write the comment of this activity first.'.tr);
      return;
    }
    final ok = await ConfirmDialog.show(
      title: 'Submit this activity?'.tr,
      message: 'It is marked done today with your comment, for every PIC of this activity.'.tr,
      confirmText: 'Submit'.tr,
      cancelText: 'Cancel'.tr,
    );
    if (ok) await _run('Submitting...'.tr, () => _service.submit(widget.sheet, a.no, text));
  }

  Future<void> _confirm() async {
    final d = await DatePickerSheet.show(title: 'Completion date'.tr, initial: DateTime.now(), lastDate: DateTime.now().add(const Duration(days: 60)));
    if (d == null) return;
    final date = DateFormat('yyyy-MM-dd').format(d);
    final ok = await ConfirmDialog.show(
      title: 'Complete the exit clearance?'.tr,
      message: 'The completion date @date is sent to HRIS. The final salary and the work certificate are then released.'.trWith({'date': _date(date)}),
      confirmText: 'Send'.tr,
      cancelText: 'Cancel'.tr,
    );
    if (ok) await _run('Sending...'.tr, () => _service.confirm(widget.sheet, date));
  }

  Widget _activity(ClearanceActivity a) {
    final canSubmit = widget.mode == ClearanceMode.pic && !a.done;
    final c = _comments.putIfAbsent(a.no, () => TextEditingController());
    return Padding(
      padding: EdgeInsets.only(bottom: 10.sp),
      child: EssCard(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(child: Text('${a.no}. ${a.name}', style: AppText.bodyStrong)),
            a.done
                ? EssBadge(label: 'Done'.tr, color: appGreen, background: appGreenSoft, icon: Icons.check_rounded)
                : EssBadge(label: 'Waiting'.tr, color: appWarning, background: appWarningSoft),
          ]),
          if (a.pic.isNotEmpty) Text('PIC @pic'.trWith({'pic': a.pic}), style: AppText.caption),
          SizedBox(height: 6.sp),
          for (final i in a.items)
            Padding(
              padding: EdgeInsets.only(top: 2.sp),
              // an optional item says "(if any)", unless its name already does (e.g. "Pengembalian Laptop (jika ada)")
              child: Text('• ${i.name}${i.required || RegExp(r'jika ada|if any', caseSensitive: false).hasMatch(i.name) ? '' : ' (${'if any'.tr})'}', style: AppText.body),
            ),
          if (a.done) ...[
            SizedBox(height: 8.sp),
            EssKeyValue(label: 'Comment'.tr, value: a.comment),
            EssKeyValue(label: 'Date'.tr, value: _date(a.date)),
            EssKeyValue(label: 'By'.tr, value: [a.submittedBy, if (a.via.isNotEmpty) '(${a.via})'].join(' ')),
          ],
          if (canSubmit) ...[
            SizedBox(height: 10.sp),
            EssTextField(label: 'Comment'.tr, controller: c, required: true, maxLines: 3, maxLength: 2000, hint: 'What was handed over or settled'.tr),
            SizedBox(height: 8.sp),
            EssButton(label: 'Submit'.tr, size: EssButtonSize.small, onPressed: () => _submit(a)),
          ],
        ]),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final s = widget.sheet;
    final allDone = s.activities.every((a) => a.done);
    return EssScaffold(
      header: EssHeader(eyebrow: 'Exit clearance'.tr, title: s.name, subtitle: [s.nik, s.position, s.department].where((x) => x.isNotEmpty).join(' · ')),
      bottomBar: widget.mode == ClearanceMode.confirm && allDone
          ? EssBottomBar(children: [EssButton(label: 'Fill the completion date'.tr, icon: Icons.event_available_outlined, onPressed: _confirm)])
          : null,
      children: [
        EssKeyValue(label: 'Last day'.tr, value: _date(s.lastDay)),
        EssKeyValue(label: 'Due'.tr, value: _date(s.deadline)),
        EssKeyValue(label: 'Progress'.tr, value: '@progress items done'.trWith({'progress': s.progress})),
        SizedBox(height: 10.sp),
        if (widget.mode == ClearanceMode.mine)
          EssInfoNote('Follow up with the PIC of each activity. Each PIC submits their part in ESS; then your direct superior fills the completion date.'.tr, bottom: 10),
        if (widget.mode == ClearanceMode.pic)
          EssInfoNote('Write what was handed over or settled, then submit. One PIC submits for everyone of the activity; the date is today.'.tr, bottom: 10),
        for (final a in s.activities) _activity(a),
      ],
    );
  }
}

/// Form exit interview: per bagian; pilihan tunggal, centang, teks, Ya/Tidak; lanjutan hanya bila jawaban induk cocok.
class ScreenExitInterview extends StatefulWidget {
  const ScreenExitInterview({super.key, required this.task});

  final InterviewTask task;

  @override
  State<ScreenExitInterview> createState() => _ScreenExitInterviewState();
}

class _ScreenExitInterviewState extends State<ScreenExitInterview> {
  final _service = ServiceOffboarding();
  final Map<String, dynamic> _answers = {};
  final Map<String, TextEditingController> _texts = {};

  @override
  void dispose() {
    for (final c in _texts.values) {
      c.dispose();
    }
    super.dispose();
  }

  dynamic _value(InterviewQuestion q) => q.type == 'Text' ? (_texts[q.code]?.text.trim() ?? '') : (_answers[q.code] ?? (q.many ? <String>[] : ''));

  bool _filled(dynamic v) => v is List ? v.isNotEmpty : '$v'.isNotEmpty;

  /// Pertanyaan lanjutan hanya ditanya bila induknya dijawab (dan sama dengan [InterviewQuestion.when], kalau diisi).
  bool _asked(InterviewQuestion q) {
    if (q.parent.isEmpty) return true;
    final p = widget.task.questions.where((x) => x.code == q.parent).firstOrNull;
    if (p == null) return true;
    final v = _value(p);
    if (v is List) return q.when.isEmpty ? v.isNotEmpty : v.contains(q.when);
    return '$v'.isNotEmpty && (q.when.isEmpty || v == q.when);
  }

  Future<void> _save() async {
    final out = <String, dynamic>{};
    for (final q in widget.task.questions) {
      final asked = _asked(q);
      final v = asked ? _value(q) : (q.many ? <String>[] : '');
      if (asked && q.required && !_filled(v)) {
        CustomToast.error('Answer: @q'.trWith({'q': q.text}));
        return;
      }
      out[q.code] = v;
    }
    LoadingDialog.show(message: 'Saving...'.tr);
    try {
      final message = await _service.answers(widget.task, out);
      LoadingDialog.hide();
      if (mounted) Navigator.of(context).pop(true);
      CustomToast.success(message);
    } on OffboardingException catch (e) {
      LoadingDialog.hide();
      CustomToast.error(e.message);
    }
  }

  Widget _choice(String label, bool on, bool many, VoidCallback onTap) => InkWell(
        onTap: onTap,
        child: Padding(
          padding: EdgeInsets.symmetric(vertical: 6.sp),
          child: Row(children: [
            Icon(many ? (on ? Icons.check_box_rounded : Icons.check_box_outline_blank_rounded) : (on ? Icons.radio_button_checked_rounded : Icons.radio_button_unchecked_rounded),
                color: on ? appInk : appTextFaint, size: 20.sp),
            SizedBox(width: 10.sp),
            Expanded(child: Text(label, style: AppText.body)),
          ]),
        ),
      );

  Widget _question(InterviewQuestion q) {
    final label = '${q.text}${q.required ? ' *' : ''}';
    late final Widget input;
    if (q.type == 'Text') {
      input = EssTextField(label: label, controller: _texts.putIfAbsent(q.code, () => TextEditingController()), maxLines: 3, maxLength: 1000, onChanged: (_) => setState(() {}));
    } else {
      final v = _value(q);
      final choices = q.choices.isEmpty && q.type == 'Yes/No' ? const ['Ya', 'Tidak'] : q.choices;
      input = Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: AppText.bodyStrong),
        for (final c in choices)
          _choice(c, q.many ? (v as List).contains(c) : v == c, q.many, () => setState(() {
                if (q.many) {
                  final l = List<String>.from(v as List);
                  l.contains(c) ? l.remove(c) : l.add(c);
                  _answers[q.code] = [for (final x in choices) if (l.contains(x)) x];
                } else {
                  _answers[q.code] = c;
                }
              })),
      ]);
    }
    return Padding(padding: EdgeInsets.only(bottom: 14.sp, left: q.parent.isEmpty ? 0 : 18.sp), child: input);
  }

  @override
  Widget build(BuildContext context) {
    final t = widget.task;
    final body = <Widget>[];
    var section = -1;
    for (final q in t.questions) {
      if (q.section != section) {
        section = q.section;
        body.add(EssSectionLabel(q.sectionTitle.isEmpty ? '${'Section'.tr} $section' : q.sectionTitle));
      }
      if (_asked(q)) body.add(_question(q));
    }
    return EssScaffold(
      header: EssHeader(
        eyebrow: t.part == 'hrd' ? 'Exit interview · HRD'.tr : 'Exit interview'.tr,
        title: t.part == 'hrd' ? t.name : t.title,
        subtitle: [t.nik, t.position].where((x) => x.isNotEmpty).join(' · '),
      ),
      bottomBar: EssBottomBar(children: [EssButton(label: 'Send'.tr, icon: Icons.send_rounded, onPressed: _save)]),
      children: [
        if (t.part == 'hrd') EssInfoNote('Your interview with the employee. The employee answers their own part separately.'.tr, bottom: 10),
        ...body,
      ],
    );
  }
}
