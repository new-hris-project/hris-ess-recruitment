import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/screen/screen_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/face_card/controller/controller_face_card.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/face_card/model/model_face_card.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/offline_data/model/model_offline.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_online.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/model/model_informance.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/widgets/informance_widgets.dart';

void openFaceCardSearch() {
  // Selalu baru: online mode memuat daftar dari server setiap kali layar dibuka.
  Get.delete<ControllerFaceCardSearch>(force: true);
  Get.put(ControllerFaceCardSearch());
  Get.to(() => const ScreenFaceCardSearch());
}

/// Buka Face Card satu orang di tab [tab]. Kalau datanya belum diunduh, arahkan ke pencarian.
void openFaceCard(String nik, {int tab = 0}) {
  final store = InformanceStore.to;
  if (!store.onlineMode.value && store.employee(nik) == null) {
    CustomToast.info(store.has(SyncPart.employees) ? 'This person is not on this phone'.tr : 'Download Face Card data first'.tr);
    openFaceCardSearch();
    return;
  }
  Get.delete<ControllerFaceCard>(tag: nik, force: true);
  Get.put(ControllerFaceCard(nik, tab: tab), tag: nik);
  Get.to(() => ScreenFaceCard(nik: nik), preventDuplicates: false);
}

/// Pencarian Face Card (canvas FaceCardSearch): semua orang yang boleh dilihat, dicari dari nama atau jabatan.
class ScreenFaceCardSearch extends StatelessWidget {
  const ScreenFaceCardSearch({super.key});

  ControllerFaceCardSearch get c => Get.find<ControllerFaceCardSearch>();

  @override
  Widget build(BuildContext context) {
    final store = InformanceStore.to;
    return Obx(() {
      final list = c.results;
      final online = store.onlineMode.value;
      final net = InformanceOnline.to;
      final ready = online ? net.employeesLoaded.value : store.has(SyncPart.employees);
      return EssScaffold(
        onRefresh: online ? c.reload : null,
        header: EssHeader(
          eyebrow: 'MSS',
          title: 'Face Card'.tr,
          bottom: EssSearchField(hint: 'Search by name or job title'.tr, text: c.query.value, onChanged: (v) => c.query.value = v),
        ),
        children: [
          if (online && net.employeesLoading.value)
            const LoadingView(count: 6, itemHeight: 56)
          else if (online && !ready && net.employeesError.value != null)
            ErrorView(title: "Couldn't load Face Card".tr, message: net.employeesError.value!, onRetry: c.reload)
          else if (!ready)
            InfNeedsDownload(what: 'Face Card'.tr)
          else ...[
            if (online && net.employeesError.value != null) EssInfoNote("Couldn't refresh: @value".trWith({'value': '${net.employeesError.value}'}), icon: Icons.warning_amber_rounded),
            Padding(
              padding: EdgeInsets.only(bottom: 4.sp),
              child: Text(
                c.query.value.trim().isEmpty
                    ? 'Everyone you can see on Face Card · @listCount people'.trWith({'listCount': '${list.length}'})
                    : '${list.length} ${list.length == 1 ? 'person matches' : 'people match'} "${c.query.value.trim()}"',
                style: AppText.caption,
              ),
            ),
            if (list.isEmpty) EmptyView(title: 'No one found'.tr, message: 'Try another name or job title.'.tr, icon: Icons.search_off_rounded),
            for (final e in list)
              InfPersonRow(
                  name: e.name,
                  subtitle: e.subtitle,
                  highlight: c.query.value,
                  trailing: Icon(Icons.chevron_right_rounded, size: 18.sp, color: appTextFaint),
                  onTap: () => openFaceCard(e.nik)),
          ],
        ],
      );
    });
  }
}

/// Face Card satu karyawan (canvas FaceCard, FaceCardNotes (PDR), FaceCardPA, FaceCardKpi, FaceCardAssessment, FaceCardIdp).
/// Hanya dibaca. Tab berupa chip seperti My Info.
class ScreenFaceCard extends StatelessWidget {
  const ScreenFaceCard({super.key, required this.nik});

  final String nik;

