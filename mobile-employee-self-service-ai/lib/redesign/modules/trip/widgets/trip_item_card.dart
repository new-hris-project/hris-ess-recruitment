import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';

/// Satu tombol di bawah kartu transport / hotel (canvas TripTabItinerary: "Reschedule", "Request refund").
typedef TripItemAction = ({String label, bool danger, VoidCallback onTap});

/// Satu catatan di kartu. [wait]: menunggu orang lain (ikon jam pasir, canvas TripTabItineraryCases); lainnya ikon info.
typedef TripNote = ({String text, bool wait});

/// Badge satu transport / hotel (canvas TripStatuses bagian 3): amber menunggu, biru booked,
/// hijau issued / rescheduled, oranye refund, merah canceled.
/// [newOffer]: booking ditolak, OM membuat penawaran baru; amber seperti menunggu, bukan biru Booked.
Widget tripItemBadge({required String status, bool canceled = false, bool refund = false, bool reschedule = false, bool newOffer = false, bool rebooked = false}) {
  const wait = Icons.schedule_rounded;
  final (label, color, background, icon) = switch (status) {
    _ when canceled || status == 'Canceled' => ('Canceled', appDanger, appDangerSoft, Icons.close_rounded),
    _ when refund || status == 'Refund' => ('Refund', appOrange, appOrangeSoft, Icons.close_rounded),
    _ when reschedule || status == 'Reschedule' => ('Reschedule', appWarning, appWarningSoft, Icons.swap_horiz_rounded),
    _ when newOffer => ('New offer pending', appWarning, appWarningSoft, wait),
    'Rescheduled' => ('Rescheduled', appSuccess, appSuccessSoft, Icons.check_rounded),
    'Issued' => ('Issued', appSuccess, appSuccessSoft, Icons.check_rounded),
    'Book' || 'Booked' when rebooked => ('Re-booked', appBlue, appBlueSoft, wait),
    'Book' || 'Booked' => ('Booked', appBlue, appBlueSoft, wait),
    'Pending' => ('Pending', appWarning, appWarningSoft, wait),
    _ => (status, appBlue, appBlueSoft, null),
  };
  return EssBadge(label: label, color: color, background: background, icon: icon);
}

/// Dua ujung rute di kartu tiket: kota besar, kode kecil, garis putus-putus dengan ikon di tengah.
class TripRouteEnds extends StatelessWidget {
  const TripRouteEnds({super.key, required this.from, required this.to, required this.icon, this.fromCode, this.toCode});

  final String from;
  final String to;
  final String? fromCode;
  final String? toCode;
  final IconData icon;

  /// Lebar sesuai isi (kota panjang dibatasi), supaya kota tujuan menempel ke kanan kartu dan garis mengisi tengah.
  Widget _end(String city, String? code, CrossAxisAlignment align) => ConstrainedBox(
        constraints: BoxConstraints(maxWidth: 130.sp),
        child: Column(crossAxisAlignment: align, children: [
          Text(city, style: AppText.bodyStrong, maxLines: 1, overflow: TextOverflow.ellipsis, textAlign: align == CrossAxisAlignment.end ? TextAlign.right : TextAlign.left),
          if ((code ?? '').isNotEmpty && code != city) Text(code!, style: AppText.caption),
        ]),
      );

  @override
  Widget build(BuildContext context) {
    return Row(children: [
      _end(from, fromCode, CrossAxisAlignment.start),
      SizedBox(width: 10.sp),
      Expanded(
        child: Row(children: [
          const Expanded(child: EssDashedLine(color: appLineStrong)),
          Padding(padding: EdgeInsets.symmetric(horizontal: 6.sp), child: Icon(icon, size: 16.sp, color: appTextMuted)),
          const Expanded(child: EssDashedLine(color: appLineStrong)),
        ]),
      ),
      SizedBox(width: 10.sp),
      _end(to, toCode, CrossAxisAlignment.end),
    ]);
  }
}

