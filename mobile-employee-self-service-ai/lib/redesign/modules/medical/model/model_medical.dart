import 'package:mobile_employee_self_service/redesign/helper/parse_helper.dart';
import 'package:mobile_employee_self_service/redesign/modules/approver/model/model_approver.dart';
import 'package:mobile_employee_self_service/redesign/utils/enum.dart';

/// Klaim medical. Disalin dan dirapikan dari lib/ess_new/medical_claim/model/model_medical_claim.dart.
class ModelMedicalClaim {
  ModelMedicalClaim({
    this.id,
    this.idMedicalType,
    this.medicalType,
    this.idKeluarga,
    this.namaPasien,
    this.hubunganKeluarga,
    this.tglDokumen,
    this.pembayaranMuka,
    this.diagnosa,
    this.hari,
    this.actualBiayaKamar,
    this.plafonKamar,
    this.klaimTotal,
    this.klaimTotalPenyesuaian,
    this.status,
    this.rejectedSuperiorReason,
    this.rejectedHrdReason,
    this.canceledReason,
    this.createdAt,
    this.namaPerusahaan,
    this.tingkatJabatan,
    this.namaJabatan,
    this.detail = const [],
    this.image = const [],
    ModelDecidedBy? decidedBy,
  }) : decidedBy = decidedBy ?? ModelDecidedBy();

  /// Siapa yang approve / reject: atasan, lalu HR.
  final ModelDecidedBy decidedBy;
  final String? id;
  final String? idMedicalType;
  final String? medicalType;
  final String? idKeluarga;
  final String? namaPasien;
  final String? hubunganKeluarga;
  final String? tglDokumen;
  final String? pembayaranMuka;
  final String? diagnosa;
  final int? hari;
  final num? actualBiayaKamar;

  /// Hak kamar per hari saat klaim diajukan (rawat inap), untuk menjelaskan prorate.
  final num? plafonKamar;
  final num? klaimTotal;

  /// Jumlah setelah disesuaikan HR; kalau ada, ini yang dibayar.
  final num? klaimTotalPenyesuaian;
  final String? status;
  final String? rejectedSuperiorReason;
  final String? rejectedHrdReason;
  final String? canceledReason;
  final String? createdAt;
  final String? namaPerusahaan;
  final String? tingkatJabatan;
  final String? namaJabatan;
  final List<MedicalClaimDetail> detail;

  /// Saat kirim: foto base64. Saat dibaca: path file di server.
  final List<String> image;

  factory ModelMedicalClaim.fromJson(Map<String, dynamic> json) => ModelMedicalClaim(
        id: asString(json['id']),
        idMedicalType: asString(json['kode']),
        medicalType: json['medical_type'],
        idKeluarga: asString(json['id_keluarga']),
        namaPasien: json['nama_pasien'],
        hubunganKeluarga: json['hubungan_keluarga'],
        tglDokumen: json['tgl_dokumen'],
        pembayaranMuka: asString(json['pembayaran_muka']),
        diagnosa: json['diagnosa'],
        hari: asInt(json['hari']),
        actualBiayaKamar: asNum(json['actual_biaya_kamar']),
        plafonKamar: asNum(json['plafon_kamar']),
        klaimTotal: asNum(json['klaim_total']),
        klaimTotalPenyesuaian: asNum(json['klaim_total_penyesuaian']),
        status: json['status'],
        rejectedSuperiorReason: json['rejected_superior_reason'],
        rejectedHrdReason: json['rejected_hrd_reason'],
        canceledReason: json['canceled_reason'],
        createdAt: json['created_at'],
        namaPerusahaan: json['nama_perusahaan'],
        tingkatJabatan: json['tingkat_jabatan'],
        namaJabatan: json['nama_jabatan'],
        detail: (json['detail'] as List? ?? []).map((v) => MedicalClaimDetail.fromJson(v)).toList(),
        image: (json['image'] as List?)?.map((e) => e.toString()).toList() ?? const [],
        decidedBy: ModelDecidedBy.fromJson(json),
      );

  /// Body POST /create_medical (kunci sama dengan aplikasi lama).
  Map<String, dynamic> toJson() => {
        'kode_medical_type': idMedicalType,
        'id_keluarga': idKeluarga == null ? null : int.tryParse(idKeluarga!),
        'tgl_dokumen': tglDokumen,
        'pembayaran_muka': pembayaranMuka,
        'diagnosa': diagnosa,
        'hari': hari,
        'actual_biaya_kamar': actualBiayaKamar,
        'detail': detail.map((v) => v.toJson()).toList(),
        'image': image,
      };

