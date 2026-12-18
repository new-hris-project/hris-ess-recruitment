import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

String? _text(dynamic v) {
  final s = v?.toString().trim() ?? '';
  return s.isEmpty ? null : s;
}

int _int(dynamic v) => v is int ? v : int.tryParse('${v ?? ''}') ?? 0;

/// Lokasi yang punya mobil pool aktif (hanya ini yang bisa dipilih, pengguna 18-12-2026).
class MobilPoolLocation {
  MobilPoolLocation(Map<String, dynamic> j)
      : code = '${j['kode_lokasi']}',
        name = _text(j['nama_lokasi']) ?? '${j['kode_lokasi']}',
        cars = _int(j['jumlah_mobil']);

  final String code;
  final String name;
  final int cars;
}

/// Isi form: lokasi pilihan dan lokasi awal (trip: kantor di kota tujuan, else lokasi kerja), plus tanggal trip.
class MobilPoolForm {
  MobilPoolForm(Map<String, dynamic> j)
      : locations = [for (final l in (j['locations'] as List? ?? [])) MobilPoolLocation(Map<String, dynamic>.from(l as Map))],
        defaultLocation = _text(j['default_lokasi']),
        tripStart = _text((j['trip'] as Map?)?['start_date']),
        tripEnd = _text((j['trip'] as Map?)?['end_date']),
        tripApproved = (j['trip'] as Map?)?['approved'] == true;

  final List<MobilPoolLocation> locations;
  final String? defaultLocation;
  final String? tripStart;
  final String? tripEnd;

  /// Trip sudah disetujui atasan: pengajuan langsung ke OM.
  final bool tripApproved;
}

/// Mobil yang diberikan OM: tipe, plat, keterangan (mis. driver).
class MobilPoolCar {
  MobilPoolCar(Map<String, dynamic> j)
      : type = _text(j['tipe_kendaraan']),
        plate = _text(j['plat_nomor']) ?? '${j['kode']}',
        description = _text(j['deskripsi']);

  final String? type;
  final String plate;
  final String? description;
}

/// Satu pengajuan Mobil Pool (GET /mobil_pool).
class MobilPoolRequest {
  MobilPoolRequest(Map<String, dynamic> j)
      : id = _int(j['id']),
        tripId = _text(j['id_dinas']),
        location = _text(j['nama_lokasi']) ?? '${j['kode_lokasi']}',
        date = '${j['tanggal']}',
        start = '${j['jam_mulai']}',
        end = '${j['jam_selesai']}',
        destination = '${j['tujuan'] ?? ''}',
        passengers = _int(j['jumlah_penumpang']),
        carsAsked = _int(j['jumlah_mobil']),
        status = '${j['status']}',
        waitingTrip = j['waiting_trip'] == true,
        rejectReason = _text(j['alasan_tolak']),
        cars = [for (final m in (j['mobil'] as List? ?? [])) MobilPoolCar(Map<String, dynamic>.from(m as Map))];

  final int id;
  final String? tripId;
  final String location;
  final String date;
  final String start;
  final String end;
  final String destination;
  final int passengers;
  final int carsAsked;
  final String status;

  /// Pengajuan dari trip yang belum disetujui atasan: belum sampai ke OM.
  final bool waitingTrip;
  final String? rejectReason;
  final List<MobilPoolCar> cars;

  AppStatus get appStatus => switch (status) {
        'approved' => AppStatus.approved,
        'rejected' => AppStatus.rejected,
        'canceled' => AppStatus.canceled,
        _ => AppStatus.pending,
      };

  /// Bisa dibatalkan pemohon sampai jam awal, juga sesudah disetujui (OM diberi tahu).
  bool get canCancel {
    if (status != 'pending' && status != 'approved') return false;
    final at = DateTime.tryParse('$date $start');
    return at == null || at.isAfter(DateTime.now());
  }
}
