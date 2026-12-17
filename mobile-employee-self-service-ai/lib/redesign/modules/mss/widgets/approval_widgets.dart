import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/controller/controller_approvals.dart';

/// Kartu satu jenis di halaman Approvals: judul huruf kapital (gaya kartu General info), "N requests" di kanan, lalu barisnya.
class ApprovalGroupCard extends StatelessWidget {
  const ApprovalGroupCard({super.key, required this.group, required this.items, required this.onOpen, required this.onApprove, required this.onReject});

  final ApprovalGroup group;
  final List<PendingApproval> items;
  final void Function(PendingApproval) onOpen;
  final void Function(PendingApproval) onApprove;
  final void Function(PendingApproval) onReject;

  @override
  Widget build(BuildContext context) {
    final n = items.length;
    return EssCard(
      padding: EdgeInsets.fromLTRB(14.sp, 14.sp, 14.sp, 4.sp),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          Icon(group.icon, size: 16.sp, color: group.color),
          SizedBox(width: 8.sp),
          Expanded(child: Text(group.label.toUpperCase(), style: AppText.caption.copyWith(letterSpacing: 0.7, fontWeight: FontWeight.w600))),
          Text(n == 1 ? '1 request'.tr : '@n requests'.trWith({'n': '$n'}), style: AppText.caption.copyWith(color: appInkSoft, fontWeight: FontWeight.w500)),
        ]),
        SizedBox(height: 4.sp),
        for (var i = 0; i < n; i++)
          ApprovalRow(
            item: items[i],
            last: i == n - 1,
            onOpen: () => onOpen(items[i]),
            onApprove: () => onApprove(items[i]),
            onReject: () => onReject(items[i]),
          ),
      ]),
    );
  }
}

/// Satu permintaan: avatar, nama (+ label tahap), ringkasan dan waktu kirim; ✕ / ✓ bulat di kanan. Ketuk baris = detail.
class ApprovalRow extends StatelessWidget {
  const ApprovalRow({super.key, required this.item, required this.onOpen, required this.onApprove, required this.onReject, this.last = false});

  final PendingApproval item;
  final VoidCallback onOpen;
  final VoidCallback onApprove;
  final VoidCallback onReject;
  final bool last;

  @override
  Widget build(BuildContext context) {
    final sent = item.sentAt;
    final rejectLabel = item.group == ApprovalGroup.ptk && !item.ptk!.canVerify ? 'Cancel'.tr : 'Reject'.tr;
    return Container(
      decoration: BoxDecoration(border: last ? null : const Border(bottom: BorderSide(color: appSurfaceMuted))),
      padding: EdgeInsets.symmetric(vertical: 10.sp),
      child: Row(children: [
        Expanded(
          child: InkWell(
            onTap: onOpen,
            child: Row(children: [
              EssAvatar(initials: EssAvatar.initialsOf(item.name), size: 36),
              SizedBox(width: 12.sp),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Wrap(spacing: 6.sp, runSpacing: 2.sp, crossAxisAlignment: WrapCrossAlignment.center, children: [
                    Text(item.name, style: AppText.bodyStrong),
                    if (item.badge != null) EssBadge(label: item.badge!, color: appWarning, background: appWarningSoft),
                  ]),
                  Text(
                    [item.summary, if (sent != null) Format.relative(sent, hasTime: item.sentHasTime)].where((s) => s.isNotEmpty).join(' · '),
                    style: AppText.caption,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                ]),
              ),
            ]),
          ),
        ),
        SizedBox(width: 8.sp),
        _RoundAction(icon: Icons.close_rounded, label: '$rejectLabel ${item.name}', danger: true, onTap: onReject),
        SizedBox(width: 8.sp),
        _RoundAction(icon: Icons.check_rounded, label: 'Approve @name'.trWith({'name': item.name}), onTap: onApprove),
      ]),
    );
  }
}

