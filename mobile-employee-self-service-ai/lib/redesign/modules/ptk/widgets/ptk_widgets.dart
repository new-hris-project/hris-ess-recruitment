import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_ptk.dart';

String ptkDay(DateTime d) => DateFormat('EEE d MMM').format(d);
String ptkDate(DateTime d) => DateFormat('EEE d MMM y').format(d);
String ptkStamp(DateTime d) => DateFormat('EEE d MMM · HH:mm').format(d);

String _join(List<String?> parts) => parts.whereType<String>().where((s) => s.trim().isNotEmpty).join(' · ');

/// Badge status PTK ("Waiting approval", "Approved", "Closed", "Cancelled").
class PtkStatusBadge extends StatelessWidget {
  const PtkStatusBadge(this.ptk, {super.key});

  final ModelPtk ptk;

  /// Status PTK, atau langkah OD (menunggu verifikasi / ditolak OD).
  @override
  Widget build(BuildContext context) => EssBadge(label: ptk.statusLabel, color: ptk.statusColor.color, background: ptk.statusColor.background);
}

/// Bar approval 2 segmen di kartu (canvas PtkList): navy = sudah approve, hijau = approved, abu = cancelled.
class PtkProgressBar extends StatelessWidget {
  const PtkProgressBar(this.item, {super.key});

  final ModelPtk item;

  @override
  Widget build(BuildContext context) {
    final p = item;
    final n = p.requiredCount < 1 ? 1 : p.requiredCount;
    Color color(int i) => switch (p.state) {
          PtkState.approved || PtkState.closed => appSuccess,
          PtkState.canceled => appLineStrong,
          PtkState.pending => p.autoApproved || i < p.approvedCount ? appInk : appLine,
        };
    return Semantics(
      label: '@approvedCount of @n approvals'.trWith({'approvedCount': '${p.approvedCount}', 'n': '$n'}),
      child: Row(children: [
        for (var i = 0; i < n; i++) ...[
          if (i > 0) SizedBox(width: 4.sp),
          Expanded(child: Container(height: 6.sp, decoration: BoxDecoration(color: color(i), borderRadius: BorderRadius.circular(radiusPill)))),
        ],
      ]),
    );
  }
}

/// Kartu satu PTK (canvas PtkList `.card`). [fromStructure] = bagian "From your structure": "by <nama>",
/// tombol Cancel PTK / Approve kalau boleh.
class PtkCard extends StatelessWidget {
  const PtkCard({super.key, required this.item, required this.onTap, this.fromStructure = false, this.onApprove, this.onCancel, this.waitingCandidates = 0});

  final ModelPtk item;
  final VoidCallback onTap;
  final bool fromStructure;
  final VoidCallback? onApprove;
  final VoidCallback? onCancel;

  /// Kandidat PTK ini yang CV-nya menunggu keputusan saya (ControllerScreeningReview).
  final int waitingCandidates;

