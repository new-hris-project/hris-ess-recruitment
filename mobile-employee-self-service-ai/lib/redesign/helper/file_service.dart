import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:get/get.dart';
import 'package:open_file/open_file.dart';
import 'package:path_provider/path_provider.dart';
import 'package:printing/printing.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/ess_button.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/toast.dart';
import 'package:mobile_employee_self_service/redesign/utils/custom_loading_dialog.dart';

/// Ambil dan buka lampiran dari server. Disalin dari lib/global_service/global_service.dart
/// dan previewFileImageAndPdf di controller lama (leave, medical, hotel).
class FileService {
  FileService._();

  /// GET /getFile?file_path=... → isi file (base64 di respons).
  static Future<Uint8List?> getFile(String filePath) async {
    try {
      final responseApi = await ClientApi().dio.get('/getFile', queryParameters: {'file_path': filePath}, options: Options(contentType: 'application/json'));
      final result = json.decode(responseApi.data);
      if (result['success'] == true) return base64Decode(result['data']);
      return null;
    } on DioException catch (_) {
      return null;
    }
  }

  /// Foto base64 yang tersimpan di HP (foto inspeksi, progres IDP/Talent).
  static void openBase64(List<String> images, {int index = 0}) {
    try {
      Get.to(() => ScreenAttachmentPreview(bytes: base64Decode(images[index]), fileName: 'photo_${index + 1}.jpg', label: 'Photo @value of @imagesCount'.trWith({'value': '${index + 1}', 'imagesCount': '${images.length}'})));
    } catch (_) {
      CustomToast.error("Couldn't open the photo".tr);
    }
  }

  /// Simpan PDF dari memori (payslip) ke folder dokumen aplikasi lalu buka di aplikasi PDF HP. Mengembalikan path file.
  static Future<String> saveAndOpenPdf(Uint8List bytes, String fileName) async {
    final dir = await getApplicationDocumentsDirectory();
    final file = File('${dir.path}/$fileName');
    await file.writeAsBytes(bytes, flush: true);
    await OpenFile.open(file.path);
    return file.path;
  }

  /// PDF buatan app (formulir klaim medical) ditampilkan di layar preview, dengan tombol Share.
  /// [shareable] false: tanpa tombol Share (slip gaji: hanya Preview dan Download, pengguna 10-12-2026).
  static void previewPdf(Uint8List bytes, {required String fileName, String? label, bool shareable = true}) {
    Get.to(() => ScreenPdfPreview(bytes: bytes, fileName: fileName, label: label, shareable: shareable));
  }

  /// Semua lampiran sebuah pengajuan: satu file dibuka seperti [open], lebih dari satu dibuka di galeri yang bisa digeser.
  static Future<void> openAll(List<String> filePaths, {int index = 0}) async {
    if (filePaths.isEmpty) return;
    if (filePaths.length == 1) return open(filePaths.first);
    Get.to(() => ScreenAttachmentGallery(filePaths: filePaths, initialIndex: index));
  }

  /// Gambar dibuka di layar preview (canvas AttachmentPreview), PDF dibuka di aplikasi PDF HP.
  static Future<void> open(String filePath, {int index = 0, int total = 1}) async {
    LoadingDialog.show(message: 'Getting file...'.tr);
    final bytes = await getFile(filePath);
    LoadingDialog.hide();
    if (bytes == null) {
      CustomToast.error('File not found'.tr);
      return;
    }
    final name = filePath.split('/').last;
    final ext = name.split('.').last.toLowerCase();
    if (['jpg', 'jpeg', 'png', 'webp'].contains(ext)) {
      Get.to(() => ScreenAttachmentPreview(bytes: bytes, fileName: name, label: 'File @value of @total'.trWith({'value': '${index + 1}', 'total': '$total'})));
    } else if (ext == 'pdf') {
      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/$name');
      await file.writeAsBytes(bytes, flush: true);
      await OpenFile.open(file.path);
    } else {
      CustomToast.error('This file type is not supported'.tr);
    }
  }
}

/// Preview PDF, gaya sama dengan [ScreenAttachmentPreview]: latar gelap, halaman PDF bisa di-zoom, tombol Share
/// membuka menu share HP (WhatsApp, email, simpan ke Files, print).
class ScreenPdfPreview extends StatelessWidget {
  const ScreenPdfPreview({super.key, required this.bytes, required this.fileName, this.label, this.shareable = true});

  final Uint8List bytes;
  final String fileName;
  final String? label;

  /// False: tanpa tombol Share PDF di bawah.
  final bool shareable;

  Future<void> _share() => Printing.sharePdf(bytes: bytes, filename: fileName);

