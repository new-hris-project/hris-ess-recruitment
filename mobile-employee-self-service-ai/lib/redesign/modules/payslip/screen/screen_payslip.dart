import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/payslip/services/service_payslip.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';
import 'package:printing/printing.dart';

/// Bulan-bulan satu tahun. Server tidak punya daftar slip: tiap bulan dicek saat dibuka (GET /payslip_gaji).
class ControllerPayslip extends GetxController {
  /// Tahun yang bisa dipilih: tahun ini dan 4 tahun sebelumnya.
  final years = [for (var i = 0; i < 5; i++) DateTime.now().year - i];
  final year = DateTime.now().year.obs;

  /// Bulan terbaru dulu; tahun ini sampai bulan berjalan.
  List<int> get months {
    final now = DateTime.now();
    final last = year.value == now.year ? now.month : 12;
    return [for (var m = last; m >= 1; m--) m];
  }
}

String _monthYear(int year, int month) => DateFormat('MMMM y').format(DateTime(year, month));

/// Payslip (canvas Payslip): pilih tahun lalu bulan.
class ScreenPayslip extends StatelessWidget {
  ScreenPayslip({super.key});

  final c = findOrPutController(() => ControllerPayslip());

  Future<void> _pickYear() async {
    final y = await EssBottomSheet.show<int>(
      title: 'Year'.tr,
      child: Column(children: [
        for (final y in c.years) EssActionRow(icon: y == c.year.value ? Icons.check_rounded : Icons.calendar_today_outlined, label: '$y', onTap: () => Get.back(result: y)),
      ]),
    );
    if (y != null) c.year.value = y;
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() => EssScaffold(
          header: EssHeader(
            eyebrow: 'Employee docs'.tr,
            title: 'Payslip'.tr,
            subtitle: 'Your monthly payslip'.tr,
            actions: [EssHeaderPill(label: '${c.year.value}', dropdown: true, onTap: _pickYear)],
          ),
          children: [
            EssSectionLabel('${c.year.value}'),
            for (final m in c.months) _MonthRow(year: c.year.value, month: m),
            EssInfoNote('Only payslips that payroll has posted can be opened.'.tr),
          ],
        ));
  }
}

class _PdfIcon extends StatelessWidget {
  const _PdfIcon();

  static const double size = 36;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size.sp,
      height: size.sp,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: appDangerSoft, borderRadius: BorderRadius.circular((size * 0.28).sp)),
      child: Text('PDF', style: AppText.badge.copyWith(fontSize: (size * 0.28).sp, fontWeight: FontWeight.w700, color: appDanger)),
    );
  }
}

class _MonthRow extends StatelessWidget {
  const _MonthRow({required this.year, required this.month});

  final int year;
  final int month;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () => Get.to(() => ScreenPayslipDetail(year: year, month: month)),
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 12.sp),
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
        child: Row(children: [
          const _PdfIcon(),
          SizedBox(width: 12.sp),
          Expanded(child: Text('Payslip @period'.trWith({'period': _monthYear(year, month)}), style: AppText.bodyStrong)),
          Icon(Icons.chevron_right_rounded, color: appTextFaint, size: 18.sp),
        ]),
      ),
    );
  }
}

/// Slip gaji satu bulan (canvas PayslipDetail): total dan rincian dari GET /payslip_gaji, PDF dari GET /payslip_gaji_pdf.
class ScreenPayslipDetail extends StatefulWidget {
  const ScreenPayslipDetail({super.key, required this.year, required this.month});

  /// Bulan yang dipilih user.
  final int year;
  final int month;

  @override
  State<ScreenPayslipDetail> createState() => _ScreenPayslipDetailState();
}

