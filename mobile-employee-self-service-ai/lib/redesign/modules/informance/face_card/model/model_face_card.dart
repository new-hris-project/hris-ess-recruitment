/// Model Face Card: sama dengan Facecard HRIS (data pribadi, pendidikan, PA, PDR, riwayat jabatan, pengalaman kerja).
library;

import 'package:get/get.dart' show Trans;
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/model/model_informance.dart';

/// Satu baris riwayat jabatan (Informance JobHistory), pendidikan, atau pengalaman kerja.
/// Bulan disimpan "YYYY-MM"; [to] null = sampai sekarang.
class InfHistory {
  InfHistory({required this.title, this.company, this.place, this.status, this.from, this.to, this.fallback = const {}});

  /// Jabatan, atau "D3 · Agronomy" untuk pendidikan.
  final String title;
  final String? company;

  /// Lokasi (jabatan) atau institusi (pendidikan).
  final String? place;

  /// Status karyawan ("Permanent", "Contract").
  final String? status;
  final String? from;
  final String? to;

  /// 'title', 'company', 'place' yang masih dummy.
  final Set<String> fallback;

  factory InfHistory.fromJson(Map<String, dynamic> j) => InfHistory(
      title: j['title'],
      company: j['company'],
      place: j['place'],
      status: j['status'] ?? j['note'],
      from: j['from']?.toString(),
      to: j['to']?.toString(),
      fallback: jsonFallback(j['fallback']));
  Map<String, dynamic> toJson() => {'title': title, 'company': company, 'place': place, 'status': status, 'from': from, 'to': to, ...fallbackJson(fallback)};

  DateTime? get start => parseMonth(from);
  DateTime? get end => parseMonth(to);
  bool get current => to == null;

  /// Lama di posisi ini sampai [now] (atau sampai [to]).
  int months([DateTime? now]) {
    final s = start;
    if (s == null) return 0;
    final e = end == null ? (now ?? DateTime.now()) : DateTime(end!.year, end!.month + 1);
    return monthsBetween(s, e).clamp(0, 1200);
  }
}

/// Hasil PDR per tahun (Informance PDR: predikat, kelebihan, kelemahan, saran). Hanya dibaca.
class InfPdr {
  InfPdr({required this.year, this.predikat, this.strength, this.weakness, this.recommendation});

  final String year;
  final String? predikat;
  final String? strength;
  final String? weakness;

  /// Nilai server: Dipertahankan / Promosi / Rotasi / Terminasi.
  final String? recommendation;

  factory InfPdr.fromJson(Map<String, dynamic> j) =>
      InfPdr(year: j['year'].toString(), predikat: j['predikat'], strength: j['strength'], weakness: j['weakness'], recommendation: j['recommendation']);
  Map<String, dynamic> toJson() => {'year': year, 'predikat': predikat, 'strength': strength, 'weakness': weakness, 'recommendation': recommendation};

  /// Label rekomendasi untuk layar ("Promote").
  String? get recommendationLabel => switch (recommendation) {
        'Dipertahankan' => 'Retain'.tr,
        'Promosi' => 'Promote'.tr,
        'Rotasi' => 'Rotate'.tr,
        'Terminasi' => 'Terminate'.tr,
        _ => recommendation,
      };
}

class InfEmployee {
  InfEmployee({
    required this.nik,
    required this.name,
    this.position,
    this.locationName,
    this.age,
    this.joined,
    this.joinDate,
    this.birthPlace,
    this.birthDate,
    this.level,
    this.employmentType,
    this.ptkp,
    this.pa = const {},
    this.pdr = const [],
    this.jobs = const [],
    this.education = const [],
    this.experience = const [],
    this.photo,
    this.allowAccess = true,
  });

  final String nik;
  final String name;
  final String? position;
  final String? locationName;
  final int? age;

  /// Tanggal pertama bergabung "YYYY-MM".
  final String? joined;