  @override
  Widget build(BuildContext context) {
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        backgroundColor: appInk,
        body: SafeArea(
          child: Column(
            children: [
              Padding(
                padding: EdgeInsets.symmetric(horizontal: 6.sp, vertical: 6.sp),
                child: Row(children: [
                  IconButton(tooltip: 'Close'.tr, onPressed: () => Get.back(), icon: Icon(Icons.close_rounded, color: appOnDark, size: 22.sp)),
                  Expanded(child: Text(label ?? 'PDF preview'.tr, textAlign: TextAlign.center, style: AppText.bodyStrong.copyWith(color: appOnDark))),
                  SizedBox(width: 48.sp),
                ]),
              ),
              Expanded(
                child: PdfPreview(
                  build: (_) => bytes,
                  useActions: false,
                  canChangePageFormat: false,
                  canChangeOrientation: false,
                  canDebug: false,
                  pdfFileName: fileName,
                  scrollViewDecoration: const BoxDecoration(color: appInk),
                  previewPageMargin: EdgeInsets.symmetric(horizontal: 16.sp, vertical: 8.sp),
                ),
              ),
              if (shareable)
                Padding(
                  padding: EdgeInsets.fromLTRB(16.sp, 8.sp, 16.sp, 16.sp),
                  // Putih (secondary): tombol navy tidak terlihat di latar gelap.
                  child: EssButton(label: 'Share PDF'.tr, icon: Icons.ios_share_rounded, variant: EssButtonVariant.secondary, onPressed: _share),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Beberapa lampiran dari server, gaya sama dengan [ScreenAttachmentPreview]: geser kiri/kanan antar file, "File 2 of 3"
/// di atas. Tiap file diambil saat halamannya dibuka lalu disimpan; gambar bisa di-zoom, PDF tampil sebagai halaman.
class ScreenAttachmentGallery extends StatefulWidget {
  const ScreenAttachmentGallery({super.key, required this.filePaths, this.initialIndex = 0});

  final List<String> filePaths;
  final int initialIndex;

  @override
  State<ScreenAttachmentGallery> createState() => _ScreenAttachmentGalleryState();
}

class _ScreenAttachmentGalleryState extends State<ScreenAttachmentGallery> {
  late final PageController _pages = PageController(initialPage: widget.initialIndex);
  late int _index = widget.initialIndex;
  final _files = <int, Future<Uint8List?>>{};

  Future<Uint8List?> _file(int i) => _files.putIfAbsent(i, () => FileService.getFile(widget.filePaths[i]));

  @override
  void dispose() {
    _pages.dispose();
    super.dispose();
  }

  Widget _page(int i) {
    final name = widget.filePaths[i].split('/').last;
    final isPdf = name.toLowerCase().endsWith('.pdf');
    return FutureBuilder<Uint8List?>(
      future: _file(i),
      builder: (context, snap) {
        if (snap.connectionState != ConnectionState.done) return const Center(child: CircularProgressIndicator(color: appOnDark));
        final bytes = snap.data;
        if (bytes == null) return Center(child: Text('File not found'.tr, style: AppText.body.copyWith(color: appOnDarkFaint)));
        if (isPdf) {
          return PdfPreview(
            build: (_) => bytes,
            useActions: false,
            canChangePageFormat: false,
            canChangeOrientation: false,
            canDebug: false,
            scrollViewDecoration: const BoxDecoration(color: appInk),
          );
        }
        return Padding(
          padding: EdgeInsets.symmetric(horizontal: 16.sp),
          child: InteractiveViewer(
            maxScale: 5,
            child: Center(child: ClipRRect(borderRadius: BorderRadius.circular(8.sp), child: Image.memory(bytes, fit: BoxFit.contain))),
          ),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final total = widget.filePaths.length;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        backgroundColor: appInk,
        body: SafeArea(
          child: Column(children: [
            Padding(
              padding: EdgeInsets.symmetric(horizontal: 6.sp, vertical: 6.sp),
              child: Row(children: [
                IconButton(tooltip: 'Close'.tr, onPressed: () => Get.back(), icon: Icon(Icons.close_rounded, color: appOnDark, size: 22.sp)),
                Expanded(child: Text('File @value of @total'.trWith({'value': '${_index + 1}', 'total': '$total'}), textAlign: TextAlign.center, style: AppText.bodyStrong.copyWith(color: appOnDark))),
                SizedBox(width: 48.sp),
              ]),
            ),
            Expanded(
              child: PageView.builder(
                controller: _pages,
                itemCount: total,
                onPageChanged: (i) => setState(() => _index = i),
                itemBuilder: (_, i) => _page(i),
              ),
            ),
            Padding(
              padding: EdgeInsets.all(16.sp),
              child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                for (var i = 0; i < total; i++)
                  Container(
                    width: 6.sp,
                    height: 6.sp,
                    margin: EdgeInsets.symmetric(horizontal: 3.sp),
                    decoration: BoxDecoration(shape: BoxShape.circle, color: i == _index ? appOnDark : appOnDarkFaint),
                  ),
              ]),
            ),
          ]),
        ),
      ),
    );
  }
}

/// Preview lampiran gambar (canvas AttachmentPreview): latar gelap, cubit atau ketuk dua kali untuk zoom.
class ScreenAttachmentPreview extends StatelessWidget {
  const ScreenAttachmentPreview({super.key, required this.bytes, required this.fileName, this.label});

  final Uint8List bytes;
  final String fileName;
  final String? label;

  @override
  Widget build(BuildContext context) {
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        backgroundColor: appInk,
        body: SafeArea(
          child: Column(
            children: [
              Padding(
                padding: EdgeInsets.symmetric(horizontal: 6.sp, vertical: 6.sp),
                child: Row(children: [
                  IconButton(tooltip: 'Close'.tr, onPressed: () => Get.back(), icon: Icon(Icons.close_rounded, color: appOnDark, size: 22.sp)),
                  Expanded(child: Text(label ?? '', textAlign: TextAlign.center, style: AppText.bodyStrong.copyWith(color: appOnDark))),
                  SizedBox(width: 48.sp),
                ]),
              ),
              Expanded(
                child: Padding(
                  padding: EdgeInsets.symmetric(horizontal: 16.sp),
                  child: InteractiveViewer(
                    maxScale: 5,
                    child: Center(child: ClipRRect(borderRadius: BorderRadius.circular(8.sp), child: Image.memory(bytes, fit: BoxFit.contain))),
                  ),
                ),
              ),
              Padding(
                padding: EdgeInsets.all(16.sp),
                child: Text(fileName, style: AppText.caption.copyWith(color: appOnDarkFaint), textAlign: TextAlign.center),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