/// Tombol garis abu (canvas .btn): kartu 40 / 13px, bawah layar 50 / 15px; aksi batal hanya teksnya merah.
class TripOutlineButton extends StatelessWidget {
  const TripOutlineButton({super.key, required this.label, required this.onTap, this.danger = false, this.large = false});

  final String label;
  final VoidCallback onTap;
  final bool danger;
  final bool large;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: appWhite,
      shape: const StadiumBorder(side: BorderSide(color: appLine)),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Container(
          height: (large ? 50 : 40).sp,
          padding: EdgeInsets.symmetric(horizontal: 12.sp),
          alignment: Alignment.center,
          child: Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.button.copyWith(fontSize: (large ? 15 : 13).sp, color: danger ? appDanger : appInk),
          ),
        ),
      ),
    );
  }
}

/// Baris label / nilai di detail trip (canvas .kv: 14px, label 84, jarak 8, padding 5).
class TripKv extends StatelessWidget {
  const TripKv({super.key, required this.label, this.value, this.child, this.muted = false});

  final String label;
  final String? value;

  /// Nilai berupa widget, misalnya link "Open".
  final Widget? child;

  /// Nilai abu ("Not issued yet").
  final bool muted;

  @override
  Widget build(BuildContext context) {
    final style = AppText.body.copyWith(height: 1.35, color: muted ? appTextMuted : appInk);
    return Padding(
      padding: EdgeInsets.symmetric(vertical: 5.sp),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        // Label 96 + jarak 8, sama dengan EssKeyValue(labelWidth: 96): "Issued Ticket" tidak menempel ke "Open".
        SizedBox(width: 96.sp, child: Text(label, style: style.copyWith(color: appTextMuted))),
        SizedBox(width: 8.sp),
        Expanded(child: child ?? Text((value ?? '').trim().isEmpty ? '-' : value!, style: style)),
      ]),
    );
  }
}

/// Link biru kecil tanpa padding ("Open", "Open booking file").
class TripLink extends StatelessWidget {
  const TripLink({super.key, required this.label, required this.onTap});

  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Align(
        alignment: Alignment.centerLeft,
        child: InkWell(onTap: onTap, child: Text(label, style: AppText.label.copyWith(color: appBlue, fontWeight: FontWeight.w500, height: 1.5))),
      );
}

/// Booking dari OM yang menunggu jawaban (canvas TripTabTripCheck): kotak garis abu, judul biru, Reject / Confirm.
class TripBookingBox extends StatelessWidget {
  const TripBookingBox({super.key, required this.title, required this.text, required this.rejectLabel, required this.confirmLabel, this.viewLabel, this.onView, required this.onReject, required this.onConfirm});

  final String title;
  final String text;
  final String? viewLabel;
  final VoidCallback? onView;
  final String rejectLabel;
  final String confirmLabel;
  final VoidCallback onReject;
  final VoidCallback onConfirm;

  Widget _pill(String label, Color bg, Color fg, Color? border, VoidCallback onTap) => Material(
        color: bg,
        shape: StadiumBorder(side: border == null ? BorderSide.none : BorderSide(color: border)),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: SizedBox(height: 40.sp, child: Center(child: Text(label, style: AppText.button.copyWith(fontSize: 13.sp, color: fg)))),
        ),
      );

  @override
  Widget build(BuildContext context) {
    final gap = SizedBox(height: 6.sp);
    return Container(
      margin: EdgeInsets.only(bottom: 10.sp),
      padding: EdgeInsets.all(12.sp),
      decoration: BoxDecoration(color: appWhite, borderRadius: BorderRadius.circular(12.sp), border: Border.all(color: appLine)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(title, style: AppText.bodyStrong.copyWith(color: appBlue)),
        gap,
        Text(text, style: AppText.caption.copyWith(color: appTextBody, height: 1.5)),
        if (onView != null && viewLabel != null) ...[gap, TripLink(label: viewLabel!, onTap: onView!)],
        SizedBox(height: 10.sp),
        Row(children: [
          Expanded(child: _pill(rejectLabel, appWhite, appDanger, appDangerBorder, onReject)),
          SizedBox(width: 8.sp),
          Expanded(child: _pill(confirmLabel, appInk, appWhite, null, onConfirm)),
        ]),
      ]),
    );
  }
}