  /// Data pribadi Facecard HRIS. [birthDate] dan [joinDate] "YYYY-MM-DD"; [level] "A1 - NON STAFF";
  /// [ptkp] hanya untuk kartu sendiri atau pemegang menu Facecard HRIS.
  final String? joinDate;
  final String? birthPlace;
  final String? birthDate;
  final String? level;
  final String? employmentType;
  final String? ptkp;

  /// Grade performance appraisal per tahun ("B+").
  final Map<String, String> pa;
  final List<InfPdr> pdr;

  /// Riwayat jabatan, terbaru dulu.
  final List<InfHistory> jobs;
  final List<InfHistory> education;
  final List<InfHistory> experience;

  /// Foto profil (base64), dari paket Employee photos.
  final String? photo;

  /// `allow_access` dari server (bawahan dalam hierarki). False = tidak tampil di daftar Face Card (Informance:
  /// getEmpOnline dan daftar offline membuang `!allowAccess`). Diisi mapper dari `employee_new` / `employee/{nik}`.
  final bool allowAccess;

  factory InfEmployee.fromJson(Map<String, dynamic> j) => InfEmployee(
        nik: j['nik'],
        name: j['name'],
        position: j['position'],
        locationName: j['location_name'],
        age: jsonOpt<int>(j, 'age'),
        joined: j['joined'],
        joinDate: j['join_date'],
        birthPlace: j['birth_place'],
        birthDate: j['birth_date'],
        level: j['level'],
        employmentType: j['employment_type'],
        ptkp: j['ptkp'],
        pa: (j['pa'] as Map? ?? {}).map((k, v) => MapEntry(k.toString(), v.toString())),
        pdr: jsonList(j['pdr'], InfPdr.fromJson),
        jobs: jsonList(j['jobs'], InfHistory.fromJson),
        education: jsonList(j['education'], InfHistory.fromJson),
        experience: jsonList(j['experience'], InfHistory.fromJson),
        photo: j['photo'],
        allowAccess: j['allow_access'] != false,
      );

  Map<String, dynamic> toJson() => {
        'nik': nik,
        'name': name,
        'position': position,
        'location_name': locationName,
        'age': age,
        'joined': joined,
        'join_date': joinDate,
        'birth_place': birthPlace,
        'birth_date': birthDate,
        'level': level,
        'employment_type': employmentType,
        'ptkp': ptkp,
        'pa': pa,
        'pdr': [for (final p in pdr) p.toJson()],
        'jobs': [for (final h in jobs) h.toJson()],
        'education': [for (final h in education) h.toJson()],
        'experience': [for (final h in experience) h.toJson()],
        if (photo != null) 'photo': photo,
        'allow_access': allowAccess,
      };

  InfEmployee withPhoto(String? photo) => InfEmployee.fromJson({...toJson(), 'photo': photo});

  String get subtitle => [position, locationName].whereType<String>().join(' · ');

  InfHistory? get currentJob => jobs.firstOrNull;

  /// Masa kerja sejak pertama bergabung, di lokasi sekarang, dan di jabatan sekarang (Informance losBy…).
  (int, int, int) tenure([DateTime? now]) {
    final n = now ?? DateTime.now();
    final first = parseMonth(joined) ?? jobs.lastOrNull?.start;
    final all = first == null ? 0 : monthsBetween(first, n);
    final cur = currentJob;
    if (cur == null) return (all, 0, 0);
    var atLocation = 0;
    for (final j in jobs) {
      if (j.place != cur.place) break;
      atLocation += j.months(n);
    }
    return (all, atLocation, cur.months(n));
  }

  /// "from Estate Asahan, Jan 2024", atau null kalau belum pernah pindah lokasi. Hanya nama lokasi (tanpa rayon).
  ({String from, DateTime when})? get lastMovement {
    String loc(InfHistory h) => (h.place ?? '-').split(' · ').first;
    for (var i = 0; i + 1 < jobs.length; i++) {
      if (loc(jobs[i]) != loc(jobs[i + 1]) && jobs[i].start != null) return (from: loc(jobs[i + 1]), when: jobs[i].start!);
    }
    return null;
  }
}
