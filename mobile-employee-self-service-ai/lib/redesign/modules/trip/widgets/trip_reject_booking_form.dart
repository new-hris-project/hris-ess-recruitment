import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';

const tripRejectOther = 'Other';

/// Pilihan alasan menolak booking (canvas TripNFRejectBooking). "Wrong hotel" hanya untuk hotel.
List<String> tripRejectChoices({required bool hotel}) => ['Wrong time'.tr, 'Wrong date'.tr, if (hotel) 'Wrong hotel'.tr, tripRejectOther];

/// Teks alasan yang dikirim ke server. Null bila belum lengkap: chip wajib, dan Other wajib catatan.
String? tripRejectReason(String? choice, String note) {
  final text = note.trim();
  if (choice == null) return null;
  if (choice == tripRejectOther) return text.isEmpty ? null : text;
  return text.isEmpty ? choice : '$choice: $text';
}

/// Sheet tolak booking. Mengembalikan alasan, atau null kalau pengguna kembali.
Future<String?> showRejectBooking({required String name, required bool hotel}) => EssBottomSheet.show<String>(
      title: 'Reject this booking?'.tr,
      subtitle: name,
      showClose: false,
      scrollable: true,
      child: TripRejectBookingForm(hotel: hotel),
    );

class TripRejectBookingForm extends StatefulWidget {
  const TripRejectBookingForm({super.key, required this.hotel});

  final bool hotel;

  @override
  State<TripRejectBookingForm> createState() => _TripRejectBookingFormState();
}

class _TripRejectBookingFormState extends State<TripRejectBookingForm> {
  final _note = TextEditingController();
  String? _choice;
  String? _choiceError;
  String? _noteError;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  void _submit() {
    final reason = tripRejectReason(_choice, _note.text);
    if (reason != null) {
      Get.back(result: reason);
      return;
    }
    setState(() {
      _choiceError = _choice == null ? 'Pick a reason'.tr : null;
      _noteError = _choice == tripRejectOther ? 'Tell Office Management what is wrong'.tr : null;
    });
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text.rich(TextSpan(text: 'What is wrong?'.tr, style: AppText.label, children: [TextSpan(text: ' *', style: AppText.label.copyWith(color: appDanger))])),
        SizedBox(height: 8.sp),
        Wrap(spacing: 8.sp, runSpacing: 8.sp, children: [
          for (final x in tripRejectChoices(hotel: widget.hotel))
            EssChip(
              label: x,
              selected: _choice == x,
              onTap: () => setState(() {
                _choice = x;
                _choiceError = null;
                _noteError = null;
              }),
            ),
        ]),
        if (_choiceError != null) Padding(padding: EdgeInsets.only(top: 6.sp), child: Text(_choiceError!, style: AppText.caption.copyWith(color: appDanger))),
        SizedBox(height: 12.sp),
        EssTextField(label: 'Note'.tr, optional: _choice != tripRejectOther, required: _choice == tripRejectOther, controller: _note, maxLines: 3, error: _noteError),
        SizedBox(height: 8.sp),
        Text('Office Management books this again, and you check it again.'.tr, style: AppText.caption),
        SizedBox(height: 12.sp),
        Row(children: [
          Expanded(child: EssButton(label: 'Back'.tr, variant: EssButtonVariant.secondary, onPressed: () => Get.back())),
          SizedBox(width: 8.sp),
          Expanded(child: EssButton(label: 'Reject'.tr, variant: EssButtonVariant.dangerOutline, onPressed: _submit)),
        ]),
      ],
    );
  }
}