  /// Teks di bawah bar ("1 of 2 approvals · Hendra Gunawan approved", "Cancelled by Hendra Gunawan · Wed 12 Aug").
  static String footer(ModelPtk p, {bool fromStructure = false}) {
    final n = p.requiredCount;
    switch (p.state) {
      case PtkState.approved:
        return _join([
          p.autoApproved ? 'Auto approved'.tr : '@n of @n2 approvals'.trWith({'n': '$n', 'n2': '$n'}),
          p.approvedAt == null ? null : 'approved @value'.trWith({'value': ptkDay(p.approvedAt!)}),
          if (p.waitingOd) 'waiting for OD'.tr,
        ]);
      case PtkState.closed:
        return _join(['Closed'.tr, p.closedAt == null ? null : ptkDay(p.closedAt!)]);
      case PtkState.canceled when p.rejectedAtVerification:
        return _join(['Rejected at verification'.tr, p.verification?.at == null ? null : ptkDay(p.verification!.at!)]);
      case PtkState.canceled when p.rejectedByOd:
        return _join(['Rejected by OD'.tr, p.od?.at == null ? null : ptkDay(p.od!.at!)]);
      case PtkState.canceled:
        final who = p.cancelerName;
        return _join([who == null ? 'Cancelled'.tr : 'Cancelled by @who'.trWith({'who': who}), p.canceledAt == null ? null : ptkDay(p.canceledAt!)]);
      case PtkState.pending when p.waitingVerification:
        final who = p.verification!.verifiers;
        return _join([
          p.autoApproved ? 'Auto approved'.tr : '@n of @n2 approvals'.trWith({'n': '${p.approvedCount}', 'n2': '$n'}),
          p.canVerify
              ? 'waiting for your verification'.tr
              : who.isEmpty
                  ? 'waiting for verification'.tr
                  : 'waiting for verification by @who'.trWith({'who': who.join(' / ')}),
        ]);
      case PtkState.pending:
        final me = p.me;
        if (fromStructure && me != null) {
          if (me.approved) {
            return _join(['@approvedCount of @n'.trWith({'approvedCount': '${p.approvedCount}', 'n': '$n'}), 'you approved@value'.trWith({'value': me.approvedAt == null ? '' : ' ${ptkDay(me.approvedAt!)}'}), 'waiting @remaining more'.trWith({'remaining': '${p.remaining}'})]);
          }
          return '@approvedCount of @n approvals · you are an approver'.trWith({'approvedCount': '${p.approvedCount}', 'n': '$n'});
        }
        final names = [for (final a in p.approvedBy) a.isMe ? 'you' : (a.name ?? 'NIK ${a.nik}')];
        return _join(['@approvedCount of @n approvals'.trWith({'approvedCount': '${p.approvedCount}', 'n': '$n'}), names.isEmpty ? null : '@value approved'.trWith({'value': names.join(', ')})]);
    }
  }

  @override
  Widget build(BuildContext context) {
    final p = item;
    final sent = p.createdAt == null ? null : ptkDay(p.createdAt!);
    final top = fromStructure
        ? _join([p.code, p.createdByName == null ? null : 'by @createdByName'.trWith({'createdByName': '${p.createdByName}'}), sent])
        : _join([p.code, sent == null ? null : 'sent @sent'.trWith({'sent': sent})]);
    final showActions = fromStructure && (p.canApprove || p.canCancel);
    return EssCard(
      padding: EdgeInsets.zero,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        InkWell(
          onTap: onTap,
          child: Padding(
            padding: EdgeInsets.all(14.sp),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(top, style: AppText.caption),
                    SizedBox(height: 2.sp),
                    Text(p.title, style: AppText.bodyStrong.copyWith(fontSize: 15.sp)),
                    SizedBox(height: 2.sp),
                    Text(_join([p.department?.name, p.location?.name, p.categoryLabel]), style: AppText.caption),
                  ]),
                ),
                SizedBox(width: 8.sp),
                PtkStatusBadge(p),
              ]),
              SizedBox(height: 10.sp),
              PtkProgressBar(p),
              SizedBox(height: 10.sp),
              Row(children: [
                Expanded(child: Text(footer(p, fromStructure: fromStructure), style: AppText.caption.copyWith(fontSize: 12.5.sp, color: appInkSoft))),
                Icon(Icons.chevron_right_rounded, size: 18.sp, color: appTextFaint),
              ]),
              if (waitingCandidates > 0) ...[
                SizedBox(height: 8.sp),
                EssBadge(
                  label: '@waitingCandidates candidate@value waiting for your decision'.trWith({'waitingCandidates': '$waitingCandidates', 'value': waitingCandidates == 1 ? '' : 's'}),
                  color: AppStatus.pending.color,
                  background: AppStatus.pending.background,
                ),
              ],
            ]),
          ),
        ),
        if (showActions)
          Container(
            margin: EdgeInsets.symmetric(horizontal: 14.sp),
            padding: EdgeInsets.only(top: 10.sp, bottom: 14.sp),
            decoration: const BoxDecoration(border: Border(top: BorderSide(color: appSurfaceMuted))),
            child: Row(children: [
              if (p.canCancel) Expanded(child: EssButton(label: p.canVerify ? 'Reject'.tr : 'Cancel PTK'.tr, size: EssButtonSize.small, variant: EssButtonVariant.dangerOutline, onPressed: onCancel)),
              if (p.canCancel && p.canApprove) SizedBox(width: 8.sp),
              if (p.canApprove) Expanded(child: EssButton(label: p.canVerify ? 'Verify'.tr : 'Approve'.tr, size: EssButtonSize.small, onPressed: onApprove)),
            ]),
          ),
      ]),
    );
  }
}

