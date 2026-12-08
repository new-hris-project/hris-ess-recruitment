import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/sop/services/service_sop.dart';
import 'package:mobile_employee_self_service/redesign/translations/tr.dart';

/// Daftar SOP HR / Non HR dari api-ess (GET /sop_hr, GET /sop). User yang punya key SOP (`sop_actions` dari server)
/// juga bisa menambah, mengubah, menghapus dan mengembalikan SOP.
class ControllerSop extends GetxController {
  ControllerSop(SopKind initial) : kind = initial.obs;

  final _service = ServiceSop();
  final Rx<SopKind> kind;
  final isLoading = true.obs;
  final items = <ModelSop>[].obs;

  /// SOP yang sudah dihapus (aktif = 0). Hanya terisi untuk user dengan key edit.
  final deleted = <ModelSop>[].obs;
  final actions = <String>[].obs;

  bool get canCreate => actions.contains('create');
  bool get canEdit => actions.contains('edit');
  bool get canDelete => actions.contains('delete');

  @override
  void onInit() {
    load();
    super.onInit();
  }

  Future<void> load() async {
    isLoading.value = true;
    final result = await _service.list(kind.value);
    items.value = result?.items ?? [];
    actions.value = result?.actions ?? [];
    // Yang sudah dihapus hanya bisa dilihat lewat /sop_manage (key edit); daftar biasa tetap tampil kalau gagal.
    final all = canEdit ? await _service.listAll() : null;
    deleted.value = [for (final s in all ?? const <ModelSop>[]) if (!s.active) s];
    isLoading.value = false;
  }

  void setKind(SopKind k) {
    if (k == kind.value) return;
    kind.value = k;
    load();
  }

  Future<void> open(ModelSop s) async {
    LoadingDialog.show(message: 'Getting file...'.tr);
    final ok = await _service.open(s);
    LoadingDialog.hide();
    if (!ok) CustomToast.error("Couldn't open the SOP file".tr);
  }

  /// Tambah ([sop] null) atau ubah. Mengembalikan hasilnya supaya form bisa menampilkan kesalahan kolom.
  Future<SopResult> save(ModelSop? sop, {required String kode, required String nama, required String fileUrl}) async {
    final r = sop == null
        ? await _service.create(kode: kode, nama: nama, fileUrl: fileUrl)
        : await _service.update(sop.kode!, nama: nama, fileUrl: fileUrl);
    await _after(r, sop == null ? 'SOP added'.tr : 'SOP updated'.tr);
    return r;
  }

  Future<void> remove(ModelSop sop) async {
    final ok = await ConfirmDialog.show(
      title: 'Delete this SOP?'.tr,
      message: 'It is hidden from everyone. You can restore it later.'.tr,
      confirmText: 'Delete'.tr,
      cancelText: 'Keep'.tr,
      type: ConfirmType.danger,
      icon: Icons.delete_outline,
    );
    if (!ok) return;
    LoadingDialog.show(message: 'Deleting...'.tr);
    final r = await _service.delete(sop.kode!);
    LoadingDialog.hide();
    await _after(r, 'SOP deleted'.tr);
  }

  Future<void> restore(ModelSop sop) async {
    LoadingDialog.show(message: 'Restoring...'.tr);
    final r = await _service.update(sop.kode!, active: true);
    LoadingDialog.hide();
    await _after(r, 'SOP restored'.tr);
  }

  /// 200 → toast dan muat ulang. 403 (key dicabut) dan 404 → toast dan muat ulang, supaya tombolnya menyesuaikan.
  /// 400 dan 409 ditangani formnya lewat [SopResult.fieldErrors]; sisanya (mis. 503) cukup toast.
  Future<void> _after(SopResult r, String okMessage) async {
    if (r.ok) {
      CustomToast.success(r.message.isEmpty ? okMessage : r.message);
      // Tanpa await: formnya langsung tertutup, daftarnya menyusul.
      unawaited(load());
      return;
    }
    if ((r.status == 400 && r.fieldErrors.isNotEmpty) || r.status == 409) return;
    CustomToast.error(r.message.isEmpty ? 'Something went wrong'.tr : r.message);
    if (r.status == 403 || r.status == 404) await load();
  }
}

/// Buka daftar SOP; controller baru tiap kali supaya tab yang dipilih sesuai menu.
void openSop(SopKind kind) {
  Get.delete<ControllerSop>(force: true);
  Get.put(ControllerSop(kind));
  Get.to(() => const ScreenSop());
}