/// Kartu satu transport / hotel di tab Itinerary, Transport dan Hotel (canvas TripTabItinerary).
/// Ikon abu, jenis, nama, tanggal, badge; lalu rute, baris detail, bagian buka-tutup (penumpang / kamar),
/// catatan status, dan tombol aksi.
class TripItemCard extends StatelessWidget {
  const TripItemCard({
    super.key,
    required this.icon,
    required this.kind,
    required this.title,
    required this.when,
    this.badge,
    this.route,
    this.details = const [],
    this.moreLabel,
    this.expanded = false,
    this.onToggle,
    this.more = const [],
    this.notes = const [],
    this.actions = const [],
  });

  final IconData icon;

  /// "Transport · Airplane", "Hotel · Pekanbaru".
  final String kind;
  final String title;
  final String when;
  final Widget? badge;
  final Widget? route;

  /// Baris yang selalu tampil (Pickup, New depart, GL no., Notes).
  final List<Widget> details;

  /// "1 Passenger", "2 Rooms · 1 Guest". Null = tidak ada bagian buka-tutup.
  final String? moreLabel;
  final bool expanded;
  final VoidCallback? onToggle;
  final List<Widget> more;
  final List<TripNote> notes;
  final List<TripItemAction> actions;

  @override
  Widget build(BuildContext context) {
    return EssCard(
      padding: EdgeInsets.all(14.sp),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Container(
            width: 36.sp,
            height: 36.sp,
            decoration: BoxDecoration(color: appSurfaceMuted, borderRadius: BorderRadius.circular(10.sp)),
            child: Icon(icon, size: 18.sp, color: appInkSoft),
          ),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(kind, style: AppText.caption),
              SizedBox(height: 2.sp),
              Text(title, style: AppText.bodyStrong),
              if (when.isNotEmpty) ...[SizedBox(height: 2.sp), Text(when, style: AppText.caption)],
            ]),
          ),
          if (badge != null) ...[SizedBox(width: 8.sp), badge!],
        ]),
        if (route != null) ...[SizedBox(height: 10.sp), route!],
        if (details.isNotEmpty) ...[SizedBox(height: 6.sp), ...details],
        if (moreLabel != null) ...[
          Padding(padding: EdgeInsets.only(top: 10.sp), child: const Divider(height: 1, thickness: 1, color: appSurfaceMuted)),
          InkWell(
            onTap: onToggle,
            child: Padding(
              padding: EdgeInsets.symmetric(vertical: 10.sp),
              child: Row(children: [
                Expanded(child: Text(moreLabel!, style: AppText.label.copyWith(color: appInkSoft, fontWeight: FontWeight.w600))),
                Icon(expanded ? Icons.keyboard_arrow_up_rounded : Icons.keyboard_arrow_down_rounded, size: 18.sp, color: appTextMuted),
              ]),
            ),
          ),
          if (expanded) ...more,
        ],
        for (final n in notes)
          Padding(
            padding: EdgeInsets.only(top: 8.sp),
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Padding(padding: EdgeInsets.only(top: 2.sp), child: Icon(n.wait ? Icons.hourglass_empty_rounded : Icons.info_outline_rounded, size: 14.sp, color: appTextMuted)),
              SizedBox(width: 6.sp),
              Expanded(child: Text(n.text, style: AppText.label.copyWith(height: 1.45))),
            ]),
          ),
        // Dua tombol per baris, seperti canvas.
        for (var i = 0; i < actions.length; i += 2)
          Padding(
            padding: EdgeInsets.only(top: 10.sp),
            child: Row(children: [
              for (final (j, a) in actions.skip(i).take(2).indexed) ...[
                if (j > 0) SizedBox(width: 8.sp),
                Expanded(child: TripOutlineButton(label: a.label, danger: a.danger, onTap: a.onTap)),
              ],
            ]),
          ),
      ]),
    );
  }
}
