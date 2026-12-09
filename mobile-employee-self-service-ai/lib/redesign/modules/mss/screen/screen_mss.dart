import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/widgets/home_widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/controller/controller_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/screen/screen_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/face_card/screen/screen_face_card.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/widgets/informance_widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/controller/controller_approvals.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/controller/controller_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/model/model_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/screen/screen_member_status.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/widgets/approval_widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/widgets/mss_widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/navigation/screen/screen_main.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/controller/controller_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/controller/controller_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/screen/screen_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/screen/screen_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/widgets/ptk_widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/services/service_dinas.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

ControllerMss get _c => findOrPutController(() => ControllerMss());
ControllerPtk get _ptk => ControllerPtk.to;

String _dayLabel(DateTime d) => DateUtils.isSameDay(d, DateTime.now()) ? 'Today, @value'.trWith({'value': DateFormat('d MMM').format(d)}) : DateFormat('EEE d MMM').format(d);

/// Tab MSS (canvas Mss): tile Face Card + PTK, ringkasan tim, approval, team directory, aktivitas, mentee.
class ScreenMss extends StatelessWidget {
  ScreenMss({super.key});

  final controller = _c;

  static const _statusFilters = [null, TeamState.late, TeamState.leave, TeamState.trip, TeamState.none];
  final _statusFilter = 0.obs;

