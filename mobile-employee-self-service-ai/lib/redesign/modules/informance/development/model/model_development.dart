/// Model IDP dan Talent Development (My Task): program, target, entri, komentar/review, penilaian.
library;

import 'package:get/get.dart' show Trans;
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/model/model_informance.dart';

enum ProgramKind { idp, talent }

/// Periode target: harian, mingguan, bulanan, atau kapan saja sebelum due date.
enum TargetPeriod {
  daily('Daily', 'Today'),
  weekly('Weekly', 'This week'),
  monthly('Monthly', 'This month'),
  periodic('Periodic', 'Periodic');

  const TargetPeriod(this._label, this._group);
  final String _label;
  String get label => _label.tr;
  final String _group;
  String get group => _group.tr;
}

/// Penilaian bintang Talent Development ditiadakan dulu (pengguna 10-12-2026); UI penilaian disembunyikan.
const ratingsEnabled = false;

/// Satu penilaian Talent (Informance Penilaian): bintang 1–5 + deskripsi dari satu orang. Semua penilaian disimpan.
class InfRating {
  InfRating({required this.id, required this.authorNik, required this.authorName, this.authorPosition, required this.date, required this.stars, this.note, this.dummy = false});

  final String id;
  final String authorNik;
  final String authorName;
  final String? authorPosition;
  final DateTime date;
  final int stars;
  final String? note;

  /// Penilaian contoh karena API belum mengirim penilaian.
  final bool dummy;

  factory InfRating.fromJson(Map<String, dynamic> j) => InfRating(
        id: j['id'],
        authorNik: j['author_nik'],
        authorName: j['author_name'],
        authorPosition: j['author_position'],
        date: DateTime.parse(j['date']),
        stars: j['stars'],
        note: j['note'],
        dummy: j['dummy'] == true,
      );
  Map<String, dynamic> toJson() => {
        'id': id,
        'author_nik': authorNik,
        'author_name': authorName,
        'author_position': authorPosition,
        'date': date.toIso8601String(),
        'stars': stars,
        'note': note,
        if (dummy) 'dummy': true,
      };
}

/// Program IDP atau Talent Development milik satu mentee.
/// Mentor = atasan (di Talent disebut Leader). PIC opsional per target.
class InfProgram {
  InfProgram({
    required this.id,
    required this.kind,
    required this.title,
    required this.menteeNik,
    required this.menteeName,
    this.menteePosition,
    required this.mentorNik,
    required this.mentorName,
    this.picNik,
    this.picName,
    this.start,
    this.end,
    this.batch,
    this.description,
    this.ratings = const [],
    this.fallback = const {},
  });

  final String id;
  final ProgramKind kind;
  final String title;
  final String menteeNik;
  final String menteeName;
  final String? menteePosition;
  final String mentorNik;
  final String mentorName;
  final String? picNik;
  final String? picName;
  final String? start;
  final String? end;

  /// Angkatan Talent ("Future Leaders 2026").
  final String? batch;

  /// Deskripsi program (tampil di halaman Penilaian).
  final String? description;

  /// Penilaian Talent, terbaru dulu.
  final List<InfRating> ratings;

  /// 'title', 'batch', 'period' yang masih dummy.
  final Set<String> fallback;

  factory InfProgram.fromJson(Map<String, dynamic> j) => InfProgram(
        id: j['id'],
        kind: ProgramKind.values.byName(j['kind']),
        title: j['title'],
        menteeNik: j['mentee_nik'],
        menteeName: j['mentee_name'],
        menteePosition: j['mentee_position'],
        mentorNik: j['mentor_nik'],
        mentorName: j['mentor_name'],
        picNik: j['pic_nik'],
        picName: j['pic_name'],
        start: j['start'],
        end: j['end'],
        batch: j['batch'],
        description: j['description'],
        ratings: jsonList(j['ratings'], InfRating.fromJson),
        fallback: jsonFallback(j['fallback']),
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'kind': kind.name,
        'title': title,
        'mentee_nik': menteeNik,
        'mentee_name': menteeName,
        'mentee_position': menteePosition,
        'mentor_nik': mentorNik,
        'mentor_name': mentorName,
        'pic_nik': picNik,
        'pic_name': picName,
        'start': start,
        'end': end,
        'batch': batch,
        'description': description,
        'ratings': [for (final r in ratings) r.toJson()],
        ...fallbackJson(fallback),
      };