  ControllerFaceCard get c =>
      Get.isRegistered<ControllerFaceCard>(tag: nik) ? Get.find<ControllerFaceCard>(tag: nik) : Get.put(ControllerFaceCard(nik), tag: nik);

  @override
  Widget build(BuildContext context) {
    final store = InformanceStore.to;
    final c = this.c;
    return Obx(() {
      final online = store.onlineMode.value;
      final net = InformanceOnline.to;
      if (online && (net.detailLoading.contains(nik) || !net.details.containsKey(nik))) {
        final error = net.detailErrors[nik];
        return EssScaffold(
          header: EssHeader(title: store.employee(nik)?.name ?? 'Face Card'.tr),
          children: [
            if (error != null && !net.detailLoading.contains(nik))
              ErrorView(title: "Couldn't load this Face Card".tr, message: error, onRetry: c.reload)
            else
              const LoadingView(count: 5, itemHeight: 64),
          ],
        );
      }
      final e = store.employee(nik);
      if (e == null) {
        return EssScaffold(
          header: EssHeader(title: 'Face Card'.tr),
          children: [EmptyView(title: 'Not on this phone'.tr, message: 'Download Face Card data again.'.tr)],
        );
      }
      final (all, atLocation, inPosition) = e.tenure();
      final move = e.lastMovement;
      return EssScaffold(
        onRefresh: online ? c.reload : null,
        header: EssHeader(
          bright: true,
          titleWidget: Row(children: [
            if (e.photo != null)
              CircleAvatar(radius: 26.sp, backgroundImage: MemoryImage(base64Decode(e.photo!)))
            else
              EssAvatar(initials: EssAvatar.initialsOf(e.name), size: 52, onDark: true),
            SizedBox(width: 12.sp),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(['Face Card'.tr, if (e.age != null) '@age yrs'.trWith({'age': '${e.age}'})].join(' · ').toUpperCase(), style: AppText.eyebrow),
                Text(e.name, style: AppText.display.copyWith(fontSize: 24.sp, fontWeight: FontWeight.w400)),
                Text(e.subtitle, style: AppText.label.copyWith(color: appOnDarkMuted)),
              ]),
            ),
          ]),
          bottom: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Wrap(spacing: 22.sp, runSpacing: 10.sp, children: [
              EssHeaderStat('From first join'.tr, formatMonths(all)),
              EssHeaderStat('At location'.tr, formatMonths(atLocation)),
              EssHeaderStat('In position'.tr, formatMonths(inPosition)),
            ]),
            if (move != null) ...[
              SizedBox(height: 10.sp),
              Text('Last movement · from @from, @value'.trWith({'from': move.from, 'value': DateFormat('MMM y').format(move.when)}), style: AppText.caption.copyWith(color: appOnDarkMuted)),
            ],
            SizedBox(height: 14.sp),
            EssChipBar(labels: ControllerFaceCard.tabs, selected: c.tab.value, onDark: true, onSelected: (i) => c.tab.value = i),
          ]),
        ),
        children: [
          ...switch (c.tab.value) {
            1 => _pdr(e),
            2 => _pa(e),
            3 => _kpi(),
            4 => _assessment(e),
            5 => _idp(c, e),
            _ => _basic(e),
          },
        ],
      );
    });
  }

  static Widget _empty(String what) => EmptyView(
      title: 'No data yet'.tr, message: InformanceStore.to.onlineMode.value ? 'No @what for this person yet.'.trWith({'what': what}) : 'No @what for this person on this phone.'.trWith({'what': what}), icon: Icons.inbox_outlined);

  // ---- Basic Info: career path, job experience, education ----

  List<Widget> _basic(InfEmployee e) => [
        EssSectionLabel('Job history'.tr, trailing: Text('${e.jobs.length} position${e.jobs.length == 1 ? '' : 's'}', style: AppText.caption)),
        if (e.jobs.isEmpty) Text(InformanceStore.to.onlineMode.value ? 'No job history yet.'.tr : 'No job history on this phone.'.tr, style: AppText.caption) else _CareerPath(jobs: e.jobs),
        if (e.experience.isNotEmpty) ...[
          EssSectionLabel('Job experience'.tr),
          for (final h in e.experience) _HistoryRow(h, icon: Icons.work_outline_rounded, experience: true),
        ],
        if (e.education.isNotEmpty) ...[
          EssSectionLabel('Education'.tr),
          for (final h in e.education) _HistoryRow(h, icon: Icons.school_outlined),
        ],
        SizedBox(height: 16.sp),
      ];

  // ---- PDR ----

  List<Widget> _pdr(InfEmployee e) => [
        Padding(padding: EdgeInsets.only(bottom: 8.sp), child: Text('Personal development review from the yearly review. Read only.'.tr, style: AppText.caption)),
        if (e.pdr.isEmpty) _empty('PDR'),
        for (final p in [...e.pdr]..sort((a, b) => b.year.compareTo(a.year))) _PdrCard(p),
        SizedBox(height: 16.sp),
      ];

  // ---- PA ----

  List<Widget> _pa(InfEmployee e) {
    final years = e.pa.keys.toList()..sort((a, b) => b.compareTo(a));
    return [
      Padding(padding: EdgeInsets.only(bottom: 4.sp), child: Text('Performance appraisal grade per year, newest first.'.tr, style: AppText.caption)),
      if (years.isEmpty) _empty('performance appraisal'.tr),
      for (final (i, y) in years.indexed) _PaRow(year: y, grade: e.pa[y]!, first: i == 0, last: i == years.length - 1),
      if (years.isNotEmpty)
        Padding(padding: EdgeInsets.only(top: 10.sp), child: Text('Color follows the grade letter: A green, B blue, C amber, D red.'.tr, style: AppText.caption)),
      SizedBox(height: 16.sp),
    ];
  }

  // ---- KPI (sama dengan My KPI, untuk orang ini) ----

  /// KPI belum dikerjakan (personal dashboard belum tersambung): hanya status In development, tanpa angka.
  List<Widget> _kpi() => [
        EssDevNote(title: 'KPI is in development'.tr, message: "This person's KPI shows here once the personal dashboard is connected.".tr),
        SizedBox(height: 16.sp),
      ];

  // ---- Assessment ----

  List<Widget> _assessment(InfEmployee e) => [
        Padding(padding: EdgeInsets.only(bottom: 8.sp), child: Text('Results from the assessment. Read only.'.tr, style: AppText.caption)),
        if (e.assessments.isEmpty) _empty('assessment'),
        for (final a in e.assessments)
          EssCard(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              for (final (i, (label, value, _)) in a.fields.indexed) ...[
                if (i > 0) Divider(height: 20.sp, color: appSurfaceMuted),
                Text(label, style: AppText.label.copyWith(color: appBlue, fontWeight: FontWeight.w600)),
                SizedBox(height: 4.sp),
                Text((value ?? '').isEmpty ? '-' : value!, style: AppText.body),
              ],
            ]),
          ),
        SizedBox(height: 16.sp),
      ];

  // ---- IDP: target orang ini, IDP PDR atau IDP Talent ----

  List<Widget> _idp(ControllerFaceCard c, InfEmployee e) {
    final store = InformanceStore.to;
    final kind = c.idpKind.value;
    final p = store.programOf(e.nik, kind);
    final ts = p == null ? <InfTarget>[] : store.targetsOf(p.id);
    return [
      EssSegmented(
          labels: ['IDP PDR'.tr, 'IDP Talent'],
          selected: kind == ProgramKind.idp ? 0 : 1,
          onChanged: (i) => c.idpKind.value = i == 0 ? ProgramKind.idp : ProgramKind.talent),
      SizedBox(height: 12.sp),
      if (store.onlineMode.value && InformanceOnline.to.loading.contains(kind))
        const LoadingView(count: 3, itemHeight: 64)
      else if (store.onlineMode.value && !InformanceOnline.to.loaded.contains(kind) && InformanceOnline.to.errors[kind] != null)
        ErrorView(title: "Couldn't load @value".trWith({'value': kind == ProgramKind.idp ? 'IDP' : 'Talent Development'.tr}), message: InformanceOnline.to.errors[kind]!, onRetry: c.loadIdpOnline)
      else if (!store.onlineMode.value && !store.has(kind == ProgramKind.idp ? SyncPart.idp : SyncPart.talent))
        InfNeedsDownload(what: kind == ProgramKind.idp ? 'IDP' : 'Talent Development')
      else if (ts.isEmpty)
        _empty(kind == ProgramKind.idp ? 'IDP targets'.tr : 'Talent targets'.tr)
      else ...[
        for (final period in TargetPeriod.values)
          if (ts.any((t) => t.period == period)) ...[
            Padding(padding: EdgeInsets.only(top: 6.sp, bottom: 8.sp), child: Text(period.label, style: AppText.bodyStrong)),
            for (final t in ts.where((t) => t.period == period)) _TargetCard(target: t, menteeNik: e.nik),
          ],
        Text('Grouped like My Task: Daily, Weekly, Monthly, Periodic. Tap a target to see its entries.'.tr, style: AppText.caption),
      ],
      SizedBox(height: 16.sp),
    ];
  }
}