  Future<void> _pickDate() async {
    final d = await DatePickerSheet.show(title: 'Team on'.tr, initial: controller.date.value, firstDate: DateTime(DateTime.now().year - 1), lastDate: DateTime.now());
    if (d != null) controller.pickDate(d);
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final c = controller;
      final team = c.team.value;
      final members = team?.members ?? const <ModelTeamMember>[];
      final f = _statusFilters[_statusFilter.value];
      final shown = members.where((m) => f == null || m.state == f).toList();
      final store = InformanceStore.to;
      final ptk = _ptk;
      final reviews = ControllerScreeningReview.to;
      // Badge PTK = PTK yang menunggu approval saya + kandidat yang menunggu keputusan saya
      final ptkBadge = ptk.waitingMe + reviews.pendingCount;
      final pendingAll = c.approvals.length + ptk.waitingMine.length + reviews.pendingCount;
      final mentees = [...store.mentees(ProgramKind.idp), ...store.mentees(ProgramKind.talent)];
      return EssScaffold(
        underNav: true,
        onRefresh: () => Future.wait([c.refreshAll(), _ptk.loadAccess().then((_) => _ptk.loadWaitingMe()), reviews.load()]),
        header: EssHeader(
          gradient: appHeaderGradientTab,
          leading: EssHeaderLeading.none,
          // Canvas: judul di kiri, tanggal di kanan, lalu empat tile seperti Home.
          titleWidget: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('Manager Self Service'.tr, style: AppText.label.copyWith(color: appOnDarkFaint)),
                SizedBox(height: 2.sp),
                Text('My Team'.tr, style: AppText.display.copyWith(fontSize: 28.sp, fontWeight: FontWeight.w400)),
                Text(
                  [
                    members.length == 1 ? '1 member'.tr : '@value members'.trWith({'value': '${members.length}'}),
                    if ((Session.user?.namaOrganisasi ?? '').isNotEmpty) Session.user!.namaOrganisasi!,
                  ].join(' · '),
                  style: AppText.label.copyWith(color: appOnDarkFaint),
                ),
              ]),
            ),
            EssHeaderPill(label: _dayLabel(c.date.value), dropdown: true, onTap: _pickDate),
          ]),
          // Canvas: dua tile lebar, Face Card dan PTK. PTK untuk yang boleh request / approve (batas grade per perusahaan, GET /talent_request/access), atau
          // siapa pun yang pernah dikirimi CV kandidat; badge = PTK + kandidat yang menunggu saya.
          bottom: Row(children: [
            Expanded(child: MssHeaderTile(icon: Icons.badge_outlined, label: 'Face Card'.tr, onTap: openFaceCardSearch)),
            if (ptk.showTile || reviews.hasAny) ...[
              SizedBox(width: 8.sp),
              Expanded(
                child: MssHeaderTile(
                  icon: Icons.person_add_alt_1_outlined,
                  label: 'PTK',
                  badge: ptkBadge,
                  badgeLabel: '@ptkBadge PTK and candidates waiting for you'.trWith({'ptkBadge': '$ptkBadge'}),
                  onTap: openPtkList,
                ),
              ),
            ],
          ]),
        ),
        children: [
          SizedBox(height: 4.sp),
          if (team != null && team.insights.isNotEmpty) ...[
            HomeInfoAside(icon: Icons.auto_awesome_outlined, title: 'Insight this week'.tr, text: team.insights.join(' ')),
            SizedBox(height: 22.sp),
          ],
          if (c.loadingTeam.value && team == null)
            const LoadingView(count: 1, itemHeight: 140)
          else
            MssTeamGauge(
              counts: team?.counts ?? const {},
              dayLabel: DateFormat('EEE d MMM').format(c.date.value),
              isToday: DateUtils.isSameDay(c.date.value, DateTime.now()),
              onOpen: () => Get.to(() => const ScreenTeamDirectory()),
              onTap: (s) => Get.to(() => ScreenTeamSummary(state: s)),
            ),
          // View all = halaman Approvals: approval MSS + PTK + kandidat yang menunggu saya
          MssSectionTitle('Pending approvals'.tr,
              action: pendingAll == 0 ? null : 'View all @pendingAll'.trWith({'pendingAll': '$pendingAll'}), onAction: () => Get.to(() => const ScreenApprovalList())),
          // PTK yang menunggu approval saya: approve / cancel langsung dari kartunya, tanpa membuka PTK
          // Kandidat yang CV-nya dikirim HR ke saya: dibuka dulu (CV), baru Approve / Reject di detailnya.
          // Hanya yang masih bisa saya putuskan (sama dengan hitungan View all); approval 1 yang sudah approve
          // tetap terlihat di daftar PTK ("menunggu approval 2").
          for (final r in reviews.toDecide) ScreeningReviewCard(item: r, onTap: () => openScreeningReview(r.id)),
          for (final p in ptk.waitingMine)
            PtkCard(item: p, fromStructure: true, onTap: () => openPtkDetail(p), onApprove: () => ptk.approve(p), onCancel: () => ptk.cancel(p)),
          if (c.loadingApprovals.value)
            const LoadingView(count: 2, itemHeight: 150)
          else if (c.failed.value)
            ErrorView(title: "Couldn't load approvals".tr, onRetry: c.loadApprovals)
          else if (c.approvals.isEmpty && ptk.waitingMine.isEmpty && reviews.toDecide.isEmpty)
            Text('Nothing waiting for you.'.tr, style: AppText.caption)
          else
            for (final a in c.approvals.take(2))
              MssApprovalCompact(item: a, onApprove: () => c.approve(a), onReject: () => c.reject(a), onTap: () => openApproval(a)),
          MssSectionTitle('Team Directory'.tr, action: members.isEmpty ? null : 'All @membersCount'.trWith({'membersCount': '${members.length}'}), onAction: () => Get.to(() => const ScreenTeamDirectory())),
          EssChipBar(
            labels: [for (final s in _statusFilters) s == null ? 'All'.tr : '${s.label} ${team?.counts[s] ?? 0}'],
            selected: _statusFilter.value,
            onSelected: (i) => _statusFilter.value = i,
          ),
          if (shown.isEmpty) Padding(padding: EdgeInsets.only(top: 10.sp), child: Text('No one here.'.tr, style: AppText.caption)),
          for (final m in shown.take(4)) MssMemberRow(member: m, onTap: () => openMemberStatus(m, c.date.value)),
          MssSectionTitle('Recent team activity'.tr, action: c.activity.isEmpty ? null : 'See all'.tr, onAction: () => Get.to(() => const ScreenTeamActivity())),
          if (c.activity.isEmpty) Text('No activity yet.'.tr, style: AppText.caption),
          for (final a in c.activity.take(2)) MssActivityRow(item: a),
          if (mentees.isNotEmpty) ...[
            MssSectionTitle('My mentees'.tr, action: 'All @menteesCount'.trWith({'menteesCount': '${mentees.length}'}), onAction: () {
              findOrPutController(() => ControllerMyTask())
                ..setKind(store.mentees(ProgramKind.idp).isNotEmpty ? ProgramKind.idp : ProgramKind.talent)
                ..tab.value = 2;
              findOrPutController(() => ControllerMain()).open(ControllerMain.myTask);
            }),
            for (final p in mentees.take(3))
              InfPersonRow(
                name: p.menteeName,
                subtitle: '${p.kind == ProgramKind.idp ? 'IDP' : 'Talent Development'.tr} · ${(store.progress(p.id) * 100).round()}%',
                trailing: store.toReview(p.id) > 0 ? EssBadge(label: '@value to review'.trWith({'value': '${store.toReview(p.id)}'})) : null,
                onTap: () => Get.to(() => p.kind == ProgramKind.idp ? ScreenMenteeDetail(programId: p.id) : ScreenMenteeReview(programId: p.id)),
              ),
          ],
          SizedBox(height: 24.sp),
        ],
      );
    });
  }
}

