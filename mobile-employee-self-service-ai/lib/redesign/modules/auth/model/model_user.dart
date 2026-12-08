import 'package:hive/hive.dart';

/// Data user yang login. Disalin dari lib/model/user_model.dart (aplikasi lama).
/// typeId (0), nomor field dan nama box ('user_model') sengaja SAMA, supaya data login
/// lama tetap terbaca saat main.dart dipindah ke redesign. Jangan ubah nomor field.
class ModelUser extends HiveObject {
  static const String boxName = 'user_model';
  static Box<ModelUser> userBox() => Hive.box<ModelUser>(boxName);

  /// User yang sedang login, atau null.
  static ModelUser? get current => Hive.isBoxOpen(boxName) && userBox().isNotEmpty ? userBox().getAt(0) : null;

  int? id;
  String? nik;
  String? username;
  String? nama;
  String? email;
  String? tglBergabung;
  String? notificationId;
  String? kodeGroupPerusahaan;
  String? kodeWilayahPerusahaan;
  String? kodePerusahaan;
  String? namaPerusahaan;
  String? groupOrganisasi;
  String? kodeOrganisasi;
  String? namaOrganisasi;
  String? kodeJabatan;
  String? namaJabatan;
  String? kodeTingkatJabatan;
  String? namaTingkatJabatan;
  String? kodeLokasi;
  String? namaLokasi;
  String? bscRoles;
  String? noTelp;
  String? photo;

  ModelUser({
    this.id,
    this.nik,
    this.username,
    this.nama,
    this.email,
    this.tglBergabung,
    this.notificationId,
    this.kodeGroupPerusahaan,
    this.kodeWilayahPerusahaan,
    this.kodePerusahaan,
    this.namaPerusahaan,
    this.groupOrganisasi,
    this.kodeOrganisasi,
    this.namaOrganisasi,
    this.kodeJabatan,
    this.namaJabatan,
    this.kodeTingkatJabatan,
    this.namaTingkatJabatan,
    this.kodeLokasi,
    this.namaLokasi,
    this.bscRoles,
    this.noTelp,
    this.photo,
  });

  factory ModelUser.fromJson(Map<String, dynamic> json) => ModelUser(
        id: json['id'],
        nik: json['nik'],
        username: json['username'],
        nama: json['nama'],
        email: json['email'],
        noTelp: json['no_telp'],
        photo: json['photo'],
        tglBergabung: json['tgl_bergabung'],
        notificationId: json['notification_id'],
        kodeGroupPerusahaan: json['kode_group_perusahaan'],
        kodeWilayahPerusahaan: json['kode_wilayah_perusahaan'],
        kodePerusahaan: json['kode_perusahaan'],
        namaPerusahaan: json['nama_perusahaan'],
        // Login baru (database 2026) mengirim department/posisi; nama lama organisasi/jabatan tetap dibaca sebagai cadangan.
        groupOrganisasi: json['group_department'] ?? json['group_organisasi'],
        kodeOrganisasi: json['kode_department'] ?? json['kode_organisasi'],
        namaOrganisasi: json['nama_department'] ?? json['nama_organisasi'],
        kodeJabatan: json['kode_posisi'] ?? json['kode_jabatan'],
        namaJabatan: json['nama_posisi'] ?? json['nama_jabatan'],
        kodeTingkatJabatan: json['kode_tingkat_jabatan'],
        namaTingkatJabatan: json['nama_tingkat_jabatan'],
        kodeLokasi: json['kode_lokasi'],
        namaLokasi: json['nama_lokasi'],
        bscRoles: json['bsc_roles'],
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'nik': nik,
        'username': username,
        'nama': nama,
        'email': email,
        'no_telp': noTelp,
        'photo': photo,
        'tgl_bergabung': tglBergabung,
        'notification_id': notificationId,
        'kode_group_perusahaan': kodeGroupPerusahaan,
        'kode_wilayah_perusahaan': kodeWilayahPerusahaan,
        'kode_perusahaan': kodePerusahaan,
        'nama_perusahaan': namaPerusahaan,
        'group_organisasi': groupOrganisasi,
        'kode_organisasi': kodeOrganisasi,
        'nama_organisasi': namaOrganisasi,
        'kode_jabatan': kodeJabatan,
        'nama_jabatan': namaJabatan,
        'kode_tingkat_jabatan': kodeTingkatJabatan,
        'nama_tingkat_jabatan': namaTingkatJabatan,
        'kode_lokasi': kodeLokasi,
        'nama_lokasi': namaLokasi,
        'bsc_roles': bscRoles,
      };
}

/// Adapter Hive, ditulis tangan dari lib/model/user_model.g.dart supaya formatnya identik
/// (tanpa build_runner, jadi file generated aplikasi lama tidak ikut berubah).
class ModelUserAdapter extends TypeAdapter<ModelUser> {
  @override
  final int typeId = 0;

  @override
  ModelUser read(BinaryReader reader) {
    final numOfFields = reader.readByte();
    final f = <int, dynamic>{
      for (int i = 0; i < numOfFields; i++) reader.readByte(): reader.read(),
    };
    return ModelUser(
      id: f[0] as int?,
      nik: f[1] as String?,
      username: f[2] as String?,
      nama: f[3] as String?,
      email: f[4] as String?,
      tglBergabung: f[5] as String?,
      notificationId: f[6] as String?,
      kodeGroupPerusahaan: f[7] as String?,
      kodeWilayahPerusahaan: f[8] as String?,
      kodePerusahaan: f[9] as String?,
      namaPerusahaan: f[10] as String?,
      groupOrganisasi: f[11] as String?,
      kodeOrganisasi: f[12] as String?,
      namaOrganisasi: f[13] as String?,
      kodeJabatan: f[14] as String?,
      namaJabatan: f[15] as String?,
      kodeTingkatJabatan: f[16] as String?,
      namaTingkatJabatan: f[17] as String?,
      kodeLokasi: f[18] as String?,
      namaLokasi: f[19] as String?,
      bscRoles: f[20] as String?,
      noTelp: f[21] as String?,
      photo: f[22] as String?,
    );
  }

  @override
  void write(BinaryWriter writer, ModelUser obj) {
    final values = [
      obj.id, obj.nik, obj.username, obj.nama, obj.email, obj.tglBergabung, obj.notificationId,
      obj.kodeGroupPerusahaan, obj.kodeWilayahPerusahaan, obj.kodePerusahaan, obj.namaPerusahaan,
      obj.groupOrganisasi, obj.kodeOrganisasi, obj.namaOrganisasi, obj.kodeJabatan, obj.namaJabatan,
      obj.kodeTingkatJabatan, obj.namaTingkatJabatan, obj.kodeLokasi, obj.namaLokasi, obj.bscRoles,
      obj.noTelp, obj.photo,
    ];
    writer.writeByte(values.length);
    for (var i = 0; i < values.length; i++) {
      writer
        ..writeByte(i)
        ..write(values[i]);
    }
  }

  @override
  int get hashCode => typeId.hashCode;

  @override
  bool operator ==(Object other) => identical(this, other) || other is ModelUserAdapter && runtimeType == other.runtimeType && typeId == other.typeId;
}
