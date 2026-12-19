import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/controller/controller_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/widgets/development_widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/face_card/screen/screen_face_card.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/offline_data/model/model_offline.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_online.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/widgets/informance_widgets.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

part 'screen_development_entries.dart';
part 'screen_development_mentee.dart';
part 'screen_development_talent.dart';

InformanceStore get _store => InformanceStore.to;

String _period(InfProgram p) {
  String m(String? d) => Format.parse(d) == null ? '' : DateFormat('MMM y').format(Format.parse(d)!);
  return [m(p.start), m(p.end)].where((s) => s.isNotEmpty).join(' – ');
}

String _ago(DateTime t) => Format.relative(t);

/// Status target milik saya di periode berjalan.
String? _taskStatus(InfTarget t) {
  final e = _store.currentEntry(t, author: _store.me);
  if (e == null) return null;
  if (_store.isPending(e.id)) return 'Saved on phone · waiting to upload'.tr;
  return e.reviewed ? 'Reviewed · @quality'.trWith({'quality': '${e.quality}'}) : 'Waiting for review'.tr;
}

/// Isi tab My Task (canvas MyTask, MyTaskTalent, IdpMentoring, Mentees, TalentFeed, TalentMentees).
class ScreenMyTask extends StatelessWidget {
  ScreenMyTask({super.key});

