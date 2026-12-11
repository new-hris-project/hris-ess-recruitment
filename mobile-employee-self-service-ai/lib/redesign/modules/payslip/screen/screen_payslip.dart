import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/file_service.dart';
import 'package:mobile_employee_self_service/redesign/modules/payslip/services/service_payslip.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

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

/// Cara membuka slip: dilihat di app (Preview) atau disimpan di HP (Download). Keduanya minta password login.
enum PayslipAction { preview, download }

/// Slip yang sudah diambil: data slip (periode sebenarnya) dan file PDF-nya.
class PayslipFile {
  const PayslipFile(this.payslip, this.bytes);

  final ModelPayslip payslip;
  final Uint8List bytes;

  String get fileName => 'payslip-${payslip.year}-${payslip.month.toString().padLeft(2, '0')}.pdf';

  /// Bulan yang diminta belum diposting, jadi server memberi slip bulan sebelumnya.
  bool shiftedFrom(int year, int month) => payslip.year != year || payslip.month != month;
}

/// Payslip (canvas Payslip): pilih tahun lalu bulan, lalu Preview atau Download (pengguna 10-12-2026: tanpa halaman
/// rincian gaji; keduanya wajib password login).
class ScreenPayslip extends StatelessWidget {
  ScreenPayslip({super.key, ServicePayslip? service}) : _service = service ?? ServicePayslip();

  final c = findOrPutController(() => ControllerPayslip());
  final ServicePayslip _service;

  Future<void> _pickYear() async {
    final y = await EssBottomSheet.show<int>(
      title: 'Year'.tr,
      child: Column(children: [
        for (final y in c.years) EssActionRow(icon: y == c.year.value ? Icons.check_rounded : Icons.calendar_today_outlined, label: '$y', onTap: () => Get.back(result: y)),
      ]),
    );
    if (y != null) c.year.value = y;
  }

  /// Pilihan untuk satu bulan: Preview atau Download.
  Future<void> _choose(int year, int month) async {
    final action = await EssBottomSheet.show<PayslipAction>(
      title: 'Payslip @period'.trWith({'period': _monthYear(year, month)}),
      child: Column(children: [
        EssActionRow(
          icon: Icons.visibility_outlined,
          label: 'Preview payslip'.tr,
          caption: 'Open the PDF here. Your login password is needed.'.tr,
          onTap: () => Get.back(result: PayslipAction.preview),
        ),
        EssActionRow(
          icon: Icons.download_rounded,
          label: 'Download payslip'.tr,
          caption: 'Save the PDF on this phone. Your login password is needed.'.tr,
          onTap: () => Get.back(result: PayslipAction.download),
        ),
      ]),
    );
    if (action != null) await _open(year, month, action);
  }

  /// Minta password login (dicek di HP, sama seperti app rilis), lalu ambil slip dan PDF-nya.
  /// Bulan yang belum diposting ditolak di dialog dengan pesannya, jadi dialog baru tertutup setelah PDF siap.
  Future<void> _open(int year, int month, PayslipAction action) async {
    final period = _monthYear(year, month);
    final download = action == PayslipAction.download;
    PayslipFile? file;
    final ok = await PasswordDialog.show(
      title: 'Enter your password'.tr,
      message: (download
              ? 'Your payslip is protected. Type the password you use to sign in to download the payslip of @value.'
              : 'Your payslip is protected. Type the password you use to sign in to preview the payslip of @value.')
          .trWith({'value': period}),
      confirmText: download ? 'Download'.tr : 'Preview'.tr,
      onSubmit: (password) async {
        if (!await Session.passwordMatches(password)) return 'Wrong password. Use the password you sign in with.'.tr;
        final (got, error) = await fetchPayslipFile(_service, year, month);
        file = got;
        return error;
      },
    );
    final f = file;
    if (!ok || f == null) return;
    final shown = _monthYear(f.payslip.year, f.payslip.month);
    // Bulan yang dipilih belum diposting: server memberi slip bulan sebelumnya. Ditanyakan dulu, karena toast
    // tertutup penampil PDF HP (Download) dan pengguna bisa mengira itu slip bulan yang dipilih.
    if (f.shiftedFrom(year, month)) {
      final go = await ConfirmDialog.show(
        title: '@value isn\'t posted yet'.trWith({'value': period}),
        message: 'The latest posted payslip is @value. Open that one instead?'.trWith({'value': shown}),
        confirmText: download ? 'Download'.tr : 'Preview'.tr,
        cancelText: 'Cancel'.tr,
        icon: Icons.event_busy_outlined,
      );
      if (!go) return;
    }
    if (download) {
      CustomToast.success('Payslip downloaded'.tr);
      await FileService.saveAndOpenPdf(f.bytes, f.fileName);
      return;
    }
    FileService.previewPdf(f.bytes, fileName: f.fileName, label: 'Payslip @period'.trWith({'period': shown}), shareable: false);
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
            for (final m in c.months) _MonthRow(year: c.year.value, month: m, onTap: () => _choose(c.year.value, m)),
            EssInfoNote('Only payslips that payroll has posted can be opened.'.tr),
          ],
        ));
  }
}

/// Slip satu bulan dan PDF-nya, atau pesan untuk dialog password kalau gagal.
/// PDF diminta untuk periode slip yang sebenarnya: kalau bulan itu belum diposting, server memakai bulan sebelumnya.
Future<(PayslipFile?, String?)> fetchPayslipFile(ServicePayslip service, int year, int month) async {
  final result = await service.get(year, month);
  final slip = result.payslip;
  if (slip == null) {
    if (result.notFound) return (null, 'No payslip for @value yet. Only payslips that payroll has posted can be opened.'.trWith({'value': _monthYear(year, month)}));
    return (null, result.message.isEmpty ? "Couldn't load the payslip".tr : result.message);
  }
  try {
    return (PayslipFile(slip, await service.pdf(slip.year, slip.month)), null);
  } on PayslipException catch (e) {
    return (null, e.message);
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
  const _MonthRow({required this.year, required this.month, required this.onTap});

  final int year;
  final int month;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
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
