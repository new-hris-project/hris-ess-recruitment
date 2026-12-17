import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/controller/controller_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/screen/screen_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/services/service_mss_history.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/widgets/mss_widgets.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Tile LEAVE / TRIP / CLAIM di tab MSS (canvas MssLeaveHistory, MssTripHistory, MssClaimHistory).
void openTeamRequests(MssArea area) => Get.to(() => ScreenTeamRequests(area: area));

/// Permintaan tim satu area: tab Waiting (yang menunggu, bisa approve/reject) dan History (yang sudah diputuskan).
/// Waiting asli dari /approval; History masih data contoh sampai API riwayat ada.
class ScreenTeamRequests extends StatefulWidget {
  const ScreenTeamRequests({super.key, required this.area});

  final MssArea area;

  @override
  State<ScreenTeamRequests> createState() => _ScreenTeamRequestsState();
}

class _ScreenTeamRequestsState extends State<ScreenTeamRequests> {
  static const _filters = [null, AppStatus.approved, AppStatus.approvedHr, AppStatus.rejected, AppStatus.rejectedHr, AppStatus.canceled];

  // Canvas: tile membuka tab History.
  int _tab = 1;
  int _filter = 0;
  List<ModelDecidedRequest>? _history;
  String? _error;

  ControllerMss get _c => findOrPutController(() => ControllerMss());

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    List<ModelDecidedRequest> h = const [];
    String? error;
    try {
      h = await MssHistoryApi.instance.history(widget.area);
    } catch (e) {
      error = e.toString();
    }
    if (!mounted) return;
    setState(() {
      _history = h;
      _error = error;
    });
  }

  @override
  Widget build(BuildContext context) {
    final area = widget.area;
    return Obx(() {
      final c = _c;
      final waiting = c.approvals.where((a) => area.kinds.contains(a.kind)).toList();
      final status = _filters[_filter];
      final history = (_history ?? const <ModelDecidedRequest>[]).where((h) => status == null || h.status == status).toList();
      return EssScaffold(
        onRefresh: _tab == 0 ? c.loadApprovals : _load,
        header: EssHeader(
          eyebrow: 'Manager Self Service'.tr,
          title: area.title,
          subtitle: area.subtitle,
          actions: [if (_tab == 1 && !MssHistoryApi.isReal) const EssDevBadge()],
          bottom: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            EssSegmented(labels: ['Waiting'.tr, 'History'.tr], badges: [waiting.length, 0], selected: _tab, onDark: true, onChanged: (i) => setState(() => _tab = i)),
            if (_tab == 1) ...[
              SizedBox(height: 10.sp),
              EssChipBar(labels: [for (final s in _filters) s?.label ?? 'All'], selected: _filter, onDark: true, onSelected: (i) => setState(() => _filter = i)),
            ],
          ]),
        ),
        children: _tab == 0
            ? [
                if (c.loadingApprovals.value)
                  const LoadingView(count: 2, itemHeight: 170)
                else if (waiting.isEmpty)
                  EmptyView(title: 'All caught up'.tr, message: 'New requests from your team show here.'.tr, icon: Icons.task_alt_rounded)
                else
                  for (final a in waiting) MssApprovalCard(item: a, onApprove: () => c.approve(a), onReject: () => c.reject(a), onTap: () => openApproval(a)),
              ]
            : [
                if (!MssHistoryApi.isReal)
                  EssDevNote(
                    title: 'History is in development'.tr,
                    message: 'Today the server only sends requests that are waiting for you. Requests you already decided show here once the history API is ready. These are samples.'.tr,
                  ),
                if (_history == null)
                  const LoadingView(count: 3, itemHeight: 150)
                else if (_error != null)
                  EmptyView(title: "Can't load history".tr, message: _error!, icon: Icons.cloud_off_rounded, actionLabel: 'Try again'.tr, onAction: _load)
                else if (history.isEmpty)
                  EmptyView(title: 'Nothing here'.tr, message: 'No requests with this status.'.tr, icon: Icons.history_rounded)
                else
                  for (final (i, h) in history.indexed) ...[
                    if (i == 0 || !_sameMonth(history[i - 1].sentAt, h.sentAt)) EssSectionLabel(DateFormat('MMMM y').format(h.sentAt)),
                    _HistoryCard(item: h),
                  ],
                SizedBox(height: 16.sp),
              ],
      );
    });
  }

  static bool _sameMonth(DateTime a, DateTime b) => a.year == b.year && a.month == b.month;
}