/// Riwayat jabatan sebagai "career path": bar waktu per jabatan, lalu kartu per jabatan (terbaru dulu)
/// dengan lama menjabat dan keterangan perpindahan di antaranya.
class _CareerPath extends StatelessWidget {
  const _CareerPath({required this.jobs});

  final List<InfHistory> jobs;

  static const _older = appLineStrong;

  Color _color(int i) => i == 0 ? appInk : (i == 1 ? appChartLeave : _older);

  /// Keterangan pindah dari [older] ke [newer].
  static String? _change(InfHistory newer, InfHistory older) {
    final pos = newer.title != older.title, loc = (newer.place ?? '').split(' · ').first != (older.place ?? '').split(' · ').first;
    final from = (older.place ?? '').split(' · ').first;
    final when = newer.start == null ? '' : ' · ${DateFormat('MMM y').format(newer.start!)}';
    if (pos && loc) return 'New position and moved from @from@when'.trWith({'from': from, 'when': when});
    if (pos) return 'New position, same location@when'.trWith({'when': when});
    if (loc) return 'Moved from @from@when'.trWith({'from': from, 'when': when});
    return null;
  }

  @override
  Widget build(BuildContext context) {
    final months = [for (final j in jobs) j.months().clamp(1, 1200)];
    final total = months.fold<int>(0, (a, m) => a + m);
    final first = jobs.last.start;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Container(
        padding: EdgeInsets.all(14.sp),
        decoration: BoxDecoration(color: appSurfaceMuted, borderRadius: BorderRadius.circular(radiusCard)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(child: Text('Career path'.tr, style: AppText.label.copyWith(color: appInkSoft))),
            Text('@value in company'.trWith({'value': formatMonths(total)}), style: AppText.label.copyWith(color: appInk, fontWeight: FontWeight.w600)),
          ]),
          SizedBox(height: 10.sp),
          Semantics(
            label: 'Time in each position: @value'.trWith({'value': [for (var i = 0; i < jobs.length; i++) '${jobs[i].title} ${formatMonths(months[i])}'].join(', ')}),
            child: Row(children: [
              // Terlama di kiri, sekarang di kanan.
              for (var i = jobs.length - 1; i >= 0; i--) ...[
                Expanded(
                    flex: months[i],
                    child: Container(height: 10.sp, decoration: BoxDecoration(color: _color(i), borderRadius: BorderRadius.circular(radiusPill)))),
                if (i > 0) SizedBox(width: 3.sp),
              ],
            ]),
          ),
          SizedBox(height: 6.sp),
          Row(children: [
            Expanded(child: Text(first == null ? '' : DateFormat('MMM y').format(first), style: AppText.caption)),
            Text('now · @value'.trWith({'value': formatMonths(total)}), style: AppText.caption),
          ]),
        ]),
      ),
      SizedBox(height: 12.sp),
      for (var i = 0; i < jobs.length; i++) ...[
        _JobCard(job: jobs[i], color: _color(i), months: months[i]),
        if (i + 1 < jobs.length && _change(jobs[i], jobs[i + 1]) != null)
          Padding(
            padding: EdgeInsets.fromLTRB(18.sp, 5.sp, 0, 5.sp),
            child: Row(children: [
              Icon(Icons.arrow_upward_rounded, size: 14.sp, color: appTextMuted),
              SizedBox(width: 8.sp),
              Expanded(child: Text(_change(jobs[i], jobs[i + 1])!, style: AppText.caption)),
            ]),
          )
        else if (i + 1 < jobs.length)
          SizedBox(height: 8.sp),
      ],
    ]);
  }
}