/// Daftar approval (canvas ApprovalList).
/// Halaman Approvals (canvas handoff approvals-approve-all): satu kartu per jenis (cuti termasuk potong gaji final, PTK,
/// kandidat, izin, dinas, medical, koreksi kehadiran), chip per jenis, dan Approve all untuk semua yang menunggu.
class ScreenApprovalList extends StatelessWidget {
  const ScreenApprovalList({super.key});

  @override
  Widget build(BuildContext context) {
    final c = ControllerApprovals.to;
    return Obx(() {
      final groups = c.groups;
      final total = groups.values.fold<int>(0, (s, l) => s + l.length);
      final f = groups.containsKey(c.filter.value) ? c.filter.value : null;
      final chips = groups.keys.toList();
      final shown = f == null ? groups : {f: groups[f]!};
      return EssScaffold(
        onRefresh: c.reload,
        header: EssHeader(
          eyebrow: 'Manager Self Service'.tr,
          title: 'Approvals'.tr,
          subtitle: total == 0 ? 'Nothing needs your approval'.tr : '@total request@value need your approval'.trWith({'total': '$total', 'value': total == 1 ? '' : 's'}),
          bottom: chips.isEmpty
              ? null
              : EssChipBar(
                  labels: ['All @total'.trWith({'total': '$total'}), for (final g in chips) '${g.label} ${groups[g]!.length}'],
                  selected: f == null ? 0 : chips.indexOf(f) + 1,
                  onDark: true,
                  onSelected: (i) => c.filter.value = i == 0 ? null : chips[i - 1],
                ),
        ),
        // Approve all: semua yang menunggu, apa pun jenis atau chip yang dipilih
        bottomBar: total < 2
            ? null
            : EssBottomBar(children: [
                Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  EssButton(label: 'Approve all @total'.trWith({'total': '$total'}), icon: Icons.check_rounded, onPressed: c.approveAll),
                  SizedBox(height: 6.sp),
                  Text('Approves every request above, whatever the type or filter'.tr, style: AppText.caption, textAlign: TextAlign.center),
                ]),
              ]),
        children: [
          if (c.loading)
            const LoadingView(count: 3, itemHeight: 170)
          else if (c.failed && total == 0)
            ErrorView(title: "Couldn't load approvals".tr, onRetry: c.reload)
          else if (total == 0)
            EmptyView(title: 'All caught up'.tr, message: 'New requests from your team show here.'.tr, icon: Icons.task_alt_rounded)
          else
            for (final e in shown.entries)
              ApprovalGroupCard(group: e.key, items: e.value, onOpen: (i) => openPendingApproval(i, group: f), onApprove: c.approve, onReject: c.reject),
        ],
      );
    });
  }
}

void openApproval(ModelApprovalItem a) => Get.to(() => ScreenApproval(item: a));

/// Buka satu item dari halaman Approvals. [group] = chip yang dipilih, supaya "berikutnya" tetap di jenis itu.
void openPendingApproval(PendingApproval i, {ApprovalGroup? group}) {
  if (i.mss != null) {
    Get.to(() => ScreenApproval(item: i.mss!, group: group));
  } else if (i.ptk != null) {
    openPtkDetail(i.ptk!);
  } else {
    openScreeningReview(i.candidate!.id).then((changed) {
      if (changed) ControllerApprovals.to.reload();
    });
  }
}

/// Satu permintaan (canvas Approval): "1 of 4 waiting", detail, Reject / Approve. Setelah diputuskan lanjut ke berikutnya.
class ScreenApproval extends StatelessWidget {
  const ScreenApproval({super.key, required this.item, this.group});

