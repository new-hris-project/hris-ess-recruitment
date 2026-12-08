part of 'screen_development.dart';

// Talent: hasil + komentar, penilaian.

/// Satu hasil Talent dan komentarnya (canvas TalentPost). Komentar dan review satu form.
class ScreenTalentPost extends StatelessWidget {
  const ScreenTalentPost({super.key, required this.entryId});

  final String entryId;

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final e = _store.viewEntries.firstWhereOrNull((x) => x.id == entryId);
      if (e == null) return EssScaffold(header: const EssHeader(title: 'Talent'), children: [EmptyView(title: 'Not on this phone'.tr)]);
      final t = _store.target(e.targetId);
      return EssScaffold(
        header: EssHeader(
            
            bright: true,
            eyebrow: 'Talent Development · @value'.trWith({'value': t?.period.label ?? ''}).toUpperCase(),
            title: e.authorNik == _store.me ? 'You'.tr : e.authorName,
            subtitle: '${t?.title ?? ''} · ${_ago(e.date)}'),
        bottomBar: EssBottomBar(children: [
          EssButton(label: 'Comment and rate quality'.tr, onPressed: () => openCommentSheet(e)),
        ]),
        children: [
          Text(e.text, style: AppText.body),
          if (e.photos.isNotEmpty) ...[SizedBox(height: 10.sp), EssPhotoGrid(images: e.photos, onOpen: (i) => FileService.openBase64(e.photos, index: i))],
          EssSectionLabel('Comments · @commentsCount'.trWith({'commentsCount': '${e.comments.length}'})),
          if (e.comments.isEmpty) Text('No comments yet.'.tr, style: AppText.caption),
          for (final c in e.comments)
            Padding(
              padding: EdgeInsets.symmetric(vertical: 8.sp),
              child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                EssAvatar(initials: c.authorNik == _store.me ? 'You'.tr : EssAvatar.initialsOf(c.authorName), size: 32),
                SizedBox(width: 10.sp),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text('${c.authorNik == _store.me ? 'You' : c.authorName} · ${_ago(c.time)}', style: AppText.caption),
                    if (c.quality != null) Padding(padding: EdgeInsets.symmetric(vertical: 2.sp), child: InfQualityBadge(c.quality)),
                    if (c.text.isNotEmpty) Text(c.text, style: AppText.body),
                  ]),
                ),
              ]),
            ),
          SizedBox(height: 24.sp),
        ],
      );
    });
  }
}

/// Lihat KPI seseorang: Face Card tab KPI (Informance PersonalDashboardMobileScreen dengan NIK-nya).
void openPersonKpi(String nik) => openFaceCard(nik, tab: ControllerFaceCard.kpiTab);

void openTalentRatings(String programId) => Get.to(() => ScreenTalentRatings(programId: programId));

/// Penilaian Talent (canvas TalentRating): semua penilaian yang pernah diberikan + tombol beri penilaian.
class ScreenTalentRatings extends StatelessWidget {
  const ScreenTalentRatings({super.key, required this.programId});

  final String programId;

  Future<void> _give(InfProgram p) async {
    Get.delete<ControllerTalentRating>(force: true);
    Get.put(ControllerTalentRating(p));
    await EssBottomSheet.show(title: 'Give a rating'.tr, subtitle: '${p.menteeName} · ${p.title}', showClose: false, child: const _RatingForm());
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final p = _store.program(programId);
      if (p == null) return EssScaffold(header: EssHeader(title: 'Penilaian'.tr), children: [EmptyView(title: 'Not on this phone'.tr)]);
      return EssScaffold(
        header: EssHeader(
          
          bright: true,
          leading: EssHeaderLeading.close,
          eyebrow: 'Talent Development · Penilaian'.tr.toUpperCase(),
          title: p.menteeName,
          subtitle: p.title,
          bottom: Align(alignment: Alignment.centerLeft, child: EssHeaderPill(label: 'Lihat KPI'.tr, onTap: () => openPersonKpi(p.menteeNik))),
        ),
        bottomBar: EssBottomBar(children: [EssButton(label: 'Give your rating'.tr, onPressed: () => _give(p))]),
        children: [
          if ((p.description ?? '').isNotEmpty) Text(p.description!, style: AppText.body),
          EssSectionLabel('Ratings'.tr, trailing: Text('${p.ratings.length} rating${p.ratings.length == 1 ? '' : 's'}', style: AppText.caption)),
          if (p.ratings.isEmpty) EmptyView(title: 'No ratings yet'.tr, message: 'Be the first to rate.'.tr, icon: Icons.star_outline_rounded),
          for (final r in p.ratings)
            EssCard(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  EssAvatar(initials: r.authorNik == _store.me ? 'You'.tr : EssAvatar.initialsOf(r.authorName), size: 32),
                  SizedBox(width: 10.sp),
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(r.authorNik == _store.me ? 'You'.tr : r.authorName, style: AppText.bodyStrong),
                      if (r.authorPosition != null) Text(r.authorPosition!, style: AppText.caption),
                    ]),
                  ),
                  Text(DateFormat('d MMM y').format(r.date), style: AppText.caption),
                ]),
                SizedBox(height: 8.sp),
                Semantics(
                  label: '@stars of 5 stars'.trWith({'stars': '${r.stars}'}),
                  child: Row(children: [for (var i = 1; i <= 5; i++) Icon(Icons.star_rounded, size: 16.sp, color: i <= r.stars ? appWarning : appLine)]),
                ),
                if ((r.note ?? '').isNotEmpty) ...[SizedBox(height: 6.sp), Text(r.note!, style: AppText.body)],
                if (_store.isPending(r.id))
                  Padding(padding: EdgeInsets.only(top: 6.sp), child: Text('waiting to upload'.tr, style: AppText.caption.copyWith(color: appWarning))),
              ]),
            ),
          Padding(
            padding: EdgeInsets.only(top: 4.sp, bottom: 16.sp),
            child: Text('Anyone who has @value in My Mentee can add a rating. Each rating is kept.'.trWith({'value': p.menteeName.split(' ').first}), style: AppText.caption),
          ),
        ],
      );
    });
  }
}

/// Sheet beri penilaian (canvas RatingSheet): bintang 1–5 + deskripsi opsional, lalu konfirmasi.
class _RatingForm extends StatelessWidget {
  const _RatingForm();

  @override
  Widget build(BuildContext context) {
    final c = Get.find<ControllerTalentRating>();
    return Obx(() => Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            for (var i = 1; i <= 5; i++)
              IconButton(
                tooltip: '$i star${i == 1 ? '' : 's'}',
                onPressed: () {
                  c.stars.value = i;
                  c.errors.remove('stars');
                },
                icon: Icon(i <= c.stars.value ? Icons.star_rounded : Icons.star_outline_rounded,
                    size: 36.sp, color: i <= c.stars.value ? appWarning : appTextFaint),
              ),
          ]),
          Text(c.errors['stars'] ?? '@value of 5 stars'.trWith({'value': '${c.stars.value}'}),
              textAlign: TextAlign.center, style: AppText.caption.copyWith(color: c.errors['stars'] != null ? appDanger : appTextMuted)),
          EssTextField(label: 'Description'.tr, controller: c.note, hint: 'Tell us why you gave this rating...'.tr, maxLines: 3),
          SizedBox(height: 12.sp),
          EssButton(
            label: 'Save'.tr,
            onPressed: () async {
              if (await c.save()) Get.back();
            },
          ),
        ]));
  }
}
