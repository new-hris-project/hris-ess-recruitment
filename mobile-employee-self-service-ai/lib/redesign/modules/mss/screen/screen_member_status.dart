import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/model/model_mss.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/screen/screen_member_attendance.dart';
import 'package:mobile_employee_self_service/redesign/modules/mss/services/service_member.dart';

/// Buka status satu anggota tim pada [day] (dari Team status, Team directory, Team summary).
void openMemberStatus(ModelTeamMember m, DateTime day) => Get.to(() => ScreenMemberStatus(member: m, day: day), preventDuplicates: false);

/// Hari [day] dari /team_activity sebagai satu hari kalender (jam asli, sama dengan header). Null = belum ada data hari itu.
ModelMemberDay? memberDayFromTeam(ModelTeamMember m, DateTime day, String shiftStart) {
  final status = switch (m.state) {
    TeamState.present => MemberDayStatus.onTime,
    TeamState.late => MemberDayStatus.late,
    TeamState.leave || TeamState.trip => MemberDayStatus.leave,
    TeamState.absent => MemberDayStatus.absent,
    TeamState.none => null,
  };
  if (status == null) return null;
  final lateMin = (minutesOf(m.checkIn) ?? 0) - (minutesOf(shiftStart) ?? 0);
  return ModelMemberDay(
    date: day,
    status: status,
    checkIn: (m.checkIn ?? '').isEmpty ? null : m.checkIn,
    checkOut: (m.checkOut ?? '').isEmpty ? null : m.checkOut,
    location: (m.city ?? '').isEmpty ? null : m.city,
    lateMinutes: status == MemberDayStatus.late && lateMin > 0 ? lateMin : 0,
  );
}

/// Kehadiran bulan [month] untuk [m]; bulan dari [day] dihitung sampai [day] dan memakai jam asli hari itu.
Future<ModelMemberMonth> loadMemberMonth(ModelTeamMember m, DateTime day, DateTime month) async {
  final current = month.year == day.year && month.month == day.month;
  final data = await MemberStatusApi.instance.month(m.nik ?? '', month, until: current ? day : null);
  return current ? data.withDay(day, memberDayFromTeam(m, day, data.shiftStart)) : data;
}

/// Bulan yang bisa dilihat leader (canvas): bulan dari [day] dan tiga bulan sebelumnya, terbaru dulu.
List<DateTime> memberMonths(DateTime day) => [for (var i = 0; i < 4; i++) DateTime(day.year, day.month - i)];

/// Status anggota tim (canvas MemberStatus): hanya angka yang dibutuhkan leader, bukan Face Card.
/// Status hari ini (jam masuk/keluar, lokasi) asli dari /team_activity; kalender kehadiran, jam kerja, cuti, dan klaim
/// masih data contoh dari [MemberStatusApi] sampai API-nya ada.
class ScreenMemberStatus extends StatefulWidget {
  const ScreenMemberStatus({super.key, required this.member, required this.day});

  final ModelTeamMember member;
  final DateTime day;

  @override
  State<ScreenMemberStatus> createState() => _ScreenMemberStatusState();
}

class _ScreenMemberStatusState extends State<ScreenMemberStatus> {
  ModelMemberSummary? _summary;
  ModelMemberMonth? _attendance;
  String? _summaryError;
  String? _attendanceError;
  late DateTime _month = DateTime(widget.day.year, widget.day.month);

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() => Future.wait([_loadSummary(), _loadMonth(_month)]);

  Future<void> _loadSummary() async {
    setState(() => _summaryError = null);
    try {
      final s = await MemberStatusApi.instance.summary(widget.member.nik ?? '', widget.day);
      if (mounted) setState(() => _summary = s);
    } on MemberApiException catch (e) {
      if (mounted) setState(() => _summaryError = e.message);
    }
  }