  final ModelApprovalItem item;

  /// Chip yang dipilih di halaman Approvals; null = semua jenis.
  final ApprovalGroup? group;

  /// Urutan yang dilewati satu per satu: sama dengan daftar Approvals (dikelompokkan per jenis, dan chip-nya),
  /// jadi "x of N" cocok dengan posisinya di daftar dan "berikutnya" adalah item di bawahnya.
  List<PendingApproval> get _queue => [
        for (final e in ControllerApprovals.to.groups.entries)
          if (group == null || e.key == group) ...e.value,
      ];

  int _indexIn(List<PendingApproval> q) => q.indexWhere((i) => i.mss != null && i.mss!.id == item.id && i.mss!.type == item.type);

  Future<void> _decide(Future<bool> Function(ModelApprovalItem) action) async {
    final i = _indexIn(_queue);
    if (!await action(item)) return;
    final q = _queue;
    if (q.isEmpty) {
      Get.back();
      return;
    }
    final next = q[i.clamp(0, q.length - 1)];
    if (next.mss != null) {
      Get.off(() => ScreenApproval(item: next.mss!, group: group), preventDuplicates: false);
    } else {
      // PTK dan kandidat punya halamannya sendiri.
      Get.back();
      openPendingApproval(next, group: group);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = _c;
    final k = item.kind;
    final queue = _queue;
    final pos = _indexIn(queue);
    final rows = MssApprovalCard.rowsOf(item).where((r) => (r.$2 ?? '').isNotEmpty).toList();
    return EssScaffold(
      header: EssHeader(
        bright: true,
        eyebrow: pos < 0 ? 'Approval'.tr : '@value of @approvalsCount waiting'.trWith({'value': '${pos + 1}', 'approvalsCount': '${queue.length}'}),
        titleWidget: Row(children: [
          EssAvatar(initials: EssAvatar.initialsOf(item.nama), size: 48, onDark: true),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(item.nama ?? '-', style: AppText.hero.copyWith(fontSize: 20.sp)),
              if ((item.requestDate ?? '').isNotEmpty) Text('sent @value@value2'.trWith({'value': item.requesterName == null ? '' : 'by @requesterName · '.trWith({'requesterName': '${item.requesterName}'}), 'value2': Format.dayMonth(item.requestDate)}), style: AppText.caption.copyWith(color: appOnDarkMuted)),
            ]),
          ),
        ]),
        bottom: Align(
          alignment: Alignment.centerLeft,
          child: Wrap(spacing: 6.sp, children: [
            if (item.requestLabel != null) EssBadge(label: item.requestLabel!),
            EssBadge(label: k.label, color: k.color, background: k.background, icon: k.icon),
          ]),
        ),
      ),
      bottomBar: EssBottomBar(children: [
        Row(children: [
          Expanded(child: EssButton(label: 'Reject'.tr, variant: EssButtonVariant.dangerOutline, onPressed: () => _decide(c.reject))),
          SizedBox(width: 8.sp),
          Expanded(child: EssButton(label: 'Approve'.tr, onPressed: () => _decide(c.approve))),
        ]),
      ]),
      children: [
        if (item.isDinasRequest && item.revision > 1)
          EssInfoNote('@value changed this trip after it was approved, so it needs your approval again.'.trWith({'value': item.byOtherRequester ? item.requesterName ?? 'The requester'.tr : item.nama?.split(' ').first ?? 'They'.tr}), icon: Icons.edit_note_rounded),
        // Re-approval: daftar perubahan dari detail trip (`changes`). Kosong = ringkasan trip seperti biasa.
        if (item.isDinasRequest && item.revision > 1 && item.tripId != null) _TripChanges(tripId: item.tripId!),
        if (item.isDinasCancellation) EssInfoNote('If you approve, @tripCancellationApproved If you reject, the trip stays as it is.'.trWith({'tripCancellationApproved': tripCancellationApproved.tr}), icon: Icons.info_outline_rounded),
        // Tamu dan tiket yang sudah terbit dari detail trip: inbox pembatalan tidak membawanya.
        if (item.isDinasCancellation && item.tripId != null) _CancellationFacts(tripId: item.tripId!),
        if (item.isDinasReschedule) EssInfoNote('If you approve, @tripRescheduleApproved If you reject, @tripRescheduleRejected'.trWith({'tripRescheduleApproved': tripRescheduleApproved.tr, 'tripRescheduleRejected': _midSentence(tripRescheduleRejected.tr)}), icon: Icons.info_outline_rounded),
        EssSectionLabel(item.isDinasCancellation ? 'Cancel the whole trip'.tr : (item.isDinasReschedule ? 'Reschedule' : 'Request'.tr)),
        for (final r in rows) EssKeyValue(label: r.$1, value: r.$2!),
        if (k == ApprovalKind.trip && item.departureCity.isNotEmpty)
          _TripLegs(
            tripId: item.isDinasRequest ? item.tripId : null,
            fallback: [for (var i = 0; i < item.departureCity.length; i++) '${item.departureCity[i]} → ${i < item.arrivalCity.length ? item.arrivalCity[i] : '-'}'].join('\n'),
          ),
        // Business trip baru: atasan step 1 boleh membuka detail lengkap (transport, hotel, penumpang).
        if (item.tripId != null)
          EssActionRow(icon: Icons.flight_takeoff_rounded, label: 'Open full trip'.tr, caption: 'Travellers, transport and hotel'.tr, onTap: () => Get.to(() => ScreenTripDinasDetail(id: item.tripId!))),
        if (item.image.isNotEmpty) ...[
          EssSectionLabel('Attachments'.tr),
          for (var i = 0; i < item.image.length; i++)
            EssActionRow(icon: Icons.attach_file_rounded, label: 'Attachment @value'.trWith({'value': '${i + 1}'}), onTap: () => FileService.open(item.image[i], index: i, total: item.image.length)),
        ],
        if (item.nik != null) ...[
          EssSectionLabel('Before you decide'.tr),
          EssActionRow(icon: Icons.badge_outlined, label: 'Open @value\'s Face Card'.trWith({'value': item.nama?.split(' ').first ?? ''}), onTap: () => openFaceCard(item.nik!)),
        ],
      ],
    );
  }
}

