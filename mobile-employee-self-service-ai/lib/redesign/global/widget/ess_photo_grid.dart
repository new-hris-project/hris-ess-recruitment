import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:get/get.dart' show Trans;
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:mobile_employee_self_service/redesign/config/global_style.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_scale.dart';
import 'package:mobile_employee_self_service/redesign/helper/app_text_style.dart';

/// Kisi foto base64 (3 per baris) dengan tombol hapus dan kotak "Upload".
/// Dipakai kwitansi medical, foto inspeksi, dan foto progres IDP/Talent.
class EssPhotoGrid extends StatelessWidget {
  const EssPhotoGrid({super.key, required this.images, this.onAdd, this.onRemove, this.max, this.onOpen});

  final List<String> images;
  final VoidCallback? onAdd;
  final ValueChanged<int>? onRemove;

  /// Batas foto; tombol Upload hilang saat penuh.
  final int? max;
  final ValueChanged<int>? onOpen;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(builder: (context, box) {
      final w = (box.maxWidth - 2 * 8.sp) / 3;
      return Wrap(spacing: 8.sp, runSpacing: 8.sp, children: [
        for (var i = 0; i < images.length; i++)
          SizedBox(
            width: w,
            height: 72.sp,
            child: Stack(fit: StackFit.expand, children: [
              GestureDetector(
                onTap: onOpen == null ? null : () => onOpen!(i),
                child: ClipRRect(
                    borderRadius: BorderRadius.circular(14.sp),
                    child: Image.memory(base64Decode(images[i]), fit: BoxFit.cover, errorBuilder: (_, __, ___) => const ColoredBox(color: appSurfaceMuted))),
              ),
              if (onRemove != null)
                Positioned(
                  top: 4.sp,
                  right: 4.sp,
                  child: Material(
                    color: appInk,
                    shape: const CircleBorder(),
                    child: InkWell(
                      customBorder: const CircleBorder(),
                      onTap: () => onRemove!(i),
                      child: Padding(
                          padding: EdgeInsets.all(4.sp),
                          child: Icon(Icons.close_rounded, size: 14.sp, color: appWhite, semanticLabel: 'Remove photo @value'.trWith({'value': '${i + 1}'}))),
                    ),
                  ),
                ),
            ]),
          ),
        if (onAdd != null && (max == null || images.length < max!))
          SizedBox(
            width: w,
            child: Material(
              color: appWhite,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14.sp), side: const BorderSide(color: appLineStrong)),
              child: InkWell(
                onTap: onAdd,
                borderRadius: BorderRadius.circular(14.sp),
                child: SizedBox(
                  height: 72.sp,
                  child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                    Icon(Icons.upload_file_outlined, size: 20.sp, color: appInkSoft),
                    SizedBox(height: 6.sp),
                    Text('Upload'.tr, style: AppText.caption.copyWith(color: appInkSoft)),
                  ]),
                ),
              ),
            ),
          ),
      ]);
    });
  }
}
