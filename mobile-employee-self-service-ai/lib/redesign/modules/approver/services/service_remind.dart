import 'package:get/get.dart' show Trans;
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';

/// "Remind my superior": POST /approval/remind. Server mengizinkan satu pengingat per pengajuan per hari
/// (hari kalender server). Hanya `cuti`, `izin`, `medical`, `attendance`; Dinas belum didukung backend.
class ServiceRemind {
  static const supported = {'cuti', 'izin', 'medical', 'attendance'};

  /// Pengajuan yang sudah diingatkan (atau dijawab 429) hari ini. Hanya di memori: setelah app dibuka ulang,
  /// ketukan pertama bisa dijawab 429, dan itu keadaan normal.
  static final _done = <String>{};

  static String _key(String type, String id) => '$type:$id:${DateFormat('yyyy-MM-dd').format(DateTime.now())}';

  static bool reminded(String type, String id) => _done.contains(_key(type, id));

  /// Tombol hanya untuk pengajuan sendiri yang masih menunggu atasan dan jenisnya didukung.
  static bool canRemind(String? type, String? id, {required bool waiting}) =>
      waiting && supported.contains((type ?? '').toLowerCase()) && (id ?? '').isNotEmpty;

  /// Kirim pengingat lalu tampilkan toast. [refresh] dipanggil kalau status pengajuan sudah berubah (404 / 409).
  /// Keputusan diambil dari kode HTTP, bukan dari teks pesan.
  static Future<void> remind({required String type, required String id, Future<void> Function()? refresh}) async {
    type = type.toLowerCase();
    LoadingDialog.show(message: 'Reminding your superior...'.tr);
    try {
      final res = await ClientApi().dio.post(
            '/approval/remind',
            data: jsonEncode({'type': type, 'id': id}),
            options: Options(contentType: 'application/json'),
          );
      LoadingDialog.hide();
      _done.add(_key(type, id));
      CustomToast.success(_message(res.data) ?? 'Your superior has been reminded'.tr);
    } on DioException catch (e) {
      LoadingDialog.hide();
      final code = e.response?.statusCode;
      final message = ClientApi.errorMessage(e);
      switch (code) {
        case 429: // Sudah diingatkan hari ini: keadaan normal, bukan error.
          _done.add(_key(type, id));
          CustomToast.show(ToastType.info, message);
        case 409: // Pengajuan sudah tidak menunggu atasan: statusnya berubah.
          CustomToast.show(ToastType.warning, message);
          await refresh?.call();
        case 404:
          CustomToast.error(message);
          await refresh?.call();
        case 422:
        case 502: // Push gagal terkirim: jatah hari ini tidak terpakai, tombol tetap aktif.
          CustomToast.error(message);
        default: // 401 / 403 / 503 / jaringan: sama seperti panggilan lain.
          ClientApi.handleException(e);
      }
    }
  }

  static String? _message(dynamic data) {
    try {
      final m = (data is String ? json.decode(data) : data)['message']?.toString();
      return (m == null || m.isEmpty) ? null : m;
    } catch (_) {
      return null;
    }
  }
}

/// Baris "Remind my superior" untuk sheet aksi. Nonaktif dengan keterangan bila sudah diingatkan hari ini.
class RemindActionRow extends StatelessWidget {
  const RemindActionRow({super.key, required this.type, required this.id, required this.onDone, this.refresh});

  final String type;
  final String id;

  /// Menutup sheet sebelum pengingat dikirim.
  final VoidCallback onDone;
  final Future<void> Function()? refresh;

  @override
  Widget build(BuildContext context) {
    final done = ServiceRemind.reminded(type, id);
    return EssActionRow(
      icon: Icons.notifications_active_outlined,
      label: 'Remind my superior'.tr,
      caption: done ? 'Reminded today'.tr : null,
      showChevron: !done,
      onTap: done
          ? null
          : () {
              onDone();
              ServiceRemind.remind(type: type, id: id, refresh: refresh);
            },
    );
  }
}