/// Kalimat yang disisipkan di tengah kalimat lain: huruf pertama jadi kecil.
String _midSentence(String s) => s.isEmpty ? s : s[0].toLowerCase() + s.substring(1);

/// Fakta yang perlu diketahui atasan sebelum menyetujui pembatalan: trip untuk tamu, dan tiket / hotel yang sudah terbit.
class _CancellationFacts extends StatelessWidget {
  const _CancellationFacts({required this.tripId});

  final String tripId;

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<DinasDetail?>(
      future: ServiceDinas().detail(tripId, silent: true),
      builder: (_, snap) {
        final t = snap.data;
        if (t == null) return const SizedBox.shrink();
        final guests = [for (final p in t.passengers) if (!p.isEmployee && !p.removed) p.name];
        final issued = [
          for (final leg in t.activeLegs) ...[
            for (final x in leg.transports)
              if (!x.canceled && (isIssuedStatus(x.status) || x.passengers.any((p) => p.issued && !p.removed))) '${x.operator ?? x.type} · ${leg.from} → ${leg.to}',
            for (final h in leg.hotels)
              if (!h.canceled && (isIssuedStatus(h.status) || h.passengers.any((p) => p.issued && !p.removed))) h.name,
          ],
        ];
        return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          if (!t.employeeTravels)
            EssInfoNote(
              guests.isEmpty ? 'This trip is for a guest.'.tr : 'This trip is for a guest: @names.'.trWith({'names': guests.join(', ')}),
              icon: Icons.person_outline_rounded,
            ),
          if (issued.isNotEmpty)
            EssInfoNote(
              'Already issued: @items. Office Management asks the agent for a refund, and a fee may apply.'.trWith({'items': issued.join('; ')}),
              icon: Icons.confirmation_number_outlined,
            ),
        ]);
      },
    );
  }
}

/// Baris "Legs" di approval trip: kota per tujuan dari inbox, lalu tanggalnya dari detail trip
/// (multi trip: Start – End date per tujuan, kecuali yang kembali ke kota asal: hanya tanggal berangkat).
class _TripLegs extends StatelessWidget {
  const _TripLegs({required this.tripId, required this.fallback});