  AppStatus get appStatus => AppStatus.fromApi(status);

  num? get paidAmount => klaimTotalPenyesuaian ?? klaimTotal;

  /// Total biaya dari kuitansi (jumlah semua expense), sebelum dibatasi plafon.
  num get billedAmount => detail.fold<num>(0, (a, d) => a + (d.jumlahKlaim ?? 0));

  /// Biaya kamar melebihi hak kamar per hari, jadi klaim di-prorate.
  bool get isProrated => plafonKamar != null && plafonKamar! > 0 && (actualBiayaKamar ?? 0) > plafonKamar!;

  /// Siapa yang membayar dulu: "Perusahaan" (tagihan RS dibayar OM) atau "Employee" (karyawan, lalu di-reimburse).
  bool get paidByCompany => (pembayaranMuka ?? '').toLowerCase() == 'perusahaan';
}

class MedicalClaimDetail {
  MedicalClaimDetail({this.idExpense, this.expense, this.jumlahKlaim, this.deskripsi});

  final String? idExpense;
  final String? expense;
  final num? jumlahKlaim;
  final String? deskripsi;

  factory MedicalClaimDetail.fromJson(Map<String, dynamic> json) => MedicalClaimDetail(
        idExpense: asString(json['id_expense']),
        expense: json['expense'],
        jumlahKlaim: asNum(json['jumlah_klaim']),
        deskripsi: json['deskripsi'],
      );

  Map<String, dynamic> toJson() => {'kode_expense': idExpense, 'jumlah_klaim': jumlahKlaim, 'deskripsi': deskripsi};
}

/// Jenis medical dari GET /get_medical_type: sisa plafon dan jenis biaya yang boleh diklaim.
class ModelMedicalType {
  ModelMedicalType({
    this.id,
    this.name,
    this.totalPlafon,
    this.totalBiaya,
    this.sisaPlafon,
    this.spouseOnly = false,
    this.expenses = const [],
    this.eligible = true,
    this.notEligibleReason,
    this.eligibleFrom,
    this.plafonKamar,
    this.allowSelf = true,
    this.familyIds,
    this.familyReason,
    this.familyBy,
    this.familyTypes = const [],
    this.isTemplate = false,
    this.batasHariKlaim = 29,
    this.butuhHari,
    this.butuhDiagnosa,
    this.maxKlaim,
    this.maxAnak,
    this.intervalBulan,
    this.superiorMissing = false,
  });

  /// Atasan belum diisi di HRIS (superior_missing API): klaim tidak bisa diajukan, hubungi HRD.
  final bool superiorMissing;

  /// Saldo dari medical template: aturan klaim ikut baris template saldonya (bukan mst_medical_type).
  final bool isTemplate;

  /// Umur kwitansi paling lama (hari) dari batas_hari_klaim template; null = tanpa batas. API lama: 29.
  final int? batasHariKlaim;

  /// Wajib isi jumlah hari (butuh_hari API: rawat inap saldo lama, atau ada expense dengan batas per hari).
  final bool? butuhHari;

  /// Wajib isi diagnosa (butuh_diagnosa API): hanya rawat jalan dan rawat inap.
  final bool? butuhDiagnosa;

  /// Batas jumlah klaim per periode dan jarak antar klaim (bulan) dari template; null = tanpa batas.
  final int? maxKlaim;

  /// Max anak baris template; untuk persalinan = ditanggung sampai anak ke-N (not_eligible_reason max_children).
  final int? maxAnak;
  final int? intervalBulan;

  /// Boleh diklaim untuk diri sendiri (false: persalinan oleh karyawan pria).
  final bool allowSelf;

  /// Id keluarga yang boleh jadi pasien jenis ini (null = API lama, semua keluarga). Kosong = tidak untuk keluarga.
  final List<String>? familyIds;

  /// Kenapa keluarga tidak boleh: 'probation' atau 'not_covered'.
  final String? familyReason;

  /// Gender karyawan yang boleh klaim untuk keluarga (setting template): laki_laki / perempuan / semua, null = saldo lama.
  final String? familyBy;

  /// family_reason employee_type: tipe karyawan yang boleh klaim keluarga (mis. ["permanent"]).
  final List<String> familyTypes;

  /// Hak kamar per hari (rawat inap). Biaya kamar di atasnya → klaim di-prorate (hak / biaya kamar). Null = tanpa prorate.
  final num? plafonKamar;