  final c = findOrPutController(() => ControllerMyTask());

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final idp = c.kind.value == ProgramKind.idp;
      final tabs = c.tabs;
      final tab = c.tab.value.clamp(0, tabs.length - 1);
      final part = idp ? SyncPart.idp : SyncPart.talent;
      // Offline mode: data hasil Download di HP. Online mode: langsung dari server (InformanceOnline), tidak disimpan.
      final online = _store.onlineMode.value;
      final net = InformanceOnline.to;
      final error = online ? net.errors[c.kind.value] : null;
      final ready = online ? net.loaded.contains(c.kind.value) : _store.has(part);
      final program = ready ? _store.myProgram(c.kind.value) : null;
      int open(ProgramKind k) => _store.myTasks(k).where((t) => _store.currentEntry(t, author: _store.me) == null).length;
      return EssScaffold(
        underNav: true,
        onRefresh: online ? c.reloadOnline : null,
        // Canvas MyTask: judul "My Task" + chip offline, IDP/Talent dengan angka, tab bergaris, kartu program di header.
        header: EssHeader(
          
          gradient: appHeaderGradientTab,
          leading: EssHeaderLeading.none,
          titleWidget: Row(children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(idp ? 'Development tasks from your mentor'.tr : 'Shared results and tasks from your leader'.tr,
                    style: AppText.label.copyWith(color: appOnDarkFaint)),
                SizedBox(height: 2.sp),
                Text('My Task'.tr, style: AppText.display.copyWith(fontSize: 28.sp, fontWeight: FontWeight.w400)),
              ]),
            ),
            InfPendingChip(count: _store.pending.length),
          ]),
          bottom: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            EssSegmented(
              labels: const ['IDP', 'Talent Development'],
              badges: [open(ProgramKind.idp), open(ProgramKind.talent)],
              selected: idp ? 0 : 1,
              onDark: true,
              onChanged: (i) => c.setKind(i == 0 ? ProgramKind.idp : ProgramKind.talent),
            ),
            if (tabs.length > 1) ...[
              SizedBox(height: 10.sp),
              EssUnderlineTabs(
                labels: tabs,
                badges: [for (final t in tabs) t == 'Mentoring' ? _store.mentoringEntries(ProgramKind.idp).where((e) => !e.reviewed).length : 0],
                selected: tab,
                onSelected: (i) => c.tab.value = i,
              ),
            ],
            if (tabs[tab] == 'My Task' && program != null) ...[
              SizedBox(height: 16.sp),
              _ProgramCard(program: program, controller: c),
            ],
          ]),
        ),
        children: [
          if (online && net.loading.contains(c.kind.value))
            const LoadingView(count: 4, itemHeight: 72)
          else if (online && !ready && error != null)
            ErrorView(title: "Couldn't load @value".trWith({'value': idp ? 'IDP' : 'Talent Development'.tr}), message: error, onRetry: c.reloadOnline)
          else if (!ready)
            InfNeedsDownload(what: idp ? 'IDP' : 'Talent Development')
          else ...[
            if (online && error != null) EssInfoNote("Couldn't refresh: @error".trWith({'error': error}), icon: Icons.warning_amber_rounded),
            ...switch (tabs[tab]) {
                'Mentoring' => _mentoring(),
                'Talent' => _feed(),
                'My Mentee' => idp ? _mentees() : _talentMentees(),
                _ => _myTasks(),
              },
          ],
        ],
      );
    });
  }

  List<Widget> _myTasks() {
    final kind = c.kind.value;
    final p = _store.myProgram(kind);
    final tasks = _store.myTasks(kind);
    if (p == null && tasks.isEmpty) {
      return [
        EmptyView(
            title: kind == ProgramKind.idp ? 'No IDP for you yet'.tr : 'You are not in a Talent batch'.tr,
            message: _store.needsDownload ? 'Programs from HR show here after the next download.'.tr : 'Programs from HR show here once HR adds you.'.tr,
            icon: Icons.school_outlined)
      ];
    }
    final talent = kind == ProgramKind.talent;
    final done = talent ? tasks.where(_store.targetDone).toList() : <InfTarget>[];
    final open = tasks.where((t) => !done.contains(t)).toList();
    return [
      for (final period in TargetPeriod.values)
        if (open.any((t) => t.period == period)) ...[
          _PeriodTitle(period: period, counts: c.countFor(period)),
          for (final t in open.where((t) => t.period == period)) _TaskRow(target: t),
        ],
      if (done.isNotEmpty) ...[
        EssSectionLabel('Completed'.tr, trailing: Text(done.length == 1 ? '1 target'.tr : '@n targets'.trWith({'n': '${done.length}'}), style: AppText.caption)),
        for (final t in done) _TaskRow(target: t),
      ],
      SizedBox(height: 24.sp),
    ];
  }

  List<Widget> _mentoring() {
    final list = c.mentoring;
    return [
      EssChipBar(labels: ControllerMyTask.mentoringFilters, selected: c.mentoringFilter.value, onSelected: (i) => c.mentoringFilter.value = i),
      SizedBox(height: 8.sp),
      Text('Entries from people you mentor or are PIC for'.tr, style: AppText.caption),
      if (list.isEmpty) EmptyView(title: 'Nothing to review'.tr, message: 'New entries from your mentees show here.'.tr, icon: Icons.task_alt_rounded),
      for (final e in list) _EntryCard(entry: e, showTarget: true),
      SizedBox(height: 24.sp),
    ];
  }

  List<Widget> _feed() {
    final list = c.feed;
    final batch = _store.myProgram(ProgramKind.talent)?.batch;
    return [
      Text('Visible to everyone in @value and their leaders'.trWith({'value': batch ?? 'your batch'.tr}), style: AppText.caption),
      if (list.isEmpty) EmptyView(title: 'No shared results yet'.tr, icon: Icons.forum_outlined),
      for (final e in list) _EntryCard(entry: e, showTarget: true, feed: true),
      SizedBox(height: 24.sp),
    ];
  }

  List<Widget> _mentees() {
    final list = c.mentees;
    final all = _store.mentees(ProgramKind.idp);
    return [
      EssChipBar(
        labels: ['All @allCount'.trWith({'allCount': '${all.length}'}), 'As Mentor @value'.trWith({'value': '${all.where(_store.isMentor).length}'}), 'As PIC @n'.trWith({'n': '${all.where((p) => !_store.isMentor(p)).length}'})],
        selected: c.menteeFilter.value,
        onSelected: (i) => c.menteeFilter.value = i,
      ),
      SizedBox(height: 8.sp),
      if (list.isEmpty) EmptyView(title: 'No mentees'.tr, message: all.isEmpty ? 'People whose IDP you mentor show here.'.tr : 'No mentees in this filter.'.tr, icon: Icons.groups_outlined),
      for (final p in list)
        _MenteeCard(
          program: p,
          caption: [
            _period(p),
            if (_store.toReview(p.id) > 0) '@value to review'.trWith({'value': '${_store.toReview(p.id)}'}) else 'up to date'.tr,
          ].join(' · '),
          onTap: () => Get.to(() => ScreenMenteeDetail(programId: p.id)),
        ),
      SizedBox(height: 24.sp),
    ];
  }

  List<Widget> _talentMentees() {
    final list = c.talentMentees;
    return [
      EssSearchField(hint: 'Search by name'.tr, text: c.menteeQuery.value, onChanged: (v) => c.menteeQuery.value = v),
      SizedBox(height: 8.sp),
      if (list.isEmpty) EmptyView(title: 'No mentees'.tr, message: 'People in Talent Development you lead show here.'.tr, icon: Icons.groups_outlined),
      for (final p in list)
        Builder(builder: (_) {
          final ts = _store.targetsOf(p.id);
          final done = ts.where(_store.targetDone).length;
          final review = _store.toReview(p.id);
          return _MenteeCard(
            program: p,
            caption: [
              '@done of @tsCount targets done'.trWith({'done': '$done', 'tsCount': '${ts.length}'}),
              if (review > 0) '@review entr@value to review'.trWith({'review': '$review', 'value': review == 1 ? 'y' : 'ies'}),
              if (ratingsEnabled && p.ratings.isNotEmpty) '${p.ratings.length} rating${p.ratings.length == 1 ? '' : 's'}',
            ].join(' · '),
            onTap: () => Get.to(() => ScreenMenteeReview(programId: p.id)),
            actions: [
              EssButton(label: 'Face Card'.tr, variant: EssButtonVariant.secondary, size: EssButtonSize.small, onPressed: () => openPersonFaceCard(p.menteeNik)),
              if (ratingsEnabled) EssButton(label: 'Lihat nilai'.tr, size: EssButtonSize.small, onPressed: () => openTalentRatings(p.id)),
            ],
          );
        }),
      SizedBox(height: 24.sp),
    ];
  }
}