  final String? tripId;
  final String fallback;

  @override
  Widget build(BuildContext context) {
    if (tripId == null) return EssKeyValue(label: 'Legs'.tr, value: fallback);
    return FutureBuilder<DinasDetail?>(
      future: ServiceDinas().detail(tripId!, silent: true),
      builder: (_, snap) {
        final legs = snap.data?.activeLegs ?? const <DinasLeg>[];
        if (legs.isEmpty) return EssKeyValue(label: 'Legs'.tr, value: fallback);
        final f = DateFormat('d MMM y');
        String day(String? d) => DateTime.tryParse(d ?? '') == null ? '' : f.format(DateTime.parse(d!));
        return EssKeyValue(
          label: 'Legs'.tr,
          value: [
            for (final l in legs) '${l.from} → ${l.to}\n${[day(l.departureDate), if ((l.returnDate ?? '').isNotEmpty) day(l.returnDate)].join(' – ')}',
          ].join('\n'),
        );
      },
    );
  }
}

/// "What changed" di approval trip yang diubah sesudah disetujui (handover 2026-11-10 #5).
class _TripChanges extends StatelessWidget {
  const _TripChanges({required this.tripId});

  final String tripId;

  static const _items = {'transport': 'Transport', 'hotel': 'Hotel', 'destination': 'Destination', 'passenger': 'Passenger', 'trip': 'Trip'};
  static const _actions = {'add': 'added', 'edit': 'changed', 'remove': 'removed'};
  static const _columns = {
    'start_date': 'Departure',
    'end_date': 'Return',
    'departure_date': 'Departure',
    'return_date': 'Return',
    'departure_at': 'Departure',
    'return_at': 'Return',
    'check_in': 'Check-in',
    'check_out': 'Check-out',
    'origin_city': 'From',
    'destination_city': 'To',
    'origin_location': 'From',
    'destination_location': 'To',
    'kode_transport_type': 'Transport',
    'kode_operator_requested': 'Airline',
    'kode_hotel': 'Hotel',
    'hotel_text': 'Hotel',
    'jumlah_kamar': 'Rooms',
    'deskripsi': 'Notes',
    'keperluan': 'Purpose',
    'description': 'Description',
    'passengers': 'Passengers',
  };

  static String _label(String column) => (_columns[column] ?? column.replaceAll('_', ' ').capitalizeFirst ?? column).tr;

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<DinasDetail?>(
      future: ServiceDinas().detail(tripId),
      builder: (_, snap) {
        final changes = snap.data?.changes ?? const <DinasChange>[];
        if (changes.isEmpty) return const SizedBox.shrink();
        return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          EssSectionLabel('What changed'.tr),
          for (final ch in changes) ...[
            Padding(
              padding: EdgeInsets.only(top: 6.sp, bottom: 2.sp),
              child: Text('@item @action'.trWith({'item': (_items[ch.itemType] ?? ch.itemType).tr, 'action': (_actions[ch.action] ?? ch.action).tr}), style: AppText.bodyStrong),
            ),
            for (final f in ch.fields) EssKeyValue(label: _label(f.$1), value: ch.action == 'edit' ? '${f.$2} → ${f.$3}' : (ch.action == 'remove' ? f.$2 : f.$3)),
            if ((ch.reason ?? '').trim().isNotEmpty) EssKeyValue(label: 'Reason'.tr, value: ch.reason!.trim()),
          ],
        ]);
      },
    );
  }
}

/// Status seluruh tim (canvas TeamDirectory).
class ScreenTeamDirectory extends StatelessWidget {
  const ScreenTeamDirectory({super.key});

  static const _filters = [null, TeamState.present, TeamState.late, TeamState.leave, TeamState.trip, TeamState.absent, TeamState.none];