  InfProgram withRating(InfRating r) => InfProgram.fromJson({
        ...toJson(),
        'ratings': [r.toJson(), for (final x in ratings) x.toJson()],
      });
}

/// Satu target di program. allowMentee / allowMentor / allowPic menentukan siapa yang mengisi progresnya.
class InfTarget {
  InfTarget({
    required this.id,
    required this.programId,
    required this.title,
    this.competency,
    this.description,
    required this.period,
    this.quantity,
    this.due,
    this.allowMentee = true,
    this.allowMentor = false,
    this.allowPic = false,
    this.picNik,
    this.picName,
    this.fallback = const {},
  });

  final String id;
  final String programId;
  final String title;
  final String? competency;

  /// Keterangan target: IDP `keterangan_target`, Talent Development `deskripsi` (diisi di HRIS).
  final String? description;
  final TargetPeriod period;

  /// "1 report per day"
  final String? quantity;
  final String? due;
  final bool allowMentee;
  final bool allowMentor;
  final bool allowPic;
  final String? picNik;
  final String? picName;

  /// 'competency', 'quantity', 'loggedBy' yang masih dummy.
  final Set<String> fallback;

  factory InfTarget.fromJson(Map<String, dynamic> j) => InfTarget(
        id: j['id'],
        programId: j['program_id'],
        title: j['title'],
        competency: j['competency'],
        description: j['description'],
        period: TargetPeriod.values.byName(j['period']),
        quantity: j['quantity'],
        due: j['due'],
        allowMentee: jsonOpt<bool>(j, 'allow_mentee') ?? true,
        allowMentor: jsonOpt<bool>(j, 'allow_mentor') ?? false,
        allowPic: jsonOpt<bool>(j, 'allow_pic') ?? false,
        picNik: j['pic_nik'],
        picName: j['pic_name'],
        fallback: jsonFallback(j['fallback']),
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'program_id': programId,
        'title': title,
        'competency': competency,
        'description': description,
        'period': period.name,
        'quantity': quantity,
        'due': due,
        'allow_mentee': allowMentee,
        'allow_mentor': allowMentor,
        'allow_pic': allowPic,
        'pic_nik': picNik,
        'pic_name': picName,
        ...fallbackJson(fallback),
      };

  /// "Mentee", "Mentor", "PIC" — siapa yang mengisi target ini.
  List<String> get loggedBy => [if (allowMentee) 'Mentee'.tr, if (allowMentor) 'Mentor'.tr, if (allowPic) 'PIC'];
}

/// Kualitas (Kualitas IDP / Kualitas Talent Development).
const qualityOptions = ['Sangat memuaskan', 'Memuaskan', 'Kurang memuaskan', 'Sangat tidak memuaskan'];

/// Kualitas dari server (api-ess menyimpan "Sangat Memuaskan", huruf besar) ke pilihan [qualityOptions].
/// "Empty" / kosong = komentar tanpa kualitas (pemilik entri), jadi null.
String? normalizeQuality(Object? value) {
  final v = value?.toString().trim() ?? '';
  if (v.isEmpty || v.toLowerCase() == 'empty') return null;
  for (final q in qualityOptions) {
    if (q.toLowerCase() == v.toLowerCase()) return q;
  }
  return v;
}

/// "Sangat memuaskan" / "Memuaskan" = hasil baik (hijau); dua pilihan lain = merah.
bool isGoodQuality(String? value) {
  final v = normalizeQuality(value)?.toLowerCase();
  return v == qualityOptions[0].toLowerCase() || v == qualityOptions[1].toLowerCase();
}

