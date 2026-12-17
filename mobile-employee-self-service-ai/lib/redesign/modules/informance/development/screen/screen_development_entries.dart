part of 'screen_development.dart';

// Entri: kartu, komentar/review, detail target, catat progres.

/// Kartu satu entri: penulis, target, isi, foto, review terakhir, jumlah komentar.
class _EntryCard extends StatelessWidget {
  const _EntryCard({required this.entry, this.showTarget = false, this.feed = false});

  final InfEntry entry;
  final bool showTarget;
  final bool feed;

  @override
  Widget build(BuildContext context) {
    final t = _store.target(entry.targetId);
    final p = _store.program(entry.programId);
    final mine = entry.authorNik == _store.me;
    // Peran saya pada target entri ini; mentee pemilik program tidak diberi label
    // (ia bisa tercatat sebagai PIC target lain di programnya sendiri).
    final role = p == null || p.menteeNik == _store.me
        ? ''
        : p.mentorNik == _store.me
            ? 'you are Mentor'.tr
            : (t?.picNik == _store.me || p.picNik == _store.me)
                ? 'you are PIC'.tr
                : '';
    final review = entry.latestReview;
    return EssCard(
      onTap: feed ? () => Get.to(() => ScreenTalentPost(entryId: entry.id)) : null,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          EssAvatar(initials: mine ? 'You'.tr : EssAvatar.initialsOf(entry.authorName), size: 36),
          SizedBox(width: 10.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(mine ? 'You'.tr : entry.authorName, style: AppText.bodyStrong),
              // Server hanya menyimpan tanggal entri: jam 00:00 bukan jam sebenarnya, jadi tidak ditampilkan.
              Text([DateFormat(entry.date.hour == 0 && entry.date.minute == 0 ? 'EEE d MMM' : 'EEE d MMM · HH:mm').format(entry.date), if (!feed && role.isNotEmpty) role].join(' · '), style: AppText.caption),
            ]),
          ),
        ]),
        SizedBox(height: 8.sp),
        if (showTarget && t != null) Text('${feed ? '' : '${p?.title ?? ''} · '}${t.title}', style: AppText.label.copyWith(color: appInkSoft)),
        SizedBox(height: 4.sp),
        Text(entry.text, style: AppText.body, maxLines: feed ? 4 : null, overflow: feed ? TextOverflow.ellipsis : null),
        if (entry.hasPhotos) ...[
          SizedBox(height: 8.sp),
          InfEntryPhotos(entry),
        ],
        SizedBox(height: 8.sp),
        Wrap(spacing: 8.sp, runSpacing: 6.sp, crossAxisAlignment: WrapCrossAlignment.center, children: [
          InfQualityBadge(entry.quality),
          if (review != null) Text(review.authorNik == _store.me ? 'by you'.tr : 'by @name'.trWith({'name': review.authorName}), style: AppText.caption),
          if (_store.isPending(entry.id)) Text('waiting to upload'.tr, style: AppText.caption.copyWith(color: appWarning)),
        ]),
        if (review != null && review.text.isNotEmpty) ...[
          SizedBox(height: 8.sp),
          Container(
            width: double.infinity,
            padding: EdgeInsets.all(10.sp),
            decoration: BoxDecoration(color: appSurfaceSoft, borderRadius: BorderRadius.circular(12.sp)),
            child: Text('${review.authorName}: ${review.text}', style: AppText.caption.copyWith(color: appInkSoft)),
          ),
        ],
        SizedBox(height: 6.sp),
        Row(children: [
          TextButton.icon(
            onPressed: () => feed ? Get.to(() => ScreenTalentPost(entryId: entry.id)) : openCommentSheet(entry),
            icon: Icon(Icons.mode_comment_outlined, size: 16.sp, color: appBlue),
            label: Text(entry.comments.isEmpty ? 'Comment'.tr : 'Comment (@commentsCount)'.trWith({'commentsCount': '${entry.comments.length}'}), style: AppText.label.copyWith(color: appBlue)),
          ),
          const Spacer(),
          if (!entry.reviewed && _store.canReview(entry)) EssButton(label: 'Review'.tr, size: EssButtonSize.small, onPressed: () => openCommentSheet(entry)),
        ]),
      ]),
    );
  }
}

/// Komentar = review (canvas CommentSheet / CommentSheetMentor / CommentSheetPic, MenteeReview):
/// kualitas dan komentar wajib untuk semua, termasuk pemilik entri (aturan server).
Future<void> openCommentSheet(InfEntry e) async {
  final own = e.authorNik == _store.me;
  await EssBottomSheet.show(
    title: own ? 'Comment on your result'.tr : 'Comment on @value\'s result'.trWith({'value': e.authorName.split(' ').first}),
    subtitle: _store.target(e.targetId)?.title,
    showClose: false,
    scrollable: true,
    child: _ResponseForm(entry: e),
  );
}

