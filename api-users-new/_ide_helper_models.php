<?php

// @formatter:off
// phpcs:ignoreFile
/**
 * A helper file for your Eloquent Models
 * Copy the phpDocs from this file to the correct Model,
 * And remove them from this file, to prevent double declarations.
 *
 * @author Barry vd. Heuvel <barryvdh@gmail.com>
 */


namespace App\Models{
/**
 * Base for the user access tables. They live in their own database (ACCESS_DB_DATABASE, default hr_access),
 * reached through the "access" connection in config/database.php.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|AccessModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|AccessModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|AccessModel query()
 */
	class AccessModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property string $nik
 * @property string $nama
 * @property string $tanggal_lahir
 * @property string $tempat_lahir
 * @property string|null $tanggal_bergabung
 * @property string|null $tanggal_resign
 * @property string $jenis_kelamin
 * @property string $kode_status_pernikahan
 * @property string $kode_agama
 * @property string|null $kode_etnis
 * @property string $kewarganegaraan
 * @property string|null $email_kantor
 * @property string|null $email_pribadi
 * @property string|null $no_telp_01
 * @property string|null $no_telp_02
 * @property string|null $alamat_ktp
 * @property string|null $alamat_domisili
 * @property string|null $nomor_npwp
 * @property string|null $alamat_npwp
 * @property string|null $nik_superior_01
 * @property string|null $nik_superior_02
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property-read \App\Models\TrnRiwayatDetailPerusahaanModel|null $riwayat_detail_perusahaan
 * @property-read \App\Models\TrnRiwayatPosisiModel|null $riwayat_posisi
 * @property-read \App\Models\TrnRiwayatTingkatJabatanModel|null $riwayat_tingkat_jabatan
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereAlamatDomisili($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereAlamatKtp($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereAlamatNpwp($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereEmailKantor($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereEmailPribadi($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereJenisKelamin($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereKewarganegaraan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereKodeAgama($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereKodeEtnis($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereKodeStatusPernikahan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereNama($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereNik($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereNikSuperior01($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereNikSuperior02($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereNoTelp01($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereNoTelp02($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereNomorNpwp($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereTanggalBergabung($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereTanggalLahir($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereTanggalResign($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereTempatLahir($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel whereUpdatedBy($value)
 */
	class BiodataModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property string $kode
 * @property string $nama
 * @property string $kode_tipe_organisasi
 * @property string|null $parent
 * @property int|null $aktif
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property-read \App\Models\TipeOrganisasiModel $tipe_organisasi
 * @method static \Illuminate\Database\Eloquent\Builder|DepartmentModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|DepartmentModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|DepartmentModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|DepartmentModel whereAktif($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DepartmentModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DepartmentModel whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DepartmentModel whereKode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DepartmentModel whereKodeTipeOrganisasi($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DepartmentModel whereNama($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DepartmentModel whereParent($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DepartmentModel whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DepartmentModel whereUpdatedBy($value)
 */
	class DepartmentModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $kode_perusahaan
 * @property string $kode_lokasi
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property-read \App\Models\LokasiModel $lokasi
 * @property-read \App\Models\PerusahaanModel $perusahaan
 * @method static \Illuminate\Database\Eloquent\Builder|DetailPerusahaanModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|DetailPerusahaanModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|DetailPerusahaanModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|DetailPerusahaanModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DetailPerusahaanModel whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DetailPerusahaanModel whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DetailPerusahaanModel whereKodeLokasi($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DetailPerusahaanModel whereKodePerusahaan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DetailPerusahaanModel whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|DetailPerusahaanModel whereUpdatedBy($value)
 */
	class DetailPerusahaanModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @method static \Illuminate\Database\Eloquent\Builder|GrupBisnisModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|GrupBisnisModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|GrupBisnisModel query()
 */
	class GrupBisnisModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property string $kode
 * @property string $nama
 * @property string $kode_lokasi_grup
 * @property string $kode_tipe_lokasi
 * @property string $kode_kota
 * @property int $aktif
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @method static \Illuminate\Database\Eloquent\Builder|LokasiModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|LokasiModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|LokasiModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|LokasiModel whereAktif($value)
 * @method static \Illuminate\Database\Eloquent\Builder|LokasiModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|LokasiModel whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|LokasiModel whereKode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|LokasiModel whereKodeKota($value)
 * @method static \Illuminate\Database\Eloquent\Builder|LokasiModel whereKodeLokasiGrup($value)
 * @method static \Illuminate\Database\Eloquent\Builder|LokasiModel whereKodeTipeLokasi($value)
 * @method static \Illuminate\Database\Eloquent\Builder|LokasiModel whereNama($value)
 * @method static \Illuminate\Database\Eloquent\Builder|LokasiModel whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|LokasiModel whereUpdatedBy($value)
 */
	class LokasiModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $feature_id
 * @property string $kode
 * @property string $nama
 * @property int $aktif
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\MstFeature $feature
 * @method static \Illuminate\Database\Eloquent\Builder|MstAction newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstAction newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstAction query()
 * @method static \Illuminate\Database\Eloquent\Builder|MstAction whereAktif($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstAction whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstAction whereFeatureId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstAction whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstAction whereKode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstAction whereNama($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstAction whereUpdatedAt($value)
 */
	class MstAction extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property int $aktif
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstModule> $modules
 * @property-read int|null $modules_count
 * @method static \Illuminate\Database\Eloquent\Builder|MstApplication newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstApplication newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstApplication query()
 * @method static \Illuminate\Database\Eloquent\Builder|MstApplication whereAktif($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstApplication whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstApplication whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstApplication whereKode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstApplication whereNama($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstApplication whereUpdatedAt($value)
 */
	class MstApplication extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $module_id
 * @property string $kode
 * @property string $nama
 * @property int $aktif
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstAction> $actions
 * @property-read int|null $actions_count
 * @property-read \App\Models\MstModule $module
 * @method static \Illuminate\Database\Eloquent\Builder|MstFeature newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstFeature newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstFeature query()
 * @method static \Illuminate\Database\Eloquent\Builder|MstFeature whereAktif($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstFeature whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstFeature whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstFeature whereKode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstFeature whereModuleId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstFeature whereNama($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstFeature whereUpdatedAt($value)
 */
	class MstFeature extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $application_id
 * @property string $kode
 * @property string $nama
 * @property int $aktif
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\MstApplication $application
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstFeature> $features
 * @property-read int|null $features_count
 * @method static \Illuminate\Database\Eloquent\Builder|MstModule newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstModule newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstModule query()
 * @method static \Illuminate\Database\Eloquent\Builder|MstModule whereAktif($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstModule whereApplicationId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstModule whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstModule whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstModule whereKode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstModule whereNama($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstModule whereUpdatedAt($value)
 */
	class MstModule extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $nama
 * @property string|null $keterangan
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstAction> $actions
 * @property-read int|null $actions_count
 * @method static \Illuminate\Database\Eloquent\Builder|MstRole newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRole newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRole query()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRole whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstRole whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstRole whereKeterangan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstRole whereNama($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MstRole whereUpdatedAt($value)
 */
	class MstRole extends \Eloquent {}
}

namespace App\Models{
/**
 * @method static \Illuminate\Database\Eloquent\Builder|ParentModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ParentModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ParentModel query()
 */
	class ParentModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string|null $nik
 * @property string $name USERNAME - APP_NAME ex: contoh.user - Care or contoh.user - Informance
 * @property string|null $token
 * @property string|null $last_used_at
 * @property string|null $expires_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel whereExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel whereLastUsedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel whereNik($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel whereToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel whereUpdatedAt($value)
 */
	class PersonalAccessTokenModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property string $kode
 * @property string $nama
 * @property string $inisial
 * @property string $kode_grup_bisnis
 * @property int $aktif
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @method static \Illuminate\Database\Eloquent\Builder|PerusahaanModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PerusahaanModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PerusahaanModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|PerusahaanModel whereAktif($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PerusahaanModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PerusahaanModel whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PerusahaanModel whereInisial($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PerusahaanModel whereKode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PerusahaanModel whereKodeGrupBisnis($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PerusahaanModel whereNama($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PerusahaanModel whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PerusahaanModel whereUpdatedBy($value)
 */
	class PerusahaanModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property string $kode
 * @property string $nama
 * @property string|null $kode_tingkat_jabatan_awal
 * @property string|null $kode_tingkat_jabatan_akhir
 * @property int $aktif
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel whereAktif($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel whereKode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel whereKodeTingkatJabatanAkhir($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel whereKodeTingkatJabatanAwal($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel whereNama($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel whereUpdatedBy($value)
 */
	class PosisiModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property string $kode
 * @property string $nama
 * @property string $kode_grup_tingkat_jabatan
 * @property int $aktif
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @method static \Illuminate\Database\Eloquent\Builder|TingkatJabatanModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TingkatJabatanModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TingkatJabatanModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|TingkatJabatanModel whereAktif($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TingkatJabatanModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TingkatJabatanModel whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TingkatJabatanModel whereKode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TingkatJabatanModel whereKodeGrupTingkatJabatan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TingkatJabatanModel whereNama($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TingkatJabatanModel whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TingkatJabatanModel whereUpdatedBy($value)
 */
	class TingkatJabatanModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property string $kode
 * @property string $nama
 * @property int $aktif
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @method static \Illuminate\Database\Eloquent\Builder|TipeOrganisasiModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TipeOrganisasiModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TipeOrganisasiModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|TipeOrganisasiModel whereAktif($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TipeOrganisasiModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TipeOrganisasiModel whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TipeOrganisasiModel whereKode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TipeOrganisasiModel whereNama($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TipeOrganisasiModel whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TipeOrganisasiModel whereUpdatedBy($value)
 */
	class TipeOrganisasiModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $kode_department
 * @property string $kode_lokasi
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property-read \App\Models\DepartmentModel $department
 * @property-read \App\Models\LokasiModel $lokasi
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDepartmentModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDepartmentModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDepartmentModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDepartmentModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDepartmentModel whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDepartmentModel whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDepartmentModel whereKodeDepartment($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDepartmentModel whereKodeLokasi($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDepartmentModel whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDepartmentModel whereUpdatedBy($value)
 */
	class TrnDepartmentModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $id_trn_department
 * @property string $kode_posisi
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property-read \App\Models\PosisiModel $posisi
 * @property-read \App\Models\TrnDepartmentModel $trn_department
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPosisiModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPosisiModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPosisiModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPosisiModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPosisiModel whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPosisiModel whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPosisiModel whereIdTrnDepartment($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPosisiModel whereKodePosisi($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPosisiModel whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPosisiModel whereUpdatedBy($value)
 */
	class TrnPosisiModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $nik
 * @property int $id_detail_perusahaan
 * @property string $tanggal_awal
 * @property string|null $tanggal_akhir
 * @property string|null $tanggal_akhir_kontrak
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property-read \App\Models\DetailPerusahaanModel $detail_perusahaan
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatDetailPerusahaanModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatDetailPerusahaanModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatDetailPerusahaanModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatDetailPerusahaanModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatDetailPerusahaanModel whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatDetailPerusahaanModel whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatDetailPerusahaanModel whereIdDetailPerusahaan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatDetailPerusahaanModel whereNik($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatDetailPerusahaanModel whereTanggalAkhir($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatDetailPerusahaanModel whereTanggalAkhirKontrak($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatDetailPerusahaanModel whereTanggalAwal($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatDetailPerusahaanModel whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatDetailPerusahaanModel whereUpdatedBy($value)
 */
	class TrnRiwayatDetailPerusahaanModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $nik
 * @property int $id_posisi
 * @property string $tanggal_awal
 * @property string|null $tanggal_akhir
 * @property string|null $tanggal_akhir_kontrak
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property-read \App\Models\TrnPosisiModel $trn_posisi
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatPosisiModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatPosisiModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatPosisiModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatPosisiModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatPosisiModel whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatPosisiModel whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatPosisiModel whereIdPosisi($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatPosisiModel whereNik($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatPosisiModel whereTanggalAkhir($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatPosisiModel whereTanggalAkhirKontrak($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatPosisiModel whereTanggalAwal($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatPosisiModel whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatPosisiModel whereUpdatedBy($value)
 */
	class TrnRiwayatPosisiModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $nik
 * @property string $kode_tingkat_jabatan
 * @property string $tanggal_awal
 * @property string|null $tanggal_akhir
 * @property string|null $tanggal_akhir_kontrak
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property-read \App\Models\TingkatJabatanModel $tingkat_jabatan
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatTingkatJabatanModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatTingkatJabatanModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatTingkatJabatanModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatTingkatJabatanModel whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatTingkatJabatanModel whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatTingkatJabatanModel whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatTingkatJabatanModel whereKodeTingkatJabatan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatTingkatJabatanModel whereNik($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatTingkatJabatanModel whereTanggalAkhir($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatTingkatJabatanModel whereTanggalAkhirKontrak($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatTingkatJabatanModel whereTanggalAwal($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatTingkatJabatanModel whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TrnRiwayatTingkatJabatanModel whereUpdatedBy($value)
 */
	class TrnRiwayatTingkatJabatanModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTerminasiModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTerminasiModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTerminasiModel query()
 */
	class TrnTerminasiModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $nik
 * @property string $password
 * @property int $is_password_changed
 * @property string|null $remember_token
 * @property string|null $last_login_at
 * @property string|null $last_login_ip
 * @property int $is_ess_mobile
 * @property int $is_hris_web
 * @property int $aktif
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property-read \App\Models\BiodataModel $biodata
 * @method static \Illuminate\Database\Eloquent\Builder|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User query()
 * @method static \Illuminate\Database\Eloquent\Builder|User whereAktif($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereIsEssMobile($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereIsHrisWeb($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereIsPasswordChanged($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereLastLoginAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereLastLoginIp($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereNik($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereUpdatedBy($value)
 */
	class User extends \Eloquent {}
}