  @override
  Widget build(BuildContext context) {
    final c = _c;
    final filter = 0.obs;
    return Obx(() {
      final team = c.team.value;
      final members = team?.members ?? const <ModelTeamMember>[];
      final f = _filters[filter.value];
      final list = members.where((m) => f == null || m.state == f).toList();
      return EssScaffold(
        onRefresh: c.loadTeam,
        header: EssHeader(
          eyebrow: 'Manager Self Service'.tr,
          title: 'Team directory'.tr,
          subtitle: 'See your team availability · @value'.trWith({'value': _dayLabel(c.date.value)}),
          bottom: EssChipBar(
            labels: [for (final s in _filters) s == null ? 'All @membersCount'.trWith({'membersCount': '${members.length}'}) : '${s.label} ${members.where((m) => m.state == s).length}'],
            selected: filter.value,
            onDark: true,
            onSelected: (i) => filter.value = i,
          ),
        ),
        children: [
          if (c.loadingTeam.value && team == null) const LoadingView(count: 6, itemHeight: 52),
          if (!c.loadingTeam.value && list.isEmpty) EmptyView(title: 'No one here'.tr, icon: Icons.groups_outlined),
          for (final m in list) MssMemberRow(member: m, onTap: () => openMemberStatus(m, c.date.value)),
        ],
      );
    });
  }
}

/// Orang dengan satu status (canvas SummaryDetail).
class ScreenTeamSummary extends StatelessWidget {
  const ScreenTeamSummary({super.key, required this.state});

  final TeamState state;

  static String _caption(TeamState s) => switch (s) {
        TeamState.present => 'Checked in on time'.tr,
        TeamState.late => 'Checked in after the shift start'.tr,
        TeamState.leave => 'On approved leave'.tr,
        TeamState.trip => 'On a business trip'.tr,
        TeamState.absent => 'No check-in and no leave'.tr,
        TeamState.none => 'No work schedule today, or a holiday'.tr,
      };

  @override
  Widget build(BuildContext context) {
    final c = _c;
    return Obx(() {
      final list = (c.team.value?.members ?? const <ModelTeamMember>[]).where((m) => m.state == state).toList();
      return EssScaffold(
        header: EssHeader(eyebrow: 'Team summary · @value'.trWith({'value': _dayLabel(c.date.value)}).toUpperCase(), title: '${state.label} · ${list.length} ${list.length == 1 ? 'person' : 'people'}', subtitle: _caption(state)),
        children: [
          if (list.isEmpty) EmptyView(title: 'No one here'.tr, icon: Icons.groups_outlined),
          for (final m in list) MssMemberRow(member: m, onTap: () => openMemberStatus(m, c.date.value)),
          if (list.isNotEmpty) Padding(padding: EdgeInsets.only(top: 12.sp), child: Text('Tap a person to see their attendance, leave, KPI and claims.'.tr, style: AppText.caption)),
        ],
      );
    });
  }
}

/// Aktivitas tim terbaru (canvas TeamActivity).
class ScreenTeamActivity extends StatelessWidget {
  const ScreenTeamActivity({super.key});

  @override
  Widget build(BuildContext context) {
    final c = _c;
    final filter = 0.obs;
    return Obx(() {
      final kind = filter.value == 0 ? null : ApprovalKind.values[filter.value - 1];
      final list = c.activity.where((a) => kind == null || a.kind == kind).toList()
        ..sort((a, b) => (Format.parse(b.updatedAt) ?? DateTime(0)).compareTo(Format.parse(a.updatedAt) ?? DateTime(0)));
      final groups = <String, List<ModelApprovalItem>>{};
      final now = DateTime.now();
      for (final a in list) {
        final d = Format.parse(a.updatedAt);
        final key = d == null
            ? 'Earlier'.tr
            : DateUtils.isSameDay(d, now)
                ? 'Today'.tr
                : DateUtils.isSameDay(d, now.subtract(const Duration(days: 1)))
                    ? 'Yesterday'.tr
                    : DateFormat('EEE d MMM').format(d);
        groups.putIfAbsent(key, () => []).add(a);
      }
      return EssScaffold(
        onRefresh: c.loadApprovals,
        header: EssHeader(
          eyebrow: 'Manager Self Service'.tr,
          title: 'Team activity'.tr,
          subtitle: 'Requests your team sent, newest first'.tr,
          bottom: EssChipBar(labels: ['All', for (final k in ApprovalKind.values) k.label], selected: filter.value, onDark: true, onSelected: (i) => filter.value = i),
        ),
        children: [
          if (list.isEmpty) EmptyView(title: 'No activity'.tr, icon: Icons.history_rounded),
          for (final g in groups.entries) ...[
            EssSectionLabel(g.key),
            for (final a in g.value) MssActivityRow(item: a),
          ],
        ],
      );
    });
  }
}