  /// Hanya dari GET /get_medical_balance: false kalau jenis ini sedang tidak bisa diklaim.
  final bool eligible;

  /// gender · married · waiting (masa tunggu) · lifetime (mis. Frame tiap 3 tahun).
  final String? notEligibleReason;

  /// Tanggal mulai bisa diklaim lagi (waiting / lifetime).
  final DateTime? eligibleFrom;

  final String? id;
  final String? name;

  /// Plafon tahun berjalan dan yang sudah terpakai (termasuk klaim yang masih pending).
  final num? totalPlafon;
  final num? totalBiaya;
  final num? sisaPlafon;

  /// Persalinan oleh karyawan pria: hanya boleh untuk istri (bukan Self, bukan anak).
  final bool spouseOnly;
  final List<ExpenseType> expenses;

  factory ModelMedicalType.fromJson(Map<String, dynamic> json) => ModelMedicalType(
        id: asString(json['id']),
        name: json['medical_type'],
        totalPlafon: asNum(json['total_plafon']),
        totalBiaya: asNum(json['total_biaya']),
        sisaPlafon: asNum(json['sisa_plafon']),
        spouseOnly: json['spouse_only'] == true,
        expenses: (json['expense'] as List? ?? []).map((v) => ExpenseType.fromJson(v)).toList(),
        eligible: json['eligible'] != false,
        notEligibleReason: json['not_eligible_reason'],
        eligibleFrom: DateTime.tryParse(json['eligible_from']?.toString() ?? ''),
        plafonKamar: asNum(json['plafon_kamar']),
        allowSelf: json['allow_self'] != false,
        familyIds: (json['family_ids'] as List?)?.map((e) => e.toString()).toList(),
        familyReason: json['family_reason'],
        familyBy: json['family_by'],
        familyTypes: (json['family_types'] as List?)?.map((e) => e.toString()).toList() ?? const [],
        isTemplate: json['id_template_medical'] != null,
        batasHariKlaim: json.containsKey('batas_hari_klaim') ? asInt(json['batas_hari_klaim']) : 29,
        butuhHari: json['butuh_hari'] is bool ? json['butuh_hari'] as bool : null,
        butuhDiagnosa: json['butuh_diagnosa'] is bool ? json['butuh_diagnosa'] as bool : null,
        maxKlaim: asInt(json['max_klaim']),
        maxAnak: asInt(json['max_anak']),
        intervalBulan: asInt(json['interval_bulan']),
        superiorMissing: json['superior_missing'] == true,
      );

  /// Rawat inap (aplikasi lama: nama persis "Rawat Inap").
  bool get isInpatient => (name ?? '').trim().toLowerCase() == 'rawat inap';

  /// Meminta jumlah hari: rawat inap, atau API meminta (butuh_hari: ada batas expense per hari).
  bool get needsDays => isInpatient || (butuhHari ?? false);

  /// Meminta diagnosa: rawat jalan dan rawat inap (API lama tanpa butuh_diagnosa mewajibkannya untuk semua jenis).
  bool get needsDiagnosis => butuhDiagnosa ?? true;

  /// Meminta biaya kamar per hari: rawat inap, saldo lama maupun template. Di atas hak kamar ([plafonKamar], dari level
  /// karyawan) klaim diprorate.
  bool get needsRoomCost => isInpatient;
}

class ExpenseType {
  ExpenseType({this.id, this.name, this.maxAmount, this.tipeCap});

  final String? id;
  final String? name;

  /// Batas expense dari template: [maxAmount] per klaim ([tipeCap] per_claim) atau per hari (per_day); null = tanpa batas.
  final num? maxAmount;
  final String? tipeCap;

  factory ExpenseType.fromJson(Map<String, dynamic> json) =>
      ExpenseType(id: asString(json['id']), name: json['expense_name'], maxAmount: asNum(json['max_amount']), tipeCap: json['tipe_cap']);
}

/// Anggota keluarga dari GET /get_family_member.
class ModelFamily {
  ModelFamily({this.id, this.name, this.relation});

  final String? id;
  final String? name;
  final String? relation;

  factory ModelFamily.fromJson(Map<String, dynamic> json) => ModelFamily(id: asString(json['id']), name: json['nama_lengkap'], relation: json['hubungan']);

  /// Istri / suami (relasi sama dengan API get_family_member).
  bool get isSpouse => const ['istri', 'suami', 'suami/istri'].contains((relation ?? '').trim().toLowerCase());
}