class _ResponseForm extends StatefulWidget {
  const _ResponseForm({super.key, required this.entry, this.inline = false});

  final InfEntry entry;

  /// Di dalam halaman (MenteeReview), bukan sheet.
  final bool inline;

  @override
  State<_ResponseForm> createState() => _ResponseFormState();
}

class _ResponseFormState extends State<_ResponseForm> {
  String? _quality;
  final _text = TextEditingController();

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    if (await saveResponse(widget.entry, _quality, _text.text) && !widget.inline) Get.back();
  }

  @override
  Widget build(BuildContext context) {
    final e = widget.entry;
    final own = e.authorNik == _store.me;
    final first = e.authorName.split(' ').first;
    return Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      if (!widget.inline) ...[
        Container(
          padding: EdgeInsets.all(10.sp),
          decoration: BoxDecoration(color: appSurfaceSoft, borderRadius: BorderRadius.circular(12.sp)),
          child: Text(e.text, style: AppText.label.copyWith(color: appInkSoft), maxLines: 3, overflow: TextOverflow.ellipsis),
        ),
        SizedBox(height: 12.sp),
      ],
      InfQualityPicker(value: _quality, onChanged: (q) => setState(() => _quality = q)),
      EssTextField(label: 'Comment'.tr, controller: _text, hint: 'Write a comment'.tr, maxLines: 3, required: true),
      SizedBox(height: 4.sp),
      Text(own ? 'Pick a quality and write a comment. Everyone who can see this result can read it.'.tr : 'Pick a quality and write a comment. @first sees both on this entry.'.trWith({'first': first}),
          style: AppText.caption),
      SizedBox(height: 12.sp),
      if (widget.inline)
        EssButton(label: 'Send review'.tr, size: EssButtonSize.medium, onPressed: _send)
      else
        Row(children: [
          Expanded(child: EssButton(label: 'Cancel'.tr, variant: EssButtonVariant.secondary, size: EssButtonSize.medium, onPressed: () => Get.back())),
          SizedBox(width: 8.sp),
          Expanded(child: EssButton(label: 'Send'.tr, size: EssButtonSize.medium, onPressed: _send)),
        ]),
    ]);
  }
}

/// Detail target dan riwayat entri (canvas TaskDetail, CommentSheet). Entri tidak bisa diubah.
class ScreenTaskDetail extends StatelessWidget {
  const ScreenTaskDetail({super.key, required this.targetId});

  final String targetId;

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final t = _store.target(targetId);
      if (t == null) return EssScaffold(header: EssHeader(title: 'Task'.tr), children: [EmptyView(title: 'Not on this phone'.tr)]);
      final p = _store.program(t.programId)!;
      final history = _store.entriesOf(t.id);
      final mine = _store.myTasks(p.kind).any((x) => x.id == t.id);
      final current = _store.currentEntry(t, author: _store.me);
      final status = _taskStatus(t);
      return EssScaffold(
        header: EssHeader(
          
          bright: true,
          eyebrow: '${p.kind == ProgramKind.idp ? 'IDP' : 'Talent'.tr} · ${t.period.label}'.toUpperCase(),
          title: t.title,
          subtitle: !mine
              ? '${p.menteeName} · ${p.title}'
              : status ?? (t.period == TargetPeriod.daily ? 'Not logged today · log before end of day'.tr : 'Not logged @value yet'.trWith({'value': t.period.group.toLowerCase()})),
        ),
        bottomBar: mine && current == null
            ? EssBottomBar(children: [EssButton(label: t.period == TargetPeriod.daily ? "Log today's progress".tr : 'Log progress'.tr, onPressed: () => openLogEntry(t))])
            : null,
        children: [
          EssSectionLabel('Target'.tr),
          // Talent Development (HRIS, tabel trn_talent_development) tidak punya kompetensi/jumlah seperti IDP.
          if (p.kind == ProgramKind.idp) ...[
            EssKeyValue(label: 'Competency'.tr, value: t.competency ?? '-'),
            EssKeyValue(label: 'Target'.tr, value: t.quantity ?? '-'),
          ],
          if (t.description != null) EssKeyValue(label: 'Description'.tr, value: t.description!),
          EssKeyValue(label: 'Program'.tr, value: p.kind == ProgramKind.talent ? (p.description ?? p.title) : p.title),
          EssKeyValue(label: 'Due'.tr, value: Format.parse(t.due) == null ? '-' : DateFormat('d MMM y').format(Format.parse(t.due)!)),
          EssKeyValue(
              label: p.kind == ProgramKind.idp ? 'Mentor · PIC'.tr : 'Leader'.tr, value: [p.mentorName, t.picName ?? p.picName].whereType<String>().join(' · ')),
          EssKeyValue(label: 'Logged by'.tr, value: t.loggedBy.join(', ')),
          EssSectionLabel('History'.tr, trailing: Text('@historyCount entries · @value reviewed'.trWith({'historyCount': '${history.length}', 'value': '${history.where((e) => e.reviewed).length}'}), style: AppText.caption)),
          if (history.isEmpty) Text('Nothing logged yet.'.tr, style: AppText.caption),
          for (final e in history) _EntryWithComments(entry: e),
          SizedBox(height: 24.sp),
        ],
      );
    });
  }
}