  Future<void> _loadMonth(DateTime month) async {
    setState(() {
      _month = month;
      _attendance = null;
      _attendanceError = null;
    });
    try {
      final a = await loadMemberMonth(widget.member, widget.day, month);
      if (mounted && _month == month) setState(() => _attendance = a);
    } on MemberApiException catch (e) {
      if (mounted && _month == month) setState(() => _attendanceError = e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final m = widget.member;
    final st = m.state;
    final s = _summary;
    final checkedIn = st == TeamState.present || st == TeamState.late;
    // Jam kerja dari data kehadiran (contoh) sampai ada dari API.
    final shiftStart = _attendance?.shiftStart ?? '08:00';
    final shiftEnd = _attendance?.shiftEnd ?? '17:00';
    final lateMin = memberDayFromTeam(m, widget.day, shiftStart)?.lateMinutes ?? 0;
    final months = memberMonths(widget.day);
    return EssScaffold(
      onRefresh: _load,
      header: EssHeader(
        bright: true,
        topCenter: Text('Team member'.tr, style: AppText.label.copyWith(color: appOnDarkFaint)),
        titleWidget: Row(children: [
          EssAvatar(initials: EssAvatar.initialsOf(m.name), size: 48, onDark: true),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(m.name ?? '-', style: AppText.display.copyWith(fontSize: 22.sp, fontWeight: FontWeight.w400, letterSpacing: 0, height: 1.3)),
              Text([m.position, m.department].whereType<String>().where((x) => x.isNotEmpty).join(' · '), style: AppText.caption.copyWith(color: appOnDarkFaint)),
            ]),
          ),
          SizedBox(width: 8.sp),
          EssBadge(label: st.label, color: st.color, background: st.background),
        ]),
        bottom: EssHeaderStatRow(stats: [
          EssHeaderStat(
            'Check in'.tr,
            checkedIn ? (m.checkIn ?? '–') : '–',
            valueSize: 18,
            note: switch (st) { TeamState.late => lateMin > 0 ? '@lateMin min late'.trWith({'lateMin': '$lateMin'}) : 'Late'.tr, TeamState.present => 'On time'.tr, _ => null },
            noteColor: st == TeamState.late ? appWarningBorder : appOnDarkFaint,
          ),
          EssHeaderStat('Check out'.tr, (m.checkOut ?? '').isEmpty ? '–' : m.checkOut!, valueSize: 18, note: 'shift ends @shiftEnd'.trWith({'shiftEnd': shiftEnd})),
          EssHeaderStat(
            st == TeamState.leave || st == TeamState.trip ? 'Today'.tr : 'Location'.tr,
            switch (st) {
              TeamState.leave => 'On leave'.tr,
              TeamState.trip => (m.city ?? '').isEmpty ? 'Business Trip'.tr : 'Trip · @city'.trWith({'city': '${m.city}'}),
              TeamState.absent => 'Absent'.tr,
              TeamState.none => 'Day off'.tr,
              _ => (m.city ?? '').isEmpty ? '–' : m.city!,
            },
            maxLines: 2,
            note: '@value · @shiftStart shift'.trWith({'value': DateFormat('EEE d MMM').format(widget.day), 'shiftStart': shiftStart}),
          ),
        ]),
      ),
      children: [
        _AttendanceCard(
          month: _month,
          data: _attendance,
          error: _attendanceError,
          onRetry: () => _loadMonth(_month),
          canPrev: _month.isAfter(months.last),
          canNext: _month.isBefore(months.first),
          onMonthChanged: _loadMonth,
          onDetails: () => Get.to(() => ScreenMemberAttendance(member: m, day: widget.day, month: _month)),
        ),
        if (_summaryError != null)
          ErrorView(title: "Couldn't load leave and claims".tr, message: _summaryError!, onRetry: _loadSummary)
        else if (s == null)
          const LoadingView(count: 2, itemHeight: 110)
        else ...[
          EssProgressCard(
            icon: Icons.event_available_outlined,
            title: 'Annual leave available'.tr,
            subtitle: 'Period Jan – Dec @year'.trWith({'year': '${widget.day.year}'}),
            value: '${s.leaveLeft}',
            valueSuffix: ' / @leaveQuota days'.trWith({'leaveQuota': '${s.leaveQuota}'}),
            progress: s.leaveQuota == 0 ? 0 : s.leaveLeft / s.leaveQuota,
            color: appChartLeave,
            figures: [
              ('Taken'.tr, _days(s.leaveTaken), appInk),
              ('Pending'.tr, '${s.leavePending}', appInk),
              ('Next'.tr, s.nextLeave == null ? 'None planned'.tr : DateFormat('d MMM').format(s.nextLeave!), appInk),
            ],
          ),
          EssProgressCard(
            icon: Icons.medical_services_outlined,
            title: 'Medical claims'.tr,
            subtitle: '@year limit @value'.trWith({'year': '${widget.day.year}', 'value': Format.rupiah(s.medicalLimit)}),
            badge: s.medicalPending > 0 ? '@value pending'.trWith({'value': '${s.medicalPending}'}) : null,
            progress: s.medicalLimit == 0 ? 0 : s.medicalUsed / s.medicalLimit,
            color: appPurple,
            figures: [
              ('Used'.tr, 'Rp @value'.trWith({'value': Format.rupiahShort(s.medicalUsed)}), appInk),
              ('Remaining'.tr, 'Rp @value'.trWith({'value': Format.rupiahShort(s.medicalLimit - s.medicalUsed)}), appInk),
              ('Claims'.tr, '@medicalClaims this year'.trWith({'medicalClaims': '${s.medicalClaims}'}), appInk),
            ],
          ),
        ],
        SizedBox(height: 16.sp),
      ],
    );
  }
}