/// SOP (canvas SopList).
class ScreenSop extends StatelessWidget {
  const ScreenSop({super.key});

  @override
  Widget build(BuildContext context) {
    final c = Get.find<ControllerSop>();
    return Obx(() {
      final list = c.items;
      final hr = c.kind.value == SopKind.hr;
      return EssScaffold(
        onRefresh: c.load,
        bottomBar: c.canCreate && !c.isLoading.value
            ? EssBottomBar(children: [EssButton(label: 'Add SOP'.tr, icon: Icons.add, onPressed: () => _openForm(c))])
            : null,
        header: EssHeader(
          eyebrow: 'Documents'.tr,
          title: 'Standard procedures'.tr,
          bottom: EssSegmented(
            labels: ['SOP HR'.tr, 'SOP Non HR'],
            selected: hr ? 0 : 1,
            onDark: true,
            onChanged: (i) => c.setKind(i == 0 ? SopKind.hr : SopKind.nonHr),
          ),
        ),
        children: [
          if (c.isLoading.value)
            const LoadingView(count: 4, itemHeight: 56)
          else if (list.isEmpty)
            EmptyView(title: 'No SOP yet'.tr, icon: Icons.menu_book_outlined)
          else ...[
            EssSectionLabel('${hr ? 'SOP HR' : 'SOP Non HR'} · ${list.length}'),
            for (final s in list) _SopRow(s, onTap: () => c.open(s), onMore: c.canEdit || c.canDelete ? () => _actions(c, s) : null),
          ],
          if (!c.isLoading.value && c.deleted.isNotEmpty) ...[
            EssSectionLabel('Deleted · @count'.trWith({'count': '${c.deleted.length}'})),
            for (final s in c.deleted) _SopRow(s, onTap: () => _actions(c, s), onMore: () => _actions(c, s), deleted: true),
          ],
        ],
      );
    });
  }
}

void _actions(ControllerSop c, ModelSop s) {
  EssBottomSheet.show(
    title: 'SOP actions'.tr,
    subtitle: s.kode == null ? s.title : '${s.kode} · ${s.title}',
    child: Column(children: [
      if (s.active)
        EssActionRow(icon: Icons.picture_as_pdf_outlined, label: 'Open file'.tr, onTap: () {
          Get.back();
          c.open(s);
        }),
      if (s.active && c.canEdit)
        EssActionRow(icon: Icons.edit_outlined, label: 'Edit'.tr, onTap: () {
          Get.back();
          _openForm(c, sop: s);
        }),
      if (s.active && c.canDelete)
        EssActionRow(icon: Icons.delete_outline, label: 'Delete'.tr, danger: true, onTap: () {
          Get.back();
          c.remove(s);
        }),
      if (!s.active && c.canEdit)
        EssActionRow(icon: Icons.restore_rounded, label: 'Restore'.tr, onTap: () {
          Get.back();
          c.restore(s);
        }),
    ]),
  );
}

void _openForm(ControllerSop c, {ModelSop? sop}) {
  EssBottomSheet.show(
    title: sop == null ? 'Add SOP'.tr : 'Edit SOP'.tr,
    subtitle: sop == null ? null : '${sop.kode} · ${sop.title}',
    showClose: false,
    child: _SopForm(sop: sop, onSave: (kode, nama, url) => c.save(sop, kode: kode, nama: nama, fileUrl: url)),
  );
}

/// Form tambah / ubah SOP: kode (hanya saat tambah), nama dan link file. Kesalahan 400 / 409 tampil di kolomnya.
class _SopForm extends StatefulWidget {
  const _SopForm({required this.sop, required this.onSave});

  final ModelSop? sop;
  final Future<SopResult> Function(String kode, String nama, String url) onSave;

  @override
  State<_SopForm> createState() => _SopFormState();
}

class _SopFormState extends State<_SopForm> {
  late final _kode = TextEditingController(text: widget.sop?.kode ?? '');
  late final _nama = TextEditingController(text: widget.sop?.title ?? '');
  late final _url = TextEditingController(text: widget.sop?.fileUrl ?? '');
  final _errors = <String, String>{};
  bool _saving = false;

  bool get _isNew => widget.sop == null;

  @override
  void dispose() {
    _kode.dispose();
    _nama.dispose();
    _url.dispose();
    super.dispose();
  }