class _RoundAction extends StatelessWidget {
  const _RoundAction({required this.icon, required this.label, required this.onTap, this.danger = false});

  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final bool danger;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: label,
      child: Material(
        color: danger ? appWhite : appInk,
        shape: CircleBorder(side: danger ? const BorderSide(color: appDangerBorder) : BorderSide.none),
        child: InkWell(
          customBorder: const CircleBorder(),
          onTap: onTap,
          child: SizedBox(width: 44.sp, height: 44.sp, child: Icon(icon, size: 18.sp, color: danger ? appDanger : appWhite)),
        ),
      ),
    );
  }
}

/// Isi konfirmasi Approve all: satu baris per jenis.
class ApproveAllSummary extends StatelessWidget {
  const ApproveAllSummary({super.key, required this.rows});

  final List<(String, String)> rows;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(horizontal: 12.sp, vertical: 4.sp),
      decoration: BoxDecoration(border: Border.all(color: appLine), borderRadius: BorderRadius.circular(14.sp)),
      child: Column(children: [
        for (var i = 0; i < rows.length; i++)
          Container(
            padding: EdgeInsets.symmetric(vertical: 8.sp),
            decoration: BoxDecoration(border: i == rows.length - 1 ? null : const Border(bottom: BorderSide(color: appSurfaceMuted))),
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Expanded(child: Text(rows[i].$1, style: AppText.caption)),
              SizedBox(width: 8.sp),
              Expanded(child: Text(rows[i].$2, style: AppText.bodyStrong.copyWith(fontSize: 13.sp), textAlign: TextAlign.right)),
            ]),
          ),
      ]),
    );
  }
}

/// Dialog selama Approve all berjalan: "Approving 5 of 10…", progress bar, permintaan yang sedang diproses. Tidak bisa ditutup.
class ApproveAllProgress extends StatelessWidget {
  const ApproveAllProgress({super.key, required this.total});

  final int total;

  @override
  Widget build(BuildContext context) {
    final c = ControllerApprovals.to;
    return PopScope(
      canPop: false,
      child: EssBlurredDialog(
        child: Center(
          child: Container(
            margin: EdgeInsets.symmetric(horizontal: 24.sp),
            padding: EdgeInsets.all(20.sp),
            decoration: BoxDecoration(
              color: appWhite,
              borderRadius: BorderRadius.circular(radiusSheet),
              boxShadow: const [BoxShadow(color: appShadowDialog, blurRadius: 60, offset: Offset(0, 24))],
            ),
            child: Material(
              color: Colors.transparent,
              child: Obx(() {
                final n = (c.done.value + 1).clamp(1, total);
                final i = c.current.value;
                return Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('Approving @n of @total…'.trWith({'n': '$n', 'total': '$total'}), style: AppText.dialogTitle),
                  SizedBox(height: 12.sp),
                  ClipRRect(
                    borderRadius: BorderRadius.circular(radiusPill),
                    child: LinearProgressIndicator(value: c.done.value / total, minHeight: 8.sp, color: appInk, backgroundColor: appSurfaceMuted),
                  ),
                  SizedBox(height: 12.sp),
                  Text(
                    '@valueKeep the app open until it finishes.'.trWith({'value': i == null ? '' : 'Now: ${i.name} · ${i.group.label}. '}),
                    style: AppText.body,
                  ),
                ]);
              }),
            ),
          ),
        ),
      ),
    );
  }
}

/// Isi hasil Approve all: permintaan yang tidak disetujui dan alasannya dari server.
class ApproveAllFailures extends StatelessWidget {
  const ApproveAllFailures({super.key, required this.failures});

  final List<ApprovalFailure> failures;

  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Text('NOT APPROVED · @failuresCount'.trWith({'failuresCount': '${failures.length}'}), style: AppText.caption.copyWith(color: appDanger, letterSpacing: 0.7, fontWeight: FontWeight.w600)),
      for (final f in failures)
        Container(
          margin: EdgeInsets.only(top: 8.sp),
          padding: EdgeInsets.symmetric(horizontal: 12.sp, vertical: 10.sp),
          decoration: BoxDecoration(color: appDangerSoft, border: Border.all(color: appDangerBorder), borderRadius: BorderRadius.circular(14.sp)),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('${f.item.name} · ${f.item.group.label}', style: AppText.bodyStrong),
            Text(f.reason, style: AppText.caption.copyWith(color: appTextBody)),
          ]),
        ),
    ]);
  }
}