class _TaskRow extends StatelessWidget {
  const _TaskRow({required this.target});

  final InfTarget target;

  @override
  Widget build(BuildContext context) {
    final status = _taskStatus(target);
    final p = _store.program(target.programId);
    final forOthers = p != null && p.menteeNik != _store.me;
    // Warna dari keadaan entri, bukan dari teks status (teks itu diterjemahkan).
    final e = _store.currentEntry(target, author: _store.me);
    final (pillFg, pillBg) = e == null
        ? (appTextMuted, appSurfaceMuted)
        : _store.isPending(e.id)
            ? (appBlue, appBlueSoft)
            : !e.reviewed
                ? (appWarning, appWarningSoft)
                : isGoodQuality(e.quality)
                    ? (appSuccess, appSuccessSoft)
                    : (appDanger, appDangerSoft);
    return InkWell(
      onTap: () => Get.to(() => ScreenTaskDetail(targetId: target.id)),
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 12.sp),
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
        child: Row(children: [
          // Canvas: lingkaran kosong = belum, centang biru = sudah dicatat periode ini.
          Container(
            width: 24.sp,
            height: 24.sp,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: status == null ? null : appBlue,
              border: status == null ? Border.all(color: appLineStrong, width: 1.5) : null,
            ),
            child: status == null ? null : Icon(Icons.check_rounded, size: 15.sp, color: appWhite),
          ),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(target.title, style: AppText.bodyStrong.copyWith(color: status == null ? appInk : appTextMuted)),
              SizedBox(height: 2.sp),
              if (status == null)
                Text(
                        [target.competency, target.period.label.toLowerCase(), target.quantity, if (forOthers) 'for @menteeName'.trWith({'menteeName': p.menteeName})]
                            .whereType<String>()
                            .join(' · '),
                        style: AppText.caption)
              else
                Container(
                  padding: EdgeInsets.symmetric(horizontal: 8.sp, vertical: 2.sp),
                  decoration: BoxDecoration(color: pillBg, borderRadius: BorderRadius.circular(radiusPill)),
                  child: Text(status, style: AppText.badge.copyWith(fontSize: 11.5.sp, color: pillFg)),
                ),
            ]),
          ),
          if (status == null) ...[
            SizedBox(width: 8.sp),
            _LogButton(filled: target.period == TargetPeriod.daily, onTap: () => openLogEntry(target)),
          ],
        ]),
      ),
    );
  }
}

class _MenteeCard extends StatelessWidget {
  const _MenteeCard({required this.program, required this.caption, this.onTap, this.actions = const []});

  final InfProgram program;
  final String caption;
  final VoidCallback? onTap;
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final mentor = _store.isMentor(program);
    final talent = program.kind == ProgramKind.talent;
    return EssCard(
      onTap: onTap,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          EssAvatar(initials: EssAvatar.initialsOf(program.menteeName), size: 38),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(program.menteeName, style: AppText.bodyStrong),
              if (program.menteePosition != null) Text(program.menteePosition!, style: AppText.caption),
            ]),
          ),
          EssBadge(label: mentor ? (talent ? 'Leader'.tr : 'Mentor'.tr) : 'PIC'),
        ]),
        SizedBox(height: 10.sp),
        Text([program.title, if (!mentor) 'mentor ${program.mentorName}'].join(' · '), style: AppText.body),
        SizedBox(height: 6.sp),
        InfProgress(value: _store.progress(program.id)),
        SizedBox(height: 4.sp),
        Text(caption, style: AppText.caption),
        if (actions.isNotEmpty) ...[
          SizedBox(height: 10.sp),
          Row(children: [
            for (var i = 0; i < actions.length; i++) ...[if (i > 0) SizedBox(width: 8.sp), Expanded(child: actions[i])]
          ]),
        ],
      ]),
    );
  }
}

