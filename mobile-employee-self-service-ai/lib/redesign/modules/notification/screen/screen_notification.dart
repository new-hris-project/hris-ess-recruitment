import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:async';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/config/app_routes.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/mobil_pool/screen/screen_mobil_pool.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/controller/controller_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/screen/screen_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/screen/screen_team_requests.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/services/service_mss_history.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/controller/controller_notification.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/model/model_notification.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/screen/screen_ptk.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/screen/screen_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_dinas_detail.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/screen/screen_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

ControllerNotification get notifications => ControllerNotification.to;

/// Halaman daftar untuk payload.type dari server; null = tidak ada halaman (pengumuman / general).
String? _routeOf(String context) => switch (context) {
      'cuti' || 'izin' => AppRoutes.leave,
      'dinas' => AppRoutes.trip,
      'medical' => AppRoutes.medical,
      'attendance' => AppRoutes.attendance,
      'transport' => AppRoutes.transport,
      'akomodasi' => AppRoutes.hotel,
      _ => null,
    };

/// Jenis yang bisa muncul di approval MSS (GET /get_trn_approval).
const _approvable = {'cuti', 'izin', 'dinas', 'medical', 'attendance'};

/// Buka halaman tujuan sebuah notifikasi. Status dibaca langsung berlaku di HP, jadi tidak ada loading.
/// Pengajuan bawahan yang masih menunggu → halaman approval-nya; yang sudah diputuskan → detailnya di riwayat MSS;
/// selain itu (pengajuan sendiri) → daftar modulnya.
Future<void> openNotification(ModelNotification n) async {
  notifications.markRead(n);
  // PTK: payload.id = kode PTK → langsung ke detailnya (dimuat dari server).
  if (n.context == 'ptk' && n.contextId != null) {
    Get.to(() => ScreenPtkDetail(code: n.contextId!), preventDuplicates: false);
    return;
  }
  // Kandidat yang CV-nya dikirim HR ke user PTK: payload.id = id persetujuannya → detail kandidat
  if (n.context == 'screening_review' && int.tryParse(n.contextId ?? '') != null) {
    openScreeningReview(int.parse(n.contextId!));
    return;
  }
  // Event business trip: payload-nya id trip → detailnya, yang mengecek akses lagi di server.
  if (n.context == ModelNotification.trip) {
    if (n.contextId != null) await openTripEvent(n.contextId!);
    return;
  }
  // Mobil Pool tanpa trip diproses / ditolak OM → menu Mobil Pool (yang dari trip memakai konteks trip).
  if (n.context == 'mobil_pool') {
    Get.to(() => ScreenMobilPool(), preventDuplicates: false);
    return;
  }
  final route = _routeOf(n.context);
  if (route == null) return;
  if (_approvable.contains(n.context) && n.contextId != null) {
    // Pakai item dari daftar MSS, supaya "1 of 4 waiting" dan lanjut ke berikutnya tetap jalan.
    final mss = findOrPutController(() => ControllerMss());
    if (mss.approvals.isEmpty) await mss.loadApprovals();
    final a = mss.approvals.firstWhereOrNull((a) => a.id == n.contextId && (a.type ?? '').toLowerCase() == n.context);
    if (a != null) {
      openApproval(a);
      return;
    }
  }
  // Pengajuan bawahan yang sudah diputuskan → detail riwayat MSS (bukan daftar milik user sendiri).
  final area = _historyArea(n.context);
  if (area != null && n.contextId != null) {
    final decided = await _findDecided(area, n.context, n.contextId!);
    if (decided != null) {
      Get.to(() => ScreenDecidedRequest(item: decided), preventDuplicates: false);
      return;
    }
  }
  Get.toNamed(route);
}

/// Area riwayat MSS untuk jenis notifikasi; null = tidak ada riwayat tim (attendance, transport, ...).
MssArea? _historyArea(String context) => switch (context) {
      'cuti' || 'izin' => MssArea.leave,
      'dinas' => MssArea.trip,
      'medical' => MssArea.claim,
      _ => null,
    };