  void _clear(String field) {
    if (_errors.remove(field) != null) setState(() {});
  }

  Future<void> _submit() async {
    final kode = _kode.text.trim(), nama = _nama.text.trim(), url = _url.text.trim();
    final uri = Uri.tryParse(url);
    final errors = <String, String>{
      if (_isNew && !RegExp(r'^[A-Za-z0-9_-]{1,10}$').hasMatch(kode)) 'kode': 'Use 1 to 10 letters, numbers, _ or -'.tr,
      if (nama.isEmpty) 'nama': 'Name is required'.tr,
      if (uri == null || !(uri.scheme == 'http' || uri.scheme == 'https') || uri.host.isEmpty) 'file_url': 'Enter a link starting with http:// or https://'.tr,
    };
    if (errors.isNotEmpty) {
      setState(() {
        _errors
          ..clear()
          ..addAll(errors);
      });
      return;
    }
    setState(() => _saving = true);
    final r = await widget.onSave(kode, nama, url);
    if (!mounted) return;
    if (r.ok || r.status == 403 || r.status == 404) {
      Get.back();
      return;
    }
    setState(() {
      _saving = false;
      _errors.clear();
      if (r.status == 409) {
        _errors['kode'] = r.message;
      } else {
        _errors.addAll(r.fieldErrors);
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (_isNew) ...[
          EssTextField(
            label: 'Code'.tr,
            hint: 'e.g. SOP001'.tr,
            controller: _kode,
            required: true,
            autofocus: true,
            error: _errors['kode'],
            inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[A-Za-z0-9_-]')), LengthLimitingTextInputFormatter(10)],
            onChanged: (_) => _clear('kode'),
          ),
        ],
        EssTextField(
          label: 'Name'.tr,
          hint: 'e.g. SOP Leave'.tr,
          controller: _nama,
          required: true,
          autofocus: !_isNew,
          error: _errors['nama'],
          inputFormatters: [LengthLimitingTextInputFormatter(255)],
          onChanged: (_) => _clear('nama'),
        ),
        EssTextField(
          label: 'File link'.tr,
          hint: 'https://...',
          controller: _url,
          required: true,
          keyboardType: TextInputType.url,
          error: _errors['file_url'],
          inputFormatters: [LengthLimitingTextInputFormatter(500)],
          onChanged: (_) => _clear('file_url'),
        ),
        SizedBox(height: 8.sp),
        Text('Paste a link to the PDF. The app cannot upload files.'.tr, style: AppText.caption),
        SizedBox(height: 12.sp),
        Row(children: [
          Expanded(child: EssButton(label: 'Cancel'.tr, variant: EssButtonVariant.secondary, size: EssButtonSize.medium, onPressed: _saving ? null : () => Get.back())),
          SizedBox(width: 8.sp),
          Expanded(child: EssButton(label: 'Save'.tr, size: EssButtonSize.medium, isLoading: _saving, onPressed: _saving ? null : _submit)),
        ]),
      ],
    );
  }
}

class _SopRow extends StatelessWidget {
  const _SopRow(this.s, {required this.onTap, this.onMore, this.deleted = false});

  final ModelSop s;
  final VoidCallback onTap;

  /// Menu Edit / Delete / Restore; null untuk user tanpa key SOP.
  final VoidCallback? onMore;
  final bool deleted;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Container(
        padding: EdgeInsets.symmetric(vertical: 12.sp),
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
        child: Row(children: [
          Container(
            width: 36.sp,
            height: 36.sp,
            decoration: BoxDecoration(color: appSurfaceMuted, borderRadius: BorderRadius.circular(10.sp)),
            child: Icon(Icons.description_outlined, size: 18.sp, color: appInkSoft),
          ),
          SizedBox(width: 12.sp),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(s.title, style: AppText.bodyStrong),
              if (s.kode != null && onMore != null) Text(s.kode!, style: AppText.caption),
            ]),
          ),
          SizedBox(width: 8.sp),
          if (deleted)
            EssBadge(label: 'Deleted'.tr)
          else
            Icon(Icons.picture_as_pdf_outlined, size: 18.sp, color: appInkSoft),
          if (onMore != null)
            InkWell(onTap: onMore, child: Padding(padding: EdgeInsets.all(8.sp), child: Icon(Icons.more_horiz, size: 18.sp, color: appInkSoft))),
        ]),
      ),
    );
  }
}