/// Baris posisi kosong (canvas PtkVacant `.row`): ikon tile abu, posisi, keterangan, chevron, atau badge status PTK yang
/// memegang kursi ("PTK waiting" / "PTK approved" / "PTK posted").
class PtkVacantRow extends StatelessWidget {
  const PtkVacantRow({super.key, required this.item, required this.onTap});

  final ModelPtkVacant item;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final v = item;
    final caption = _join([
      v.location?.name,
      v.group == null ? null : 'Group @group'.trWith({'group': '${v.group}'}),
      // a seat someone left: the last day they held it (the day after reads as "tomorrow" next to "no one holds today", QA B6)
      v.vacantSince == null
          ? null
          : v.lastHolder != null
              ? 'last held until @value'.trWith({'value': DateFormat('d MMM y').format(v.vacantSince!.subtract(const Duration(days: 1)))})
              : 'empty since @value'.trWith({'value': DateFormat('d MMM y').format(v.vacantSince!)}),
    ]);
    // Siapa yang diganti (kursi pernah terisi), atau kursi baru dari budget struktur.
    final who = v.lastHolder != null ? 'Replacement for @lastHolder'.trWith({'lastHolder': '${v.lastHolder}'}) : 'New position · no one held this seat yet'.tr;
    final disabled = v.hasPending;
    return Semantics(
      button: !disabled,
      enabled: !disabled,
      child: Opacity(
        opacity: disabled ? 0.6 : 1,
        child: InkWell(
          onTap: disabled ? null : onTap,
          child: Container(
            padding: EdgeInsets.symmetric(vertical: 12.sp),
            decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appLine))),
            child: Row(children: [
              Container(
                width: 34.sp,
                height: 34.sp,
                decoration: BoxDecoration(color: appSurfaceMuted, borderRadius: BorderRadius.circular(10.sp)),
                child: Icon(Icons.work_outline_rounded, size: 16.sp, color: appInkSoft),
              ),
              SizedBox(width: 12.sp),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(v.totalSlot > 1 ? '@positionName · seat @slot of @totalSlot'.trWith({'positionName': v.positionName, 'slot': '${v.slot}', 'totalSlot': '${v.totalSlot}'}) : v.positionName, style: AppText.bodyStrong),
                  SizedBox(height: 2.sp),
                  Text(who, style: AppText.label.copyWith(color: v.lastHolder != null ? appInkSoft : appBlue)),
                  if (caption.isNotEmpty) ...[SizedBox(height: 2.sp), Text(caption, style: AppText.caption)],
                  // PTK yang memegang kursi ini dan statusnya dari server, supaya bisa dicocokkan dengan My requests
                  if (disabled) ...[
                    SizedBox(height: 2.sp),
                    Text(_join([v.pendingCode, v.requestStatusLabel]), style: AppText.caption),
                  ],
                ]),
              ),
              SizedBox(width: 8.sp),
              if (disabled)
                EssBadge(
                  label: switch (v.requestStatus) {
                    'approved' => 'PTK approved'.tr,
                    'posted' => 'PTK posted'.tr,
                    _ => 'PTK waiting'.tr,
                  },
                  color: v.requestApproved ? AppStatus.approved.color : AppStatus.pending.color,
                  background: v.requestApproved ? AppStatus.approved.background : AppStatus.pending.background,
                )
              else
                Icon(Icons.chevron_right_rounded, color: appTextFaint, size: 18.sp),
            ]),
          ),
        ),
      ),
    );
  }
}

