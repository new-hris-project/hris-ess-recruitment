import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_city_picker.dart';

/// Isi form tujuan, dikirim oleh detail trip.
class TripDestinationEdit {
  const TripDestinationEdit({required this.cityCode, required this.depart, this.back});

  final String cityCode;
  final DateTime depart;
  final DateTime? back;
}

/// Ubah tujuan, atau tambah tujuan sebelum tujuan lain. Tanggal tetap di antara tujuan sebelum dan sesudahnya.
class TripDestinationForm extends StatefulWidget {
  const TripDestinationForm(
      {super.key,
      this.takenCities = const {},
      this.international = false,
      this.area,
      this.province,
      required this.first,
      required this.last,
      required this.saveLabel,
      this.city,
      this.cityLocked = false,
      this.depart,
      this.back,
      this.hasReturn = false,
      this.endLabel = 'Return'});

  /// Trip Domestic National / Regional: kota yang ditawarkan mengikuti daftarnya. null = trip lama, semua kota Indonesia.
  final TripDomesticArea? area;

  /// Regional: kode provinsi trip; kota yang ditawarkan hanya dari provinsi ini.
  final String? province;

  /// Kota yang tidak boleh dipilih (kota sebelum dan sesudah tujuan ini).
  final Set<String?> takenCities;

  /// Trip International boleh memilih kota luar negeri; Domestic hanya kota Indonesia.
  final bool international;
  final DateTime first;
  final DateTime last;
  final String saveLabel;
  final DinasOption? city;

  /// Tujuan terakhir multi trip harus kembali ke kota asal.
  final bool cityLocked;
  final DateTime? depart;
  final DateTime? back;
  final bool hasReturn;

  /// Round trip: "Return". Multi trip: "End date" (hari terakhir di tujuan ini).
  final String endLabel;

  @override
  State<TripDestinationForm> createState() => _TripDestinationFormState();
}

class _TripDestinationFormState extends State<TripDestinationForm> {
  static DateFormat get _dayText => DateFormat('EEE d MMM y');

  late DinasOption? _city = widget.city;
  late DateTime? _depart = widget.depart;
  late DateTime? _back = widget.back;
  String? _error;

  void _save() {
    setState(() => _error = _city == null ? 'Pick the city'.tr : (_depart == null || (widget.hasReturn && _back == null) ? 'Pick the dates'.tr : null));
    if (_error != null) return;
    Get.back(result: TripDestinationEdit(cityCode: _city!.kode, depart: _depart!, back: widget.hasReturn ? _back : null));
  }

  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      if (widget.cityLocked)
        EssKeyValue(label: 'City'.tr, value: '@value. The trip ends back here.'.trWith({'value': _city?.nama ?? '-'}), labelWidth: 96)
      else
        EssPickerRow(
          label: 'City'.tr,
          required: true,
          value: _city?.nama,
          onTap: () async {
            final x = await TripCityPicker.pick(title: 'City'.tr, selected: _city?.kode, except: widget.takenCities, domestic: !widget.international, area: widget.international ? null : widget.area, province: widget.province, international: widget.international);
            if (x != null) setState(() => _city = x);
          },
        ),
      EssPickerRow(
        label: 'Start date'.tr,
        required: true,
        value: _depart == null ? null : _dayText.format(_depart!),
        onTap: () async {
          final d = await DatePickerSheet.show(title: 'Departure date'.tr, initial: _depart ?? widget.first, firstDate: widget.first, lastDate: widget.last);
          if (d == null) return;
          setState(() {
            _depart = d;
            if (_back != null && _back!.isBefore(d)) _back = null;
          });
        },
      ),
      if (widget.hasReturn)
        EssPickerRow(
          label: widget.endLabel.tr,
          required: true,
          value: _back == null ? null : _dayText.format(_back!),
          onTap: () async {
            final from = _depart ?? widget.first;
            final d = await DatePickerSheet.show(title: widget.endLabel == 'Return' ? 'Return date'.tr : widget.endLabel.tr, initial: _back ?? from, firstDate: from, lastDate: widget.last);
            if (d != null) setState(() => _back = d);
          },
        ),
      if (_error != null) Padding(padding: EdgeInsets.only(top: 8.sp), child: Text(_error!, style: AppText.caption.copyWith(color: appDanger))),
      SizedBox(height: 16.sp),
      EssButton(label: widget.saveLabel, onPressed: _save),
    ]);
  }
}