/// Kartu program di header My Task (canvas): judul, mentor, persen, bar putih, hitungan per periode.
class _ProgramCard extends StatelessWidget {
  const _ProgramCard({required this.program, required this.controller});

  final InfProgram program;
  final ControllerMyTask controller;

  @override
  Widget build(BuildContext context) {
    final p = program;
    final progress = _store.progress(p.id);
    return Container(
      padding: EdgeInsets.all(14.sp),
      decoration: BoxDecoration(color: appOnDarkCard, borderRadius: BorderRadius.circular(radiusCard), border: Border.all(color: appOnDarkCardLine)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(p.title, style: AppText.bodyStrong.copyWith(fontSize: 16.sp, color: appOnDark)),
              SizedBox(height: 2.sp),
              // Talent Development (HRIS) tidak punya tanggal mulai/selesai: tanpa " · " kosong di akhir.
              Text(['${p.kind == ProgramKind.talent ? 'Leader'.tr : 'Mentor'.tr} ${p.mentorName}', _period(p)].where((s) => s.isNotEmpty).join(' · '),
                  style: AppText.caption.copyWith(color: appOnDarkFaint)),
              if (p.kind == ProgramKind.talent && (p.description ?? '').isNotEmpty) ...[
                SizedBox(height: 2.sp),
                Text(p.description!, maxLines: 2, overflow: TextOverflow.ellipsis, style: AppText.caption.copyWith(color: appOnDarkFaint)),
              ],
            ]),
          ),
          SizedBox(width: 10.sp),
          Text('${(progress * 100).round()}%', style: AppText.display.copyWith(fontSize: 24.sp)),
        ]),
        SizedBox(height: 12.sp),
        ClipRRect(
          borderRadius: BorderRadius.circular(radiusPill),
          child: LinearProgressIndicator(value: progress.clamp(0, 1), minHeight: 6.sp, color: appWhite, backgroundColor: appOnDarkCardLine),
        ),
        SizedBox(height: 12.sp),
        Row(children: [
          for (final period in TargetPeriod.values)
            Expanded(
              child: Builder(builder: (_) {
                final (d, n) = controller.countFor(period);
                return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(period.group, style: AppText.caption.copyWith(fontSize: 11.sp, color: appOnDarkFaint), maxLines: 1, overflow: TextOverflow.ellipsis),
                  SizedBox(height: 2.sp),
                  Text(n == 0 ? '0/0' : '$d/$n', style: AppText.bodyStrong.copyWith(fontSize: 16.sp, color: appOnDark)),
                ]);
              }),
            ),
        ]),
      ]),
    );
  }
}

/// Judul periode di My Task (canvas: "Today · 1 of 2 done", "This week · due Sun 11 Oct").
class _PeriodTitle extends StatelessWidget {
  const _PeriodTitle({required this.period, required this.counts});

  final TargetPeriod period;
  final (int, int) counts;

  @override
  Widget build(BuildContext context) {
    final now = DateTime.now();
    final (d, n) = counts;
    final note = switch (period) {
      TargetPeriod.weekly => 'due ${DateFormat('EEE d MMM').format(now.add(Duration(days: 7 - now.weekday)))}',
      TargetPeriod.periodic => 'any time before due'.tr,
      _ => '@d of @n done'.trWith({'d': '$d', 'n': '$n'}),
    };
    return Padding(
      padding: EdgeInsets.only(top: 18.sp, bottom: 2.sp),
      child: Row(children: [
        Expanded(child: Text(period.group, style: AppText.title.copyWith(fontWeight: FontWeight.w500))),
        Text(note, style: AppText.caption),
      ]),
    );
  }
}

/// Tombol "Log" kecil: biru penuh untuk tugas hari ini, garis biru untuk yang lain (canvas MyTask).
class _LogButton extends StatelessWidget {
  const _LogButton({required this.filled, required this.onTap});

  final bool filled;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: filled ? appBlue : appWhite,
      shape: StadiumBorder(side: filled ? BorderSide.none : const BorderSide(color: appBlueBorder)),
      child: InkWell(
        customBorder: const StadiumBorder(),
        onTap: onTap,
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: 16.sp, vertical: 7.sp),
          child: Text('Log'.tr, style: AppText.label.copyWith(fontWeight: FontWeight.w500, color: filled ? appWhite : appBlue)),
        ),
      ),
    );
  }
}