/// Tag kecil biru "Auto": nilai diisi sistem (canvas PtkForm).
class PtkAutoTag extends StatelessWidget {
  const PtkAutoTag({super.key});

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: EdgeInsets.only(left: 6.sp),
      padding: EdgeInsets.symmetric(horizontal: 7.sp, vertical: 1.sp),
      decoration: BoxDecoration(color: appBlueSoft, borderRadius: BorderRadius.circular(radiusPill)),
      child: Text('Auto'.tr, style: AppText.badge.copyWith(fontSize: 10.5.sp, color: appBlue)),
    );
  }
}

/// Baris form yang terkunci (Department, Location, PTK No.): label + Auto, nilai, keterangan, ikon gembok.
class PtkLockedRow extends StatelessWidget {
  const PtkLockedRow({super.key, required this.label, this.value, this.caption = 'From the position you picked'});

  final String label;
  final String? value;
  final String caption;

  @override
  Widget build(BuildContext context) {
    final empty = (value ?? '').isEmpty;
    return Semantics(
      readOnly: true,
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 12.sp),
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appLine))),
        child: Row(children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [Text(label, style: AppText.label), const PtkAutoTag()]),
              SizedBox(height: 4.sp),
              Text(empty ? '-' : value!, style: AppText.input.copyWith(color: empty ? appTextFaint : appInkSoft)),
              SizedBox(height: 2.sp),
              Text(caption.tr, style: AppText.caption.copyWith(fontSize: 11.5.sp)),
            ]),
          ),
          Icon(Icons.lock_outline_rounded, size: 15.sp, color: appTextFaint),
        ]),
      ),
    );
  }
}

/// Baris pilihan form PTK: label di atas, nilai, keterangan, lalu ikon atau teks aksi kanan ("Change").
class PtkPickRow extends StatelessWidget {
  const PtkPickRow({
    super.key,
    required this.label,
    this.value,
    this.caption,
    this.placeholder = 'Select',
    this.icon = Icons.keyboard_arrow_down_rounded,
    this.action,
    this.required = true,
    this.error,
    required this.onTap,
  });

  final String label;
  final String? value;
  final String? caption;
  final String placeholder;
  final IconData icon;

  /// Teks biru di kanan sebagai ganti ikon ("Change").
  final String? action;
  final bool required;
  final String? error;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final empty = (value ?? '').isEmpty;
    return InkWell(
      onTap: onTap,
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 12.sp),
        decoration: BoxDecoration(border: Border(bottom: BorderSide(color: error != null ? appDanger : appLine))),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text.rich(TextSpan(text: label, style: AppText.label, children: [
                  if (required) TextSpan(text: ' *', style: AppText.label.copyWith(color: appDanger)) else TextSpan(text: ' · optional'.tr, style: AppText.caption),
                ])),
                SizedBox(height: 4.sp),
                Text(empty ? placeholder.tr : value!, style: AppText.input.copyWith(color: empty ? appTextFaint : appInk, fontWeight: action != null ? FontWeight.w500 : null)),
                if ((caption ?? '').isNotEmpty) ...[SizedBox(height: 2.sp), Text(caption!, style: AppText.caption.copyWith(fontSize: 11.5.sp))],
              ]),
            ),
            if (action != null) Text(action!, style: AppText.label.copyWith(color: appBlue)) else Icon(icon, size: 18.sp, color: appTextMuted),
          ]),
          if (error != null) ...[SizedBox(height: 6.sp), Text(error!, style: AppText.caption.copyWith(color: appDanger))],
        ]),
      ),
    );
  }
}

/// Jumlah orang: − angka + (canvas PtkForm "Number of people").
class PtkStepper extends StatelessWidget {
  const PtkStepper({super.key, required this.label, this.caption, required this.value, required this.onChanged, this.min = 1});

  final String label;
  final String? caption;
  final int value;
  final int min;
  final ValueChanged<int> onChanged;