class _EntryWithComments extends StatelessWidget {
  const _EntryWithComments({required this.entry});

  final InfEntry entry;

  @override
  Widget build(BuildContext context) => Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        _EntryCard(entry: entry),
        for (final c in entry.comments)
          Padding(
            padding: EdgeInsets.only(left: 16.sp, bottom: 8.sp),
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              EssAvatar(initials: c.authorNik == _store.me ? 'You'.tr : EssAvatar.initialsOf(c.authorName), size: 28),
              SizedBox(width: 8.sp),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('${c.authorNik == _store.me ? 'You' : c.authorName} · ${_ago(c.time)}', style: AppText.caption),
                  if (c.quality != null) Padding(padding: EdgeInsets.symmetric(vertical: 2.sp), child: InfQualityBadge(c.quality)),
                  if (c.text.isNotEmpty) Text(c.text, style: AppText.body),
                ]),
              ),
            ]),
          ),
      ]);
}

void openLogEntry(InfTarget t) {
  Get.delete<ControllerLogEntry>(force: true);
  Get.put(ControllerLogEntry(target: t));
  Get.to(() => const ScreenLogEntry());
}

/// Catat progres (canvas LogTask, LogSaveConfirm).
class ScreenLogEntry extends StatelessWidget {
  const ScreenLogEntry({super.key});

  ControllerLogEntry get c => Get.find<ControllerLogEntry>();

  Future<void> _photo() async {
    final s = await ImageSourceSheet.show(title: 'Add photo'.tr, subtitle: 'At least 1, up to @maxPhotos'.trWith({'maxPhotos': '${ControllerLogEntry.maxPhotos}'}));
    if (s != null) await c.addPhoto(s);
  }

  @override
  Widget build(BuildContext context) {
    final t = c.target;
    final p = InformanceStore.to.program(t.programId);
    return Obx(() {
      final today = DateUtils.isSameDay(c.date.value, DateTime.now());
      return EssScaffold(
        header: EssHeader(
          
          bright: true,
          leading: EssHeaderLeading.close,
          // Tanpa kompetensi tidak ada pemisah "·" yang menggantung di akhir.
          eyebrow: [p?.kind == ProgramKind.talent ? 'Talent'.tr : 'IDP', t.period.label, t.competency]
              .whereType<String>()
              .where((x) => x.trim().isNotEmpty)
              .join(' · ')
              .toUpperCase(),
          title: 'Log progress'.tr,
          subtitle: t.title,
        ),
        bottomBar: EssBottomBar(children: [EssButton(label: 'Save progress'.tr, onPressed: c.save)]),
        children: [
          EssPickerRow(
            label: 'Date'.tr,
            value: '${today ? '${'Today'.tr}, ' : ''}${DateFormat('EEE d MMM').format(c.date.value)}',
            caption: 'Change'.tr,
            onTap: () async {
              final d = await DatePickerSheet.show(
                  title: 'Date'.tr, initial: c.date.value, firstDate: DateTime(2000), lastDate: DateTime(DateTime.now().year + 1, 12, 31));
              if (d != null) c.date.value = d;
            },
          ),
          EssSectionLabel('Photos'.tr, trailing: Text('@photosCount of @maxPhotos · at least 1'.trWith({'photosCount': '${c.photos.length}', 'maxPhotos': '${ControllerLogEntry.maxPhotos}'}), style: AppText.caption)),
          EssPhotoGrid(images: c.photos.toList(), onAdd: _photo, onRemove: c.photos.removeAt, max: ControllerLogEntry.maxPhotos),
          if (c.errors['photos'] != null)
            Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(c.errors['photos']!, style: AppText.caption.copyWith(color: appDanger))),
          EssTextField(
              label: 'What did you do?'.tr,
              required: true,
              controller: c.text,
              hint: 'Describe the result'.tr,
              maxLines: 5,
              maxLength: ControllerLogEntry.maxText,
              error: c.errors['text']),
          InformanceStore.to.onlineMode.value
              ? EssInfoNote('Online mode. It is sent to the server when you save. Entries cannot be edited after saving.'.tr,
                  icon: Icons.cloud_done_outlined)
              : EssInfoNote("Offline mode. It's saved on this phone. Upload it from Profile › Upload when you have signal.".tr,
                  icon: Icons.cloud_off_outlined),
        ],
      );
    });
  }
}