/// Pengajuan tim yang sudah diputuskan dengan jenis dan id ini, atau null (pengajuan sendiri, atau riwayat gagal dimuat).
/// Cuti dan izin satu area tapi id-nya dari tabel berbeda, jadi jenisnya ikut dicocokkan.
Future<ModelDecidedRequest?> _findDecided(MssArea area, String type, String id) async {
  LoadingDialog.show(message: 'Opening...'.tr);
  try {
    final history = await MssHistoryApi.instance.history(area);
    return history.firstWhereOrNull((h) => h.id == id && h.apiType == type);
  } catch (_) {
    return null;
  } finally {
    LoadingDialog.hide();
  }
}

/// Push atau inbox business trip diketuk. context_id selalu id trip, juga untuk pembatalan dan reschedule.
/// Atasan yang masih harus memutuskan (trip baru, pembatalan, reschedule) → halaman approval-nya di MSS, supaya
/// Approve / Reject langsung ada. Selain itu → detail trip yang dimuat baru dari server.
Future<void> openTripEvent(String tripId) async {
  final mss = findOrPutController(() => ControllerMss());
  // Push berarti ada yang baru, jadi daftar approval selalu dimuat ulang.
  LoadingDialog.show(message: 'Opening...'.tr);
  await mss.loadApprovals();
  LoadingDialog.hide();
  final a = mss.approvals.firstWhereOrNull((a) => a.tripId == tripId);
  if (a != null) {
    openApproval(a);
    return;
  }
  // Trip yang sama mungkin sudah terbuka di bawah: muat ulang juga, dan halaman baru memakai controller sendiri
  // supaya status terbaru (mis. Approved / Rejected) tampil, bukan isi lama.
  if (Get.isRegistered<ControllerTripDinasDetail>(tag: tripId)) unawaited(Get.find<ControllerTripDinasDetail>(tag: tripId).load());
  Get.to(() => ScreenTripDinasDetail(id: tripId, tag: '$tripId#${DateTime.now().microsecondsSinceEpoch}'), preventDuplicates: false);
}

/// Notifikasi (canvas NotificationsKeep): satu daftar dari inbox api-ess, terbaru dulu.
/// Yang sudah dibaca tetap 7 hari lalu hilang; geser ke kiri untuk hapus (dengan Undo). Data dari HP dulu, lalu
/// diperbarui di belakang layar.
class ScreenNotification extends StatefulWidget {
  const ScreenNotification({super.key});

  @override
  State<ScreenNotification> createState() => _ScreenNotificationState();
}

class _ScreenNotificationState extends State<ScreenNotification> {
  @override
  void initState() {
    super.initState();
    notifications.sync();
  }

  Future<void> _markAll() async {
    final count = await notifications.markAllRead();
    if (count == 0) return;
    CustomToast.show(ToastType.success, '@count notification@value marked read'.trWith({'count': '$count', 'value': count == 1 ? '' : 's'}));
  }

  void _delete(ModelNotification n) {
    notifications.delete(n);
    CustomToast.show(ToastType.success, 'Notification deleted'.tr,
        action: 'Undo'.tr, onAction: () => notifications.undoDelete(n), duration: ControllerNotification.undoWindow);
  }