class _ScreenPayslipDetailState extends State<ScreenPayslipDetail> {
  final _service = ServicePayslip();
  bool _loading = true;
  PayslipResult? _result;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    final result = await _service.get(widget.year, widget.month);
    if (!mounted) return;
    setState(() {
      _result = result;
      _loading = false;
    });
  }

  /// Minta password login (dicek di HP, server tidak meminta password), lalu ambil PDF-nya. Null kalau user batal.
  Future<Uint8List?> _unlock(ModelPayslip p, String action) async {
    Uint8List? bytes;
    final ok = await PasswordDialog.show(
      title: 'Enter your password'.tr,
      message: 'Your payslip is protected. Type the password you use to sign in to @action @value.'.trWith({'action': action.tr, 'value': _monthYear(p.year, p.month)}),
      confirmText: action == 'download' ? 'Download'.tr : 'Continue'.tr,
      onSubmit: (password) async {
        if (!await Session.passwordMatches(password)) return 'Wrong password. Use the password you sign in with.'.tr;
        try {
          // Bulan dari `periode`, bukan bulan yang dipilih: kalau bulan itu belum diposting, server memakai bulan sebelumnya.
          bytes = await _service.pdf(p.year, p.month);
          return null;
        } on PayslipException catch (e) {
          return e.message;
        }
      },
    );
    return ok ? bytes : null;
  }

  String _fileName(ModelPayslip p) => 'payslip-${p.year}-${p.month.toString().padLeft(2, '0')}.pdf';

  Future<void> _download(ModelPayslip p) async {
    final bytes = await _unlock(p, 'download');
    if (bytes == null) return;
    await FileService.saveAndOpenPdf(bytes, _fileName(p));
    CustomToast.success('Payslip downloaded'.tr);
  }

  Future<void> _share(ModelPayslip p) async {
    final bytes = await _unlock(p, 'share');
    if (bytes == null) return;
    await Printing.sharePdf(bytes: bytes, filename: _fileName(p));
  }

  @override
  Widget build(BuildContext context) {
    final p = _result?.payslip;
    return EssScaffold(
      onRefresh: _load,
      header: EssHeader(
        eyebrow: 'Payslip'.tr,
        title: _monthYear(widget.year, widget.month),
        subtitle: p?.postedAt == null ? null : 'Posted @value'.trWith({'value': DateFormat('d MMM y').format(p!.postedAt!)}),
      ),
      bottomBar: p == null
          ? null
          : EssBottomBar(children: [
              Row(children: [
                Expanded(child: EssButton(label: 'Share'.tr, variant: EssButtonVariant.secondary, onPressed: () => _share(p))),
                SizedBox(width: 8.sp),
                Expanded(flex: 2, child: EssButton(label: 'Download PDF'.tr, onPressed: () => _download(p))),
              ]),
            ]),
      children: [
        if (_loading)
          const LoadingView(count: 3, itemHeight: 72)
        else if (p != null)
          ..._details(p)
        else if (_result?.notFound == true)
          EmptyView(title: 'No payslip for this month'.tr, message: _result!.message, icon: Icons.receipt_long_outlined)
        else
          ErrorView(message: _result?.message ?? '', onRetry: _load),
      ],
    );
  }

  List<Widget> _details(ModelPayslip p) {
    final shifted = p.year != widget.year || p.month != widget.month;
    return [
      if (shifted)
        EssInfoNote(
          '@requested isn\'t posted yet. This is the payslip for @shown.'.trWith({'requested': _monthYear(widget.year, widget.month), 'shown': _monthYear(p.year, p.month)}),
          top: 0,
          bottom: 10.sp,
        ),
      EssCard(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Take-home pay'.tr, style: AppText.caption),
          SizedBox(height: 4.sp),
          Text(Format.rupiah(p.takeHomePay), style: AppText.title),
          SizedBox(height: 10.sp),
          _AmountRow('Total earnings'.tr, p.totalIncome),
          _AmountRow('Total deductions'.tr, p.totalDeduction),
        ]),
      ),
      if (p.rapel > 0) EssInfoNote('Includes back pay for @count months.'.trWith({'count': '${p.rapel}'}), top: 0, bottom: 10.sp),
      EssSectionLabel('Earnings'.tr),
      _lines(p.income, 'No earnings this month'.tr),
      EssSectionLabel('Deductions'.tr),
      _lines(p.deduction, 'No deductions this month'.tr),
    ];
  }

  /// Rincian dalam card; kosong = satu kalimat, bukan card kosong.
  Widget _lines(List<ModelPayslipLine> lines, String empty) {
    if (lines.isEmpty) return Text(empty, style: AppText.label);
    return EssCard(child: Column(children: [for (final l in lines) _AmountRow(l.name, l.amount)]));
  }
}

class _AmountRow extends StatelessWidget {
  const _AmountRow(this.label, this.amount);

  final String label;
  final num amount;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.symmetric(vertical: 3.sp),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Expanded(child: Text(label, style: AppText.label)),
        SizedBox(width: 8.sp),
        Text(Format.rupiah(amount), style: AppText.label.copyWith(color: appInk)),
      ]),
    );
  }
}