class _JobCard extends StatelessWidget {
  const _JobCard({required this.job, required this.color, required this.months});

  final InfHistory job;
  final Color color;
  final int months;

  @override
  Widget build(BuildContext context) {
    final now = job.current;
    String m(DateTime? d) => d == null ? '' : DateFormat('MMM y').format(d);
    return Container(
      padding: EdgeInsets.fromLTRB(14.sp, 12.sp, 14.sp, 12.sp),
      decoration: BoxDecoration(
        color: now ? appBlueSoft : appWhite,
        borderRadius: BorderRadius.circular(radiusCard),
        border: Border.all(color: now ? appBlueBorder : appLine),
      ),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Container(width: 10.sp, height: 10.sp, decoration: BoxDecoration(color: color, shape: BoxShape.circle)),
          SizedBox(width: 8.sp),
          Expanded(child: Text(job.title, style: AppText.bodyStrong.copyWith(fontSize: 15.sp))),
          if (now) EssBadge(label: 'Current'.tr, color: appWhite, background: appInk),
        ]),
        SizedBox(height: 6.sp),
        if (job.company != null) Text(job.company!, style: AppText.label.copyWith(color: appInkSoft)),
        if (job.place != null) Text(job.place!, style: AppText.caption),
        Divider(height: 16.sp, color: now ? appBlueBorder : appSurfaceMuted),
        Row(children: [
          Expanded(
              child: Text([if (job.start != null) '${m(job.start)} – ${now ? 'now' : m(job.end)}', job.status].whereType<String>().join(' · '),
                  style: AppText.caption)),
          Text(formatMonths(months), style: AppText.label.copyWith(color: appInk, fontWeight: FontWeight.w600)),
        ]),
      ]),
    );
  }
}