String _days(int n) => n == 1 ? '1 day'.tr : '@days days'.trWith({'days': '$n'});

/// Kotak Attendance rate (canvas MemberStatus): pilih bulan, persentase, angka, kalender bertitik, Details.
class _AttendanceCard extends StatelessWidget {
  const _AttendanceCard({
    required this.month,
    required this.data,
    this.error,
    this.onRetry,
    required this.canPrev,
    required this.canNext,
    required this.onMonthChanged,
    required this.onDetails,
  });

  final DateTime month;
  final ModelMemberMonth? data;
  final String? error;
  final VoidCallback? onRetry;
  final bool canPrev;
  final bool canNext;
  final ValueChanged<DateTime> onMonthChanged;
  final VoidCallback onDetails;

  @override
  Widget build(BuildContext context) {
    final a = data;
    final divider = Container(height: 1, color: appSurfaceMuted);
    Widget arrow(int delta, bool enabled) => IconButton(
          tooltip: delta < 0 ? 'Previous month'.tr : 'Next month'.tr,
          onPressed: enabled ? () => onMonthChanged(DateTime(month.year, month.month + delta)) : null,
          icon: Icon(delta < 0 ? Icons.chevron_left_rounded : Icons.chevron_right_rounded, size: 20.sp, color: enabled ? appInk : appLineStrong),
        );
    return EssCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Attendance rate'.tr, style: AppText.bodyStrong),
              Text('Pick a month to see its rate'.tr, style: AppText.caption),
            ]),
          ),
          Transform.translate(
            offset: Offset(10.sp, 0),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              arrow(-1, canPrev),
              SizedBox(
                width: 104.sp,
                child: Text(DateFormat('MMMM y').format(month), textAlign: TextAlign.center, style: AppText.bodyStrong.copyWith(fontWeight: FontWeight.w600)),
              ),
              arrow(1, canNext),
            ]),
          ),
        ]),
        SizedBox(height: 8.sp),
        if (error != null)
          ErrorView(title: "Couldn't load attendance".tr, message: error!, onRetry: onRetry)
        else if (a == null)
          const LoadingView(count: 1, itemHeight: 260)
        else ...[
          Text('${(a.rate * 100).round()}%', style: AppText.display.copyWith(fontWeight: FontWeight.w400, height: 1, color: appInk)),
          SizedBox(height: 2.sp),
          Text('Attended @attended of @workingDays working days@value'.trWith({'attended': '${a.attended}', 'workingDays': '${a.workingDays}', 'value': a.until != null ? ' so far'.tr : ''}), style: AppText.caption),
          SizedBox(height: 12.sp),
          ClipRRect(
            borderRadius: BorderRadius.circular(radiusPill),
            child: LinearProgressIndicator(value: a.rate, minHeight: 8.sp, color: appBlue, backgroundColor: appLine),
          ),
          SizedBox(height: 12.sp),
          EssFigureRow(figures: [
            ('On time'.tr, _days(a.onTime), appSuccess),
            ('Late'.tr, _days(a.late), appWarning),
            ('Leave/trip'.tr, _days(a.leave), appBlue),
            ('Absent'.tr, _days(a.absent), appDanger),
          ]),
          SizedBox(height: 12.sp),
          divider,
          SizedBox(height: 10.sp),
          EssStatusCalendar(
            month: month,
            today: a.until,
            marks: {for (final d in a.days) d.date: EssDayMark(d.status.dot, outlined: d.status == MemberDayStatus.holiday, label: d.status.label.toLowerCase())},
          ),
          SizedBox(height: 10.sp),
          divider,
          SizedBox(height: 10.sp),
          Wrap(spacing: 14.sp, runSpacing: 6.sp, children: [
            for (final s in MemberDayStatus.values) EssLegend(color: s.dot, label: s.label, dot: true, outlined: s == MemberDayStatus.holiday),
          ]),
          SizedBox(height: 8.sp),
          InkWell(
            onTap: onDetails,
            borderRadius: BorderRadius.circular(8.sp),
            child: Padding(
              padding: EdgeInsets.symmetric(vertical: 4.sp),
              child: Row(children: [
                Expanded(child: Text(a.avgCheckIn == null ? 'No check-ins yet'.tr : 'Avg check-in @avgCheckIn'.trWith({'avgCheckIn': '${a.avgCheckIn}'}), style: AppText.label.copyWith(fontWeight: FontWeight.w500, color: appBlue))),
                Text('Details'.tr, style: AppText.label.copyWith(fontWeight: FontWeight.w500, color: appBlue)),
                Icon(Icons.chevron_right_rounded, size: 18.sp, color: appBlue),
              ]),
            ),
          ),
        ],
      ]),
    );
  }
}