  @override
  Widget build(BuildContext context) {
    final s = notifications;
    return Obx(() {
      final unread = s.unread;
      final items = s.items.toList();
      return EssScaffold(
        onRefresh: s.sync,
        header: EssHeader(
          title: 'Notifications'.tr,
          subtitle: unread == 0 ? 'All caught up'.tr : '@unread unread · read ones stay 7 days, then clear'.trWith({'unread': '$unread'}),
          actions: [if (unread > 0) EssHeaderPill(label: 'Mark all read'.tr, onTap: _markAll)],
        ),
        children: [
          if (items.isEmpty)
            EmptyView(
              title: 'No new notifications'.tr,
              message: 'Approvals and updates on your requests show up here.'.tr,
              icon: Icons.notifications_none_rounded,
            )
          else ...[
            SizedBox(height: 4.sp),
            for (final n in items) _Row(n, onOpen: () => openNotification(n), onRead: () => s.markRead(n), onDelete: () => _delete(n)),
            SizedBox(height: 16.sp),
            Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Padding(padding: EdgeInsets.only(top: 2.sp), child: Icon(Icons.info_outline_rounded, size: 14.sp, color: appTextMuted)),
              SizedBox(width: 8.sp),
              Expanded(
                child: Text('Swipe a notification left to delete it. Read ones stay for 7 days, then clear, and business trip updates clear this way too. Requests stay in their own lists.'.tr,
                    style: AppText.caption),
              ),
            ]),
            SizedBox(height: 16.sp),
          ],
        ],
      );
    });
  }
}

class _Row extends StatelessWidget {
  const _Row(this.n, {required this.onOpen, required this.onRead, required this.onDelete});

  final ModelNotification n;
  final VoidCallback onOpen;
  final VoidCallback onRead;
  final VoidCallback onDelete;

  /// Belum dibaca: "Alasan: ... · 16:40". Sudah dibaca: "Read yesterday · clears in 6 days".
  String _meta() {
    final now = DateTime.now();
    int daysAgo(DateTime t) => DateTime(now.year, now.month, now.day).difference(DateTime(t.year, t.month, t.day)).inDays;
    if (!n.read) {
      final when = daysAgo(n.time) == 0 ? DateFormat('HH:mm').format(n.time) : DateFormat('EEE d MMM').format(n.time);
      return [if (n.description != null) n.description!, when].join(' · ');
    }
    final d = daysAgo(n.readAt!);
    final read = d == 0 ? 'Read today'.tr : (d == 1 ? 'Read yesterday'.tr : 'Read @d days ago'.trWith({'d': '$d'}));
    final left = ControllerNotification.keepRead.inDays - d;
    return '$read · ${left <= 1 ? 'clears tomorrow'.tr : 'clears in @left days'.trWith({'left': '$left'})}';
  }

  @override
  Widget build(BuildContext context) {
    final row = Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Expanded(
        child: InkWell(
          onTap: onOpen,
          child: Padding(
            padding: EdgeInsets.symmetric(vertical: 12.sp),
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Container(
                width: 8.sp,
                height: 8.sp,
                margin: EdgeInsets.only(top: 6.sp),
                decoration: BoxDecoration(color: n.read ? Colors.transparent : appBlueBright, shape: BoxShape.circle),
              ),
              SizedBox(width: 12.sp),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(n.title, style: AppText.bodyStrong.copyWith(fontWeight: n.read ? FontWeight.w400 : FontWeight.w500)),
                  if (n.subtitle.isNotEmpty) ...[SizedBox(height: 2.sp), Text(n.subtitle, style: AppText.label)],
                  SizedBox(height: 2.sp),
                  Text(_meta(), style: AppText.caption),
                ]),
              ),
            ]),
          ),
        ),
      ),
      if (!n.read)
        IconButton(
          tooltip: 'Mark as read'.tr,
          onPressed: onRead,
          icon: Icon(Icons.check_circle_outline_rounded, size: 20.sp, color: appBlueBright),
        ),
    ]);
    // Geser ke kiri: tombol merah dengan tong sampah (canvas NotificationsKeep).
    return Dismissible(
      key: ValueKey(n.id),
      direction: n.canDelete ? DismissDirection.endToStart : DismissDirection.none,
      onDismissed: (_) => onDelete(),
      background: Container(
        color: appDanger,
        alignment: Alignment.centerRight,
        padding: EdgeInsets.only(right: 24.sp),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Icon(Icons.delete_outline_rounded, size: 20.sp, color: appWhite),
          SizedBox(height: 4.sp),
          Text('Delete'.tr, style: AppText.caption.copyWith(color: appWhite, fontWeight: FontWeight.w500)),
        ]),
      ),
      child: Container(color: appWhite, child: row),
    );
  }
}