class _HistoryRow extends StatelessWidget {
  const _HistoryRow(this.h, {required this.icon, this.experience = false});

  final InfHistory h;
  final IconData icon;

  /// Pengalaman kerja: perusahaan di atas, "tahun · jabatan" di bawah. Pendidikan: jurusan di atas, institusi di bawah.
  final bool experience;

  @override
  Widget build(BuildContext context) => Container(
        padding: EdgeInsets.symmetric(vertical: 10.sp),
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
        child: Row(children: [
          Container(
            width: 36.sp,
            height: 36.sp,
            decoration: BoxDecoration(color: appSurfaceMuted, borderRadius: BorderRadius.circular(10.sp)),
            child: Icon(icon, size: 18.sp, color: appInkSoft),
          ),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(experience ? (h.place ?? h.title) : h.title, style: AppText.bodyStrong),
              Text(experience ? [h.from, h.title].whereType<String>().join(' · ') : (h.place ?? ''), style: AppText.caption),
            ]),
          ),
        ]),
      );
}

class _PdrCard extends StatelessWidget {
  const _PdrCard(this.p);

  final InfPdr p;

  (Color, Color, IconData) get _rec => switch (p.recommendation) {
        'Dipertahankan' => (appSuccess, appSuccessSoft, Icons.thumb_up_alt_outlined),
        'Promosi' => (appBlue, appBlueSoft, Icons.trending_up_rounded),
        'Rotasi' => (appWarning, appWarningSoft, Icons.swap_horiz_rounded),
        'Terminasi' => (appDanger, appDangerSoft, Icons.cancel_outlined),
        _ => (appTextMuted, appSurfaceMuted, Icons.help_outline_rounded),
      };

