import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/controller/controller_home.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/model/model_dashboard.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// Dashboard saldo cuti (dari Home "Annual leave available" atau tombol di menu Leave): angka saldo di header, plafon aktif,
/// plafon yang sudah hangus 3 tahun terakhir, dan pinjam cuti per periode. Tanpa riwayat pengajuan.
class ScreenLeaveDashboard extends StatelessWidget {
  ScreenLeaveDashboard({super.key});

  final home = findOrPutController(() => ControllerHome());

  static String _days(int n) => n == 1 ? '1 day'.tr : '@days days'.trWith({'days': '$n'});

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final leave = home.dashboard.value?.leave;
      final active = leave?.balancePeriods.where((p) => !p.isExpired).toList() ?? [];
      final expired = leave?.balancePeriods.where((p) => p.isExpired).toList().reversed.toList() ?? [];

      return EssScaffold(
        onRefresh: home.getDashboard,
        header: EssHeader(
          eyebrow: 'Leave'.tr,
          title: 'Leave dashboard'.tr,
          subtitle: leave == null ? null : 'Annual leave · @available of @amount days available'.trWith({'available': '${leave.available}', 'amount': '${leave.amount}'}),
          bottom: leave == null
              ? null
              : EssHeaderStatRow(stats: [
                  EssHeaderStat('Total'.tr, '${leave.amount}', valueSize: 15),
                  EssHeaderStat('Used'.tr, '${leave.used}', valueSize: 15),
                  EssHeaderStat('Pending', '${leave.pending}', valueSize: 15),
                  EssHeaderStat('Available'.tr, '${leave.available}', valueSize: 15),
                  EssHeaderStat('Debt'.tr, '${leave.borrowed}', valueSize: 15),
                ]),
        ),
        children: [
          if (leave == null && home.isLoading.value)
            const LoadingView(count: 2, itemHeight: 150)
          else if (leave == null)
            ErrorView(title: "Couldn't load your leave balance".tr, onRetry: home.getDashboard)
          else ...[
            if (leave.borrowed > 0)
              EssInfoNote(
                "@value borrowed from next year's leave. You can borrow @value2 more.".trWith({'value': _days(leave.borrowed), 'value2': _days(leave.borrowLeft)}),
                icon: Icons.event_repeat_outlined,
              ),
            if (leave.pending > active.fold<int>(0, (a, p) => a + p.pending))
              EssInfoNote(
                'Pending includes @value borrowed from next year, so it is more than the pending days in the periods below.'
                    .trWith({'value': _days(leave.pending - active.fold<int>(0, (a, p) => a + p.pending))}),
                icon: Icons.hourglass_empty_rounded,
              ),
            if (active.isEmpty && expired.isEmpty)
              EmptyView(title: 'No leave balance yet'.tr, message: 'Your leave balance appears here once HR issues it.'.tr, icon: Icons.event_available_outlined),
            if (active.isNotEmpty) ...[
              EssSectionLabel('Balance by period'.tr, caps: true),
              for (final p in active) _PeriodCard(period: p),
            ],
            if (expired.isNotEmpty) ...[
              EssSectionLabel('Expired · last 3 years'.tr, caps: true),
              for (final p in expired) _PeriodCard(period: p),
            ],
          ],
          SizedBox(height: 24.sp),
        ],
      );
    });
  }
}

/// Satu plafon cuti (canvas MemberStatus: kartu angka dengan bar). Aktif: sisa / jatah. Hangus: badge Expired, bar kosong
/// karena sisanya tidak bisa dipakai. Pinjam cuti per periode di deret angka (Borrowed / Deducted, hanya kalau ada).
class _PeriodCard extends StatelessWidget {
  const _PeriodCard({required this.period});

  final DashboardLeavePeriod period;

  @override
  Widget build(BuildContext context) {
    final p = period;
    final exp = p.expDate == null ? null : DateFormat('d MMM y').format(p.expDate!);
    return EssProgressCard(
      icon: p.isExpired ? Icons.history_rounded : Icons.event_available_outlined,
      title: p.date == null ? 'Annual leave'.tr : 'Leave @year'.trWith({'year': '${p.date!.year}'}),
      subtitle: exp == null
          ? '@amount days'.trWith({'amount': '${p.amount}'})
          : (p.isExpired ? '@amount days · expired @date' : '@amount days · until @date').trWith({'amount': '${p.amount}', 'date': exp}),
      value: p.isExpired ? null : '${p.remainder}',
      valueSuffix: p.isExpired ? null : ' / @amount days'.trWith({'amount': '${p.amount}'}),
      badge: p.isExpired ? 'Expired'.tr : null,
      progress: p.isExpired || p.amount == 0 ? 0 : p.remainder / p.amount,
      color: appChartLeave,
      figures: [
        ('Used'.tr, '${p.used}', appInk),
        ('Pending', '${p.pending}', appInk),
        if (p.isExpired) ('Not used'.tr, '${p.remainder}', appInk),
        if (p.borrowed > 0) ('Borrowed'.tr, '${p.borrowed}', appInk),
        if (p.loanAmount > 0) ('Deducted'.tr, '${p.loanAmount}', appInk),
      ],
    );
  }
}