  Widget _button(IconData icon, String tooltip, VoidCallback? onTap) => Tooltip(
        message: tooltip,
        child: Opacity(
          opacity: onTap == null ? 0.4 : 1,
          child: Material(
            color: appWhite,
            shape: const CircleBorder(side: BorderSide(color: appLine)),
            clipBehavior: Clip.antiAlias,
            child: InkWell(onTap: onTap, child: SizedBox(width: 44.sp, height: 44.sp, child: Icon(icon, size: 20.sp, color: appInk))),
          ),
        ),
      );

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(vertical: 12.sp),
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appLine))),
      child: Row(children: [
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(label, style: AppText.label),
            if (caption != null) ...[SizedBox(height: 4.sp), Text(caption!, style: AppText.caption.copyWith(fontSize: 11.5.sp))],
          ]),
        ),
        _button(Icons.remove_rounded, 'Fewer'.tr, value > min ? () => onChanged(value - 1) : null),
        SizedBox(
          width: 40.sp,
          child: Text('$value', textAlign: TextAlign.center, style: AppText.title.copyWith(fontSize: 17.sp)),
        ),
        _button(Icons.add_rounded, 'More'.tr, () => onChanged(value + 1)),
      ]),
    );
  }
}

/// Baris label kiri, nilai tebal kanan (canvas PtkDetail "Request").
class PtkInfoRow extends StatelessWidget {
  const PtkInfoRow({super.key, required this.label, required this.value, this.divider = true});

  final String label;
  final String value;
  final bool divider;

  /// Teks panjang atau berbaris (kompetensi, alasan) tidak enak dibaca rata kanan: tampil di bawah label, rata kiri.
  static bool isLong(String value) => value.contains('\n') || value.length > 40;

  @override
  Widget build(BuildContext context) {
    final labelText = Text(label, style: AppText.label.copyWith(fontSize: 14.sp));
    return Container(
      padding: EdgeInsets.symmetric(vertical: 9.sp),
      decoration: BoxDecoration(border: divider ? const Border(bottom: BorderSide(color: appSurfaceMuted)) : null),
      child: isLong(value)
          ? Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              labelText,
              SizedBox(height: 4.sp),
              Text(value, style: AppText.body.copyWith(fontSize: 13.5.sp, color: appInkSoft)),
            ])
          : Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              labelText,
              SizedBox(width: 12.sp),
              Expanded(child: Text(value, textAlign: TextAlign.right, style: AppText.bodyStrong)),
            ]),
    );
  }
}

enum PtkStepState { done, waiting, notYet, canceled }

/// Satu langkah di approval tracker.
class PtkStep {
  const PtkStep({required this.name, required this.role, required this.caption, required this.state});

  final String name;
  final String role;
  final String caption;
  final PtkStepState state;

