part of 'screen_development.dart';

// Mentee IDP: detail program dan review entri.

/// Detail program mentee IDP (canvas MenteeDetail).
class ScreenMenteeDetail extends StatelessWidget {
  const ScreenMenteeDetail({super.key, required this.programId});

  final String programId;

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final p = _store.program(programId);
      if (p == null) return EssScaffold(header: const EssHeader(title: 'IDP'), children: [EmptyView(title: 'Not on this phone'.tr)]);
      final ts = _store.targetsOf(p.id);
      return EssScaffold(
        header: EssHeader(
          
          bright: true,
          eyebrow: 'IDP · @title'.trWith({'title': p.title}).toUpperCase(),
          title: p.menteeName,
          subtitle: p.menteePosition,
          bottom: Wrap(spacing: 18.sp, runSpacing: 8.sp, children: [
            EssHeaderStat('Mentor'.tr, p.mentorNik == _store.me ? 'You'.tr : p.mentorName),
            if (p.picName != null) EssHeaderStat('PIC', p.picNik == _store.me ? 'You'.tr : p.picName!),
            EssHeaderStat('Period'.tr, _period(p)),
          ]),
        ),
        children: [
          EssSectionLabel('Targets'.tr,
              trailing: Text('@value% · @value2 of @tsCount done'.trWith({'value': '${(_store.progress(p.id) * 100).round()}', 'value2': '${ts.where(_store.targetDone).length}', 'tsCount': '${ts.length}'}), style: AppText.caption)),
          for (final t in ts)
            Builder(builder: (_) {
              // Mentor melihat pekerjaan mentee (pengguna 10-12-2026): entri terakhir mentee dan jumlah entri per target.
              final all = _store.entriesOf(t.id);
              final last = all.where((e) => e.authorNik == p.menteeNik).firstOrNull ?? all.firstOrNull;
              final yours = (t.allowMentor && p.mentorNik == _store.me) || (t.allowPic && (t.picNik ?? p.picNik) == _store.me);
              return InkWell(
                onTap: () => Get.to(() => ScreenTaskDetail(targetId: t.id)),
                child: Container(
                  padding: EdgeInsets.symmetric(vertical: 12.sp),
                  decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
                  child: Row(children: [
                    Expanded(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text(t.period.label.toUpperCase(), style: AppText.eyebrow.copyWith(color: appTextMuted)),
                        Text(t.title, style: AppText.bodyStrong),
                        Text(
                            t.quantity == null
                                ? 'Logged by @value'.trWith({'value': t.loggedBy.join(', ')})
                                : '@value · logged by @value2'.trWith({'value': t.quantity!, 'value2': t.loggedBy.join(', ')}),
                            style: AppText.caption),
                        Text(
                            [
                              all.isEmpty ? 'Nothing logged yet.'.tr : '@n entries · last @date'.trWith({'n': '${all.length}', 'date': DateFormat('d MMM').format(all.first.date)}),
                              if (yours) 'you can log too'.tr,
                            ].join(' · '),
                            style: AppText.caption.copyWith(color: appInkSoft)),
                      ]),
                    ),
                    SizedBox(width: 8.sp),
                    if (last == null)
                      EssBadge(label: 'Not started'.tr, color: appTextMuted, background: appSurfaceMuted)
                    else
                      InfQualityBadge(last.quality),
                  ]),
                ),
              );
            }),
          SizedBox(height: 8.sp),
          Text('"Logged by" comes from the target setup. A target only shows in My Task for the roles allowed to log it.'.tr, style: AppText.caption),
        ],
      );
    });
  }
}


/// Review entri satu mentee (canvas MenteeReview): ringkasan dan entri yang menunggu review (kualitas wajib).
class ScreenMenteeReview extends StatelessWidget {
  const ScreenMenteeReview({super.key, required this.programId});

  final String programId;

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final p = _store.program(programId);
      if (p == null) return EssScaffold(header: EssHeader(title: 'Review'.tr), children: [EmptyView(title: 'Not on this phone'.tr)]);
      final ts = _store.targetsOf(p.id);
      final waiting = _store.entriesOfProgram(p.id).where((e) => !e.reviewed && _store.canReview(e)).toList();
      final talent = p.kind == ProgramKind.talent;
      (int, int) count(TargetPeriod period) {
        final list = ts.where((t) => t.period == period).toList();
        return (list.where((t) => _store.currentEntry(t, author: p.menteeNik) != null).length, list.length);
      }

      return EssScaffold(
        header: EssHeader(
          
          bright: true,
          eyebrow: 'Mentee · @value'.trWith({'value': talent ? 'Talent Development'.tr : 'IDP'}),
          title: p.menteeName,
          subtitle: p.title,
          actions: [EssHeaderPill(label: 'Face Card'.tr, onTap: () => openPersonFaceCard(p.menteeNik))],
          bottom: Wrap(spacing: 18.sp, runSpacing: 8.sp, children: [
            for (final (label, period) in [('Done today'.tr, TargetPeriod.daily), ('Week'.tr, TargetPeriod.weekly), ('Month'.tr, TargetPeriod.monthly)])
              Builder(builder: (_) {
                final (d, n) = count(period);
                return EssHeaderStat(label, n == 0 ? '–' : '$d / $n');
              }),
          ]),
        ),
        children: [
          if (talent && ratingsEnabled)
            EssCard(
              onTap: () => openTalentRatings(p.id),
              child: Row(children: [
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text('Penilaian · @ratingsCount rating@value'.trWith({'ratingsCount': '${p.ratings.length}', 'value': p.ratings.length == 1 ? '' : 's'}), style: AppText.bodyStrong),
                    Text('See every rating or give yours'.tr, style: AppText.caption),
                  ]),
                ),
                Icon(Icons.chevron_right_rounded, color: appTextMuted, size: 20.sp),
              ]),
            ),
          EssSectionLabel('Needs your review'.tr, trailing: Text('${waiting.length}', style: AppText.caption)),
          if (waiting.isEmpty) Text('Everything is reviewed.'.tr, style: AppText.caption),
          for (final e in waiting)
            EssCard(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(_store.target(e.targetId)?.title ?? '-', style: AppText.bodyStrong),
                Text(DateFormat('EEE d MMM').format(e.date), style: AppText.caption),
                SizedBox(height: 6.sp),
                Text(e.text, style: AppText.body),
                if (e.hasPhotos) ...[SizedBox(height: 8.sp), InfEntryPhotos(e)],
                SizedBox(height: 10.sp),
                _ResponseForm(key: ValueKey(e.id), entry: e, inline: true),
              ]),
            ),
          SizedBox(height: 24.sp),
        ],
      );
    });
  }
}