  @override
  Widget build(BuildContext context) {
    final (fg, bg, icon) = _rec;
    return EssCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(child: Text('PDR ${p.year}', style: AppText.title.copyWith(fontWeight: FontWeight.w600))),
          if (p.predikat != null) EssBadge(label: p.predikat!, color: appInk, background: appSurfaceMuted, icon: Icons.star_rounded),
        ]),
        SizedBox(height: 10.sp),
        Text('Strength'.tr, style: AppText.caption.copyWith(color: appSuccess, fontWeight: FontWeight.w600)),
        Text((p.strength ?? '').isEmpty ? '-' : p.strength!, style: AppText.body),
        SizedBox(height: 8.sp),
        Text('Weakness'.tr, style: AppText.caption.copyWith(color: appDanger, fontWeight: FontWeight.w600)),
        Text((p.weakness ?? '').isEmpty ? '-' : p.weakness!, style: AppText.body),
        if (p.recommendation != null) ...[
          Divider(height: 20.sp, color: appSurfaceMuted),
          Row(children: [
            Expanded(child: Text('Recommendation'.tr, style: AppText.caption)),
            EssBadge(label: p.recommendationLabel!, color: fg, background: bg, icon: icon),
          ]),
        ],
      ]),
    );
  }
}

class _PaRow extends StatelessWidget {
  const _PaRow({required this.year, required this.grade, required this.first, required this.last});

  final String year;
  final String grade;
  final bool first;
  final bool last;

  (Color, Color) get _colors => switch (grade.trim().toUpperCase().characters.firstOrNull) {
        'A' => (appSuccess, appSuccessSoft),
        'B' => (appBlue, appBlueSoft),
        'C' => (appWarning, appWarningSoft),
        'D' => (appDanger, appDangerSoft),
        _ => (appTextMuted, appSurfaceMuted),
      };

  @override
  Widget build(BuildContext context) {
    final (fg, bg) = _colors;
    return SizedBox(
      height: 60.sp,
      child: Row(children: [
        SizedBox(
          width: 20.sp,
          child: Column(children: [
            Expanded(child: Container(width: 2, color: first ? Colors.transparent : appLine)),
            Container(width: 12.sp, height: 12.sp, decoration: BoxDecoration(shape: BoxShape.circle, color: appWhite, border: Border.all(color: fg, width: 2))),
            Expanded(child: Container(width: 2, color: last ? Colors.transparent : appLine)),
          ]),
        ),
        SizedBox(width: 12.sp),
        SizedBox(width: 56.sp, child: Text(year, style: AppText.bodyStrong.copyWith(fontSize: 16.sp))),
        Expanded(child: Container(height: 1, color: appSurfaceMuted)),
        SizedBox(width: 12.sp),
        Semantics(
          label: 'Grade @grade'.trWith({'grade': grade}),
          child: Container(
            constraints: BoxConstraints(minWidth: 44.sp),
            padding: EdgeInsets.symmetric(horizontal: 10.sp, vertical: 6.sp),
            alignment: Alignment.center,
            decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(10.sp)),
            child: Text(grade, style: AppText.bodyStrong.copyWith(color: fg, letterSpacing: 1)),
          ),
        ),
      ]),
    );
  }
}

/// Kartu target di tab IDP Face Card: progres, judul, Done/Pending (Informance IDPTargetPage).
class _TargetCard extends StatelessWidget {
  const _TargetCard({required this.target, required this.menteeNik});

  final InfTarget target;
  final String menteeNik;

  @override
  Widget build(BuildContext context) {
    final store = InformanceStore.to;
    final pct = store.targetProgress(target);
    final done = store.currentEntry(target, author: menteeNik) != null;
    final color = pct >= .75 ? appSuccess : appWarning;
    return EssCard(
      onTap: () => Get.to(() => ScreenTaskDetail(targetId: target.id)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Progress'.tr, style: AppText.caption.copyWith(fontSize: 11.sp)),
              SizedBox(height: 4.sp),
              ClipRRect(
                  borderRadius: BorderRadius.circular(radiusPill),
                  child: LinearProgressIndicator(value: pct, minHeight: 6.sp, color: color, backgroundColor: appLine)),
            ]),
          ),
          SizedBox(width: 10.sp),
          Text('${(pct * 100).round()}%', style: AppText.label.copyWith(color: color, fontWeight: FontWeight.w600)),
        ]),
        SizedBox(height: 10.sp),
        Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Expanded(child: Text(target.title, style: AppText.body)),
          SizedBox(width: 8.sp),
          done
              ? EssBadge(label: 'Done'.tr, color: appSuccess, background: appSuccessSoft)
              : const EssBadge(label: 'Pending', color: appDanger, background: appDangerSoft),
        ]),
      ]),
    );
  }
}