  /// Requester → setiap approver → hasil akhir (canvas PtkDetail / PtkReview).
  static List<PtkStep> of(ModelPtk p) {
    final pending = p.state == PtkState.pending;
    final steps = [
      PtkStep(
        name: p.isMine ? 'Sent by you'.tr : 'Sent by @value'.trWith({'value': p.createdByName ?? (p.createdBy == null ? 'requester'.tr : 'NIK ${p.createdBy}')}),
        role: _join(['Requester'.tr, p.createdByPosition?.name]),
        caption: p.createdAt == null ? '' : ptkStamp(p.createdAt!),
        state: PtkStepState.done,
      ),
      if (p.autoApproved)
        PtkStep(
          name: 'Auto approved',
          role: 'No approver in the structure'.tr,
          caption: p.createdAt == null ? '' : ptkStamp(p.createdAt!),
          state: PtkStepState.done,
        ),
      for (final a in p.approvers)
        PtkStep(
          name: a.isMe ? 'You'.tr : (a.name ?? 'NIK ${a.nik}'),
          role: a.position?.name ?? (a.isMe ? 'Approver'.tr : 'Approver · NIK @nik'.trWith({'nik': a.nik})),
          caption: a.approved
              ? 'Approved @value'.trWith({'value': ptkStamp(a.approvedAt!)})
              : (p.state == PtkState.canceled && p.canceledBy == a.nik)
                  ? 'Cancelled@value'.trWith({'value': p.canceledAt == null ? '' : ' ${ptkStamp(p.canceledAt!)}'})
                  : 'Not yet'.tr,
          state: a.approved
              ? PtkStepState.done
              : (p.state == PtkState.canceled && p.canceledBy == a.nik)
                  ? PtkStepState.canceled
                  : pending
                      ? PtkStepState.waiting
                      : PtkStepState.notYet,
        ),
      if (p.verification != null) _verifyStep(p),
      if (!p.rejectedAtVerification) switch (p.state) {
        PtkState.pending when p.waitingVerification => PtkStep(
            name: 'Approved',
            role: 'After the verification'.tr,
            caption: 'Then OD verifies it'.tr,
            state: PtkStepState.notYet,
          ),
        PtkState.pending => PtkStep(
            name: 'Approved',
            role: (p.approvedCount == 0
                    ? (p.remaining == 1 ? '1 approval needed' : '@remaining approvals needed')
                    : (p.remaining == 1 ? '1 more approval needed' : '@remaining more approvals needed'))
                .trWith({'remaining': '${p.remaining}'}),
            caption: 'Then HR can start recruiting'.tr,
            state: PtkStepState.notYet,
          ),
        PtkState.approved when p.od == null => PtkStep(
            name: 'Approved',
            role: p.autoApproved ? 'No approver in the structure'.tr : '@requiredCount of @requiredCount2 approvals'.trWith({'requiredCount': '${p.requiredCount}', 'requiredCount2': '${p.requiredCount}'}),
            caption: p.approvedAt == null ? 'HR can start recruiting'.tr : '@value · HR can start recruiting'.trWith({'value': ptkStamp(p.approvedAt!)}),
            state: PtkStepState.done,
          ),
        PtkState.approved => _approved(p),
        PtkState.closed => PtkStep(
            name: 'Closed',
            role: 'A candidate finished onboarding'.tr,
            caption: p.closedAt == null ? '' : ptkStamp(p.closedAt!),
            state: PtkStepState.done,
          ),
        PtkState.canceled when p.rejectedByOd => _approved(p),
        PtkState.canceled => PtkStep(
            name: 'Cancelled',
            role: p.cancelerName == null ? 'By an approver'.tr : 'By @cancelerName'.trWith({'cancelerName': '${p.cancelerName}'}),
            caption: p.canceledAt == null ? '' : ptkStamp(p.canceledAt!),
            state: PtkStepState.canceled,
          ),
      },
    ];
    // Verifikasi OD setelah Approved; pada PTK yang sudah Closed, sebelum langkah Closed
    if (p.od != null) steps.insert(p.state == PtkState.closed ? steps.length - 1 : steps.length, _odStep(p.od!));
    return steps;
  }

  /// Verifikasi per lokasi: di antara atasan dan Approved.
  static PtkStep _verifyStep(ModelPtk p) {
    final v = p.verification!;
    final by = v.name ?? (v.nik == null ? null : 'NIK ${v.nik}');
    final when = v.at == null ? '' : ptkStamp(v.at!);
    final who = p.canVerify ? 'You'.tr : (v.verifiers.isEmpty ? 'No verifier is set for this location'.tr : v.verifiers.join(' / '));
    return switch (v.status) {
      PtkVerifyStatus.notYet => PtkStep(name: 'Verification'.tr, role: who, caption: 'After the approvers approve it'.tr, state: PtkStepState.notYet),
      PtkVerifyStatus.waiting => PtkStep(name: 'Verification'.tr, role: who, caption: 'Waiting for verification'.tr, state: PtkStepState.waiting),
      PtkVerifyStatus.verified => PtkStep(name: 'Verified'.tr, role: by == null ? '' : 'By @name'.trWith({'name': by}), caption: when, state: PtkStepState.done),
      PtkVerifyStatus.rejected => PtkStep(
          name: 'Rejected at verification'.tr,
          role: by == null ? '' : 'By @name'.trWith({'name': by}),
          caption: _join([when, if (v.note != null) 'Reason: @reason'.trWith({'reason': v.note!})]),
          state: PtkStepState.canceled,
        ),
    };
  }