class _HistoryCard extends StatelessWidget {
  const _HistoryCard({required this.item});

  final ModelDecidedRequest item;

  @override
  Widget build(BuildContext context) {
    return EssCard(
      onTap: () => Get.to(() => ScreenDecidedRequest(item: item)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          EssAvatar(initials: EssAvatar.initialsOf(item.name), size: 40),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(item.name, style: AppText.bodyStrong),
              Text(item.type, style: AppText.caption, maxLines: 1, overflow: TextOverflow.ellipsis),
            ]),
          ),
          Icon(Icons.chevron_right_rounded, size: 18.sp, color: appTextFaint),
        ]),
        SizedBox(height: 10.sp),
        for (final (k, v) in item.rows) EssKeyValue(label: k, value: v),
        Divider(height: 20.sp, color: appSurfaceMuted),
        Row(children: [
          EssBadge(label: item.status.label, color: item.status.color, background: item.status.background),
          SizedBox(width: 8.sp),
          Expanded(child: Text(item.caption, style: AppText.caption, textAlign: TextAlign.right, maxLines: 2, overflow: TextOverflow.ellipsis)),
        ]),
      ]),
    );
  }
}

/// Permintaan tim yang sudah diputuskan (canvas MssHistoryDetail): detail dan progres. Hanya dibaca.
class ScreenDecidedRequest extends StatelessWidget {
  const ScreenDecidedRequest({super.key, required this.item});

  final ModelDecidedRequest item;

  @override
  Widget build(BuildContext context) {
    final h = item;
    final steps = h.steps;
    return EssScaffold(
      header: EssHeader(
        bright: true,
        actions: [EssBadge(label: h.status.label, color: h.status.color, background: h.status.background)],
        titleWidget: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            EssAvatar(initials: EssAvatar.initialsOf(h.name), size: 40, onDark: true),
            SizedBox(width: 10.sp),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(h.name, style: AppText.bodyStrong.copyWith(color: appOnDark)),
                Text([h.position, 'sent @value'.trWith({'value': DateFormat('EEE d MMM HH:mm').format(h.sentAt)})].whereType<String>().join(' · '), style: AppText.caption.copyWith(color: appOnDarkMuted)),
              ]),
            ),
          ]),
          SizedBox(height: 14.sp),
          Text(h.headline, style: AppText.hero.copyWith(fontSize: h.headline.length > 14 ? 34.sp : 48.sp)),
          SizedBox(height: 8.sp),
          if (!MssHistoryApi.isReal) const EssDevBadge(),
        ]),
        subtitle: h.type,
      ),
      children: [
        EssSectionLabel('Details'.tr),
        EssKeyValue(label: 'Type'.tr, value: h.type),
        for (final (k, v) in h.rows) EssKeyValue(label: k, value: v),
        if (h.attachments.isNotEmpty) ...[
          EssSectionLabel('Attachments'.tr),
          for (final (i, path) in h.attachments.indexed)
            EssActionRow(icon: Icons.attach_file_rounded, label: 'Attachment @value'.trWith({'value': '${i + 1}'}), onTap: () => FileService.open(path, index: i, total: h.attachments.length)),
        ],
        EssSectionLabel('Progress'.tr),
        for (final (i, s) in steps.indexed)
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            SizedBox(
              width: 12.sp,
              child: Column(children: [
                SizedBox(height: 4.sp),
                Container(
                  width: 12.sp,
                  height: 12.sp,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: !s.done ? appWhite : (i == steps.length - 1 ? h.status.color : appInk),
                    border: s.done ? null : Border.all(color: appLineStrong, width: 2),
                  ),
                ),
                if (i < steps.length - 1) Container(width: 2, height: 36.sp, color: appLine),
              ]),
            ),
            SizedBox(width: 12.sp),
            Expanded(
              child: Padding(
                padding: EdgeInsets.only(bottom: 12.sp),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(s.label, style: AppText.bodyStrong.copyWith(color: s.done ? appInk : appTextMuted)),
                  Text([if (s.done) DateFormat('EEE d MMM, HH:mm').format(s.at), s.note].whereType<String>().join(' · '), style: AppText.caption),
                ]),
              ),
            ),
          ]),
        EssInfoNote("Read only. You already decided this request, so it can't be approved or rejected again.".tr),
        SizedBox(height: 16.sp),
      ],
    );
  }
}