/// Komentar pada entri. Di Informance komentar dan review satu form: selain pemilik entri wajib memilih
/// kualitas, komentarnya opsional. Pemilik entri boleh berkomentar tanpa kualitas.
class InfComment {
  InfComment({required this.authorNik, required this.authorName, this.quality, this.text = '', required this.time, this.dummyAuthor = false});

  final String authorNik;
  final String authorName;
  final String? quality;
  final String text;
  final DateTime time;

  /// Nama penulis dari data dummy (API review belum mengirim nama pembuat).
  final bool dummyAuthor;

  factory InfComment.fromJson(Map<String, dynamic> j) => InfComment(
      authorNik: j['author_nik'],
      authorName: j['author_name'],
      quality: normalizeQuality(j['quality']),
      text: j['text'] ?? '',
      time: DateTime.parse(j['time']),
      dummyAuthor: j['dummy_author'] == true);
  Map<String, dynamic> toJson() => {
        'author_nik': authorNik,
        'author_name': authorName,
        'quality': quality,
        'text': text,
        'time': time.toIso8601String(),
        if (dummyAuthor) 'dummy_author': true,
      };
}

/// Progres yang dicatat untuk satu target (actual) beserta komentar/reviewnya. Tidak bisa diubah setelah disimpan.
class InfEntry {
  InfEntry({
    required this.id,
    required this.targetId,
    required this.programId,
    required this.authorNik,
    required this.authorName,
    required this.date,
    required this.text,
    this.photos = const [],
    this.photoUrls = const [],
    this.comments = const [],
  });

  final String id;
  final String targetId;
  final String programId;
  final String authorNik;
  final String authorName;
  final DateTime date;
  final String text;
  final List<String> photos;

  /// Online mode: alamat foto di api-ess (`photo_urls`), diunduh saat ditampilkan. Kosong untuk data offline.
  final List<String> photoUrls;

  /// Ada foto, base64 (offline) atau alamat (online).
  bool get hasPhotos => photos.isNotEmpty || photoUrls.isNotEmpty;

  /// Komentar dan review, terlama dulu.
  final List<InfComment> comments;

  /// Review terakhir (komentar yang memilih kualitas).
  InfComment? get latestReview => comments.lastWhereOrNullSafe((c) => c.quality != null);
  String? get quality => latestReview?.quality;
  String? get reviewerName => latestReview?.authorName;
  bool get reviewed => quality != null;

  factory InfEntry.fromJson(Map<String, dynamic> j) {
    final comments = jsonList(j['comments'], InfComment.fromJson);
    // Data lama: review tersimpan terpisah dari komentar.
    if (j['quality'] != null && !comments.any((c) => c.quality != null)) {
      comments.insert(0, InfComment(authorNik: '', authorName: j['reviewer_name'] ?? '', quality: j['quality'], text: j['review_comment'] ?? '', time: DateTime.parse(j['date'])));
    }
    return InfEntry(
      id: j['id'],
      targetId: j['target_id'],
      programId: j['program_id'],
      authorNik: j['author_nik'],
      authorName: j['author_name'],
      date: DateTime.parse(j['date']),
      text: j['text'],
      photos: jsonStrings(j['photos']),
      photoUrls: jsonStrings(j['photo_urls']),
      comments: comments,
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'target_id': targetId,
        'program_id': programId,
        'author_nik': authorNik,
        'author_name': authorName,
        'date': date.toIso8601String(),
        'text': text,
        'photos': photos,
        if (photoUrls.isNotEmpty) 'photo_urls': photoUrls,
        'comments': [for (final c in comments) c.toJson()],
      };

  InfEntry withComment(InfComment c) => InfEntry.fromJson({
        ...toJson(),
        'comments': [for (final x in comments) x.toJson(), c.toJson()],
      });
}

extension _LastWhere<T> on List<T> {
  T? lastWhereOrNullSafe(bool Function(T) test) {
    for (var i = length - 1; i >= 0; i--) {
      if (test(this[i])) return this[i];
    }
    return null;
  }
}
