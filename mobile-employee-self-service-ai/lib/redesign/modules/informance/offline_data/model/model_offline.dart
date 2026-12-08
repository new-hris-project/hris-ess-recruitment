/// Model Offline data: antrean upload dan paket Download data.
library;

import 'package:get/get.dart' show Trans;

/// Jenis data yang menunggu upload (Informance Upload: IDP PDR, IDP Talent).
enum PendingType {
  idp('IDP'),
  talent('Talent Development');

  const PendingType(this._label);
  final String _label;
  String get label => _label.tr;
}

/// Satu perubahan yang tersimpan di HP dan belum terkirim (Informance: isUpload = false).
class PendingItem {
  PendingItem({required this.id, required this.type, required this.action, required this.refId, required this.label, this.key, this.error});

  final String id;
  final PendingType type;

  /// "entry", "comment", "rating".
  final String action;
  final String refId;
  final String label;

  /// Komentar: waktu komentar (ISO) di entri [refId], supaya tiap komentar offline terkirim sendiri-sendiri.
  final String? key;

  /// Alasan penolakan dari server pada upload terakhir.
  final String? error;

  factory PendingItem.fromJson(Map<String, dynamic> j) =>
      PendingItem(id: j['id'], type: PendingType.values.byName(j['type']), action: j['action'], refId: j['ref_id'], label: j['label'], key: j['key'], error: j['error']);
  Map<String, dynamic> toJson() => {'id': id, 'type': type.name, 'action': action, 'ref_id': refId, 'label': label, if (key != null) 'key': key, 'error': error};

  PendingItem failed(String? message) => PendingItem(id: id, type: type, action: action, refId: refId, label: label, key: key, error: message);
}

/// Paket data yang bisa diunduh, urutan dan isi sama dengan Informance `SyncronizeController.initSync`
/// (tanpa Knowledge dan Notes: tidak ada layarnya di redesign). Employees dan Job History selalu ikut
/// (forceDownload). Paket foto ditampilkan dengan jumlah foto. Diunduh berurutan sesuai urutan di sini.
enum SyncPart {
  employees('Employees', 'People on Face Card: name, position, location', always: true),
  jobHistory('Job history', 'Positions over the years', always: true),
  pdr('PDR', 'Performance review results'),
  assessment('Assessment', 'Assessment summaries'),
  experience('Job experience', 'Work before joining'),
  education('Education', 'Schools and majors'),
  pa('PA', 'Performance appraisal per year'),
  idp('IDP', 'Programs, targets, entries'),
  talent('Talent Development', 'Programs, targets, entries'),
  employeePhotos('Employee photos', 'Profile photos on Face Card', photos: true),
  idpImages('IDP images', 'Photos from logged progress', photos: true),
  talentImages('TalDev images', 'Photos from logged progress', photos: true);

  const SyncPart(this._label, this._caption, {this.photos = false, this.always = false});
  final String _label;
  String get label => _label.tr;
  final String _caption;
  String get caption => _caption.tr;
  final bool photos;
  final bool always;

  /// Paket foto butuh paketnya sendiri; kalau paket itu gagal, foto ikut gagal (Informance startSync).
  SyncPart? get needs => switch (this) {
        employeePhotos => employees,
        idpImages => idp,
        talentImages => talent,
        _ => null,
      };

  /// Paket yang membentuk data Face Card per orang.
  bool get faceCard => index <= pa.index || this == employeePhotos;
}

/// Ukuran satu paket: byte untuk total, jumlah foto untuk paket foto.
class SyncSize {
  const SyncSize(this.bytes, [this.photos]);

  final int bytes;
  final int? photos;
}
