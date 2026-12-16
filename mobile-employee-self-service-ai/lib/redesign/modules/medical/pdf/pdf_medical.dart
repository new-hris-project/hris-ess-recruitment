// Formulir klaim pengobatan untuk HR, tata letak sama dengan frmMemoPreview (laporan HR):
// No. Klaim di kanan atas, data karyawan dua kolom, Informasi Pengobatan, Lampiran, Notes, tanda tangan.
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'dart:typed_data';

import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/helper/format.dart';
import 'package:mobile_employee_self_service/redesign/helper/session.dart';
import 'package:mobile_employee_self_service/redesign/modules/medical/model/model_medical.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;

class PDFMedical {
  static const double _small = 8.5;
  static const double _body = 10;
  static final _amount = NumberFormat('#,##0', 'en_US');

  /// "2026-01-06 10:00:00" → "06/01/2026"; kosong → "".
  static String _date(String? v) {
    final d = Format.parse(v);
    return d == null ? '' : DateFormat('dd/MM/yyyy').format(d);
  }

  static String _money(num? v) => v == null ? '' : _amount.format(v);

  /// Baris "Label : Nilai" dengan lebar label tetap.
  pw.Widget _row(String label, String value, {double labelWidth = 105}) {
    return pw.Padding(
      padding: const pw.EdgeInsets.only(bottom: 5),
      child: pw.Row(crossAxisAlignment: pw.CrossAxisAlignment.start, children: [
        pw.SizedBox(width: labelWidth, child: pw.Text(label, style: const pw.TextStyle(fontSize: _small))),
        pw.SizedBox(width: 18, child: pw.Text(':', style: const pw.TextStyle(fontSize: _small))),
        pw.Expanded(child: pw.Text(value, style: const pw.TextStyle(fontSize: _small))),
      ]),
    );
  }

  pw.Widget _heading(String text, {double size = _small}) => pw.Padding(
        padding: const pw.EdgeInsets.only(bottom: 6),
        child: pw.Text(text, style: pw.TextStyle(fontSize: size, fontWeight: pw.FontWeight.bold, decoration: pw.TextDecoration.underline)),
      );

  pw.Widget _checkbox(String label) => pw.Padding(
        padding: const pw.EdgeInsets.only(left: 10, bottom: 4),
        child: pw.Row(children: [
          pw.Container(width: 11, height: 11, decoration: pw.BoxDecoration(border: pw.Border.all(width: 1))),
          pw.SizedBox(width: 3),
          pw.Text(label, style: const pw.TextStyle(fontSize: _small)),
        ]),
      );

  Future<Uint8List> medicalCustomPDF(ModelMedicalClaim data) async {
    final pdf = pw.Document();
    final name = Session.user?.nama ?? '';
    // Jumlah Tagihan = total kuitansi; Pengganti = yang dibayar (setelah plafon / penyesuaian HR).
    final billed = data.detail.isEmpty ? data.klaimTotal : data.billedAmount;

    pdf.addPage(
      pw.Page(
        pageFormat: PdfPageFormat.a4,
        margin: const pw.EdgeInsets.fromLTRB(36, 40, 36, 40),
        build: (context) => pw.Column(
          crossAxisAlignment: pw.CrossAxisAlignment.start,
          children: [
            pw.Align(alignment: pw.Alignment.centerRight, child: pw.Text('No. Klaim: @value'.trWith({'value': data.id ?? '-'}), style: const pw.TextStyle(fontSize: _body))),
            pw.SizedBox(height: 22),
            pw.Center(child: pw.Text('FORMULIR KLAIM PENGOBATAN KARYAWAN'.tr, style: const pw.TextStyle(fontSize: 16, fontWeight: pw.FontWeight.bold))),
            pw.SizedBox(height: 34),
            pw.Row(crossAxisAlignment: pw.CrossAxisAlignment.start, children: [
              pw.Expanded(
                child: pw.Column(children: [
                  _row('NIK', Session.user?.nik ?? ''),
                  _row('Nama Karyawan'.tr, name),
                  _row('PT', data.namaPerusahaan ?? ''),
                  _row('Tgl Klaim'.tr, _date(data.createdAt)),
                ]),
              ),
              pw.SizedBox(width: 12),
              pw.Expanded(
                child: pw.Column(children: [
                  _row('Golongan'.tr, data.tingkatJabatan ?? ''),
                  _row('Jabatan'.tr, data.namaJabatan ?? ''),
                  _row('Nama Pasien'.tr, data.namaPasien ?? name),
                  _row('Hubungan Pasien'.tr, data.hubunganKeluarga ?? ''),
                ]),
              ),
            ]),
            pw.SizedBox(height: 14),
            _heading('Informasi Pengobatan'.tr),
            _row('Tgl Pengobatan'.tr, _date(data.tglDokumen), labelWidth: 210),
            _row('Jenis Pengobatan'.tr, (data.medicalType ?? '').toUpperCase(), labelWidth: 210),
            if ((data.diagnosa ?? '').trim().isNotEmpty) _row('Diagnosa'.tr, data.diagnosa!, labelWidth: 210),
            _row('Jumlah Tagihan'.tr, _money(billed), labelWidth: 210),
            _row('Pengganti Sesuai Ketentuan'.tr, _money(data.paidAmount), labelWidth: 210),
            pw.SizedBox(height: 14),
            _heading('Lampiran'.tr),
            _checkbox('Kwitansi Asli'.tr),
            _checkbox('Surat Pengantar Dokter'.tr),
            _checkbox('Hasil Lab'.tr),
            _checkbox('Copy Resep'.tr),
            pw.SizedBox(height: 14),
            pw.Text('Generate Automatically by system'.tr, style: const pw.TextStyle(fontSize: _small, fontWeight: pw.FontWeight.bold, fontStyle: pw.FontStyle.italic)),
            pw.SizedBox(height: 22),
            _heading('Notes:'.tr, size: _body + 1),
            pw.Text(
              ('Dengan ini saya menyatakan dengan sesungguhnya bahwa semua informasi yang disampaikan dalam Form serta lampiran ini '
              'adalah benar dan saya memahami bahwa Form pengajuan ini baru dapat di-proses pembayarannya oleh HR setelah atasan '
              'langsung saya menyetujui Pengajuan ini melalui sistem ESS.').tr,
              textAlign: pw.TextAlign.justify,
              style: const pw.TextStyle(fontSize: _body),
            ),
            pw.SizedBox(height: 50),
            pw.Row(crossAxisAlignment: pw.CrossAxisAlignment.start, children: [
              pw.Expanded(
                flex: 3,
                child: pw.Column(crossAxisAlignment: pw.CrossAxisAlignment.start, children: [
                  pw.Text('Dibuat Oleh'.tr, style: const pw.TextStyle(fontSize: _body)),
                  pw.SizedBox(height: 70),
                  pw.Text(name, style: const pw.TextStyle(fontSize: _body)),
                ]),
              ),
              pw.Expanded(
                flex: 2,
                child: pw.Column(crossAxisAlignment: pw.CrossAxisAlignment.start, children: [
                  pw.Text('Diverifikasi Oleh'.tr, style: const pw.TextStyle(fontSize: _body)),
                  pw.SizedBox(height: 70),
                  pw.Padding(padding: const pw.EdgeInsets.only(left: 40), child: pw.Text('HRD', style: const pw.TextStyle(fontSize: _body))),
                ]),
              ),
            ]),
          ],
        ),
      ),
    );

    return pdf.save();
  }
}