  /// Langkah "Approved" saat ada verifikasi OD: HR baru bisa merekrut setelah OD memverifikasi.
  static PtkStep _approved(ModelPtk p) => PtkStep(
        name: 'Approved',
        role: p.autoApproved ? 'No approver in the structure'.tr : '@requiredCount of @requiredCount2 approvals'.trWith({'requiredCount': '${p.requiredCount}', 'requiredCount2': '${p.requiredCount}'}),
        caption: p.approvedAt == null ? 'Then OD verifies it'.tr : '@value · Then OD verifies it'.trWith({'value': ptkStamp(p.approvedAt!)}),
        state: PtkStepState.done,
      );

  static PtkStep _odStep(PtkOd od) {
    final by = od.name ?? (od.nik == null ? null : 'NIK ${od.nik}');
    final when = od.at == null ? '' : ptkStamp(od.at!);
    return switch (od.status) {
      PtkOdStatus.waiting => PtkStep(
          name: 'OD verification'.tr,
          role: 'Waiting for OD to verify'.tr,
          caption: 'Then HR assigns a recruiter'.tr,
          state: PtkStepState.waiting,
        ),
      PtkOdStatus.verified => PtkStep(
          name: 'Verified by OD'.tr,
          role: by == null ? 'OD'.tr : 'By @name'.trWith({'name': by}),
          caption: _join([when, 'HR can start recruiting'.tr]),
          state: PtkStepState.done,
        ),
      PtkOdStatus.rejected => PtkStep(
          name: 'Rejected by OD'.tr,
          role: by == null ? 'OD'.tr : 'By @name'.trWith({'name': by}),
          caption: _join([when, if (od.note != null) 'Reason: @reason'.trWith({'reason': od.note!})]),
          state: PtkStepState.canceled,
        ),
    };
  }

}

/// Satu langkah di garis approval (canvas PtkDetail "Approval tracker").
class PtkStepRow extends StatelessWidget {
  const PtkStepRow({super.key, required this.step, this.last = false});

  final PtkStep step;
  final bool last;

  @override
  Widget build(BuildContext context) {
    final s = step;
    final Widget dot = switch (s.state) {
      PtkStepState.done => _circle(appSuccess, null, Icon(Icons.check_rounded, size: 14.sp, color: appWhite)),
      PtkStepState.canceled => _circle(appTextMuted, null, Icon(Icons.close_rounded, size: 14.sp, color: appWhite)),
      PtkStepState.waiting => _circle(appWarningSoft, appWarning, null),
      PtkStepState.notYet => _circle(null, appLineStrong, null),
    };
    final color = s.state == PtkStepState.waiting ? appWarning : appTextMuted;
    return IntrinsicHeight(
      child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Column(children: [
          dot,
          Expanded(child: Container(width: 2, constraints: BoxConstraints(minHeight: 20.sp), color: last ? Colors.transparent : appLine)),
        ]),
        SizedBox(width: 12.sp),
        Expanded(
          child: Padding(
            padding: EdgeInsets.only(bottom: last ? 0 : 14.sp),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(s.name.tr, style: AppText.bodyStrong),
              SizedBox(height: 2.sp),
              Text(s.role, style: AppText.caption),
              if (s.caption.isNotEmpty) ...[SizedBox(height: 2.sp), Text(s.caption, style: AppText.caption.copyWith(color: color))],
            ]),
          ),
        ),
      ]),
    );
  }

  Widget _circle(Color? fill, Color? border, Widget? child) => Container(
        width: 24.sp,
        height: 24.sp,
        alignment: Alignment.center,
        decoration: BoxDecoration(color: fill, shape: BoxShape.circle, border: border == null ? null : Border.all(color: border, width: 2)),
        child: child,
      );
}

/// Card putih dengan judul (canvas PtkDetail `section.card`).
class PtkSection extends StatelessWidget {
  const PtkSection({super.key, required this.title, this.caption, required this.children});

  final String title;
  final String? caption;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return EssCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Padding(padding: EdgeInsets.only(bottom: caption == null ? 6.sp : 4.sp), child: Text(title, style: AppText.section)),
        if (caption != null) Padding(padding: EdgeInsets.only(bottom: 12.sp), child: Text(caption!, style: AppText.caption)),
        ...children,
      ]),
    );
  }
}
