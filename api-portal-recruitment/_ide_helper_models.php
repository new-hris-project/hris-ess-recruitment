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
 * @method static \Illuminate\Database\Eloquent\Builder|BaseModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BaseModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BaseModel query()
 */
	class BaseModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_batch_peserta in the psikotes database: a test session, with the tests (is_*) its participants take.
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\PesertaPsikotesModel> $peserta
 * @property-read int|null $peserta_count
 * @method static \Illuminate\Database\Eloquent\Builder|BatchPesertaModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BatchPesertaModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BatchPesertaModel query()
 */
	class BatchPesertaModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_biodata in the hr_master database.
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnTalentPoolModel> $blacklistedTalentPools
 * @property-read int|null $blacklisted_talent_pools_count
 * @property-read BiodataModel|null $superior01
 * @property-read BiodataModel|null $superior02
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BiodataModel query()
 */
	class BiodataModel extends \Eloquent {}
}

namespace App\Models{
/**
 * SAMPLE model: a table in this project's own database (talent_recruitment). Copy this shape for new models.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|ExampleModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ExampleModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ExampleModel query()
 */
	class ExampleModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_alasan in the talent_recruitment database: reasons for releasing or blacklisting a candidate.
 *
 * @property \App\Enums\AlasanKategori $kategori
 * @method static \Illuminate\Database\Eloquent\Builder|MstAlasanModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstAlasanModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstAlasanModel query()
 */
	class MstAlasanModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_dokumen in the talent_recruitment database: document types HR can ask a candidate for (KTP, KK, .
 *
 * ..).
 *
 * @property \App\Enums\DocumentSyarat $syarat
 * @method static \Illuminate\Database\Eloquent\Builder|MstDokumenModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstDokumenModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstDokumenModel query()
 */
	class MstDokumenModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_hubungan in the talent_recruitment database: relationship types (Ayah, Ibu, Suami, .
 *
 * ..).
 *
 * @method static \Illuminate\Database\Eloquent\Builder|MstHubunganModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstHubunganModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstHubunganModel query()
 */
	class MstHubunganModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_interview_kriteria in the talent_recruitment database: shared library of interview criteria.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|MstInterviewKriteriaModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstInterviewKriteriaModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstInterviewKriteriaModel query()
 */
	class MstInterviewKriteriaModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_interview_template in the talent_recruitment database: the criteria an interviewer scores and the rules they are
 * scored with (scale, scoring guide, recommendation thresholds, minimum note length, a weight per criterion). It is assigned
 * to PTKs and recruiters (one template each, mst_interview_template_ptk / _recruiter); one template is the default. An
 * interviewer gets the template of the PTK, else of the PTK's recruiter, else the default (forTalentRequest), and keeps a copy
 * of its rules and weights.
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstInterviewKriteriaModel> $kriteria
 * @property-read int|null $kriteria_count
 * @method static \Illuminate\Database\Eloquent\Builder|MstInterviewTemplateModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstInterviewTemplateModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstInterviewTemplateModel query()
 */
	class MstInterviewTemplateModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_kop_surat in the hr_master database: the letterhead of a company (one row per company). Address 1 and its city
 * are always there (the place of a letter and its reply address); the header shows the addresses only when
 * show_alamat_di_kop, else the company name alone.
 *
 * @property-read \App\Models\MstLogoPerusahaanModel|null $logo
 * @method static \Illuminate\Database\Eloquent\Builder|MstKopSuratModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstKopSuratModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstKopSuratModel query()
 */
	class MstKopSuratModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_lab in the talent_recruitment database: partner labs and clinics HR sends candidates to for the MCU.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|MstLabModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstLabModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstLabModel query()
 */
	class MstLabModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_logo_perusahaan in the hr_master database: a company logo as plain base64 (no data: prefix), used
 * by letterheads.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|MstLogoPerusahaanModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstLogoPerusahaanModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstLogoPerusahaanModel query()
 */
	class MstLogoPerusahaanModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_mcu_template_item in the talent_recruitment database: one examination of an MCU template, in order.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|MstMcuTemplateItemModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstMcuTemplateItemModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstMcuTemplateItemModel query()
 */
	class MstMcuTemplateItemModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_mcu_template in the talent_recruitment database: the examinations the MCU letter lists. Assigned like the interview
 * template: to PTKs and recruiters (one template each, mst_mcu_template_ptk / _recruiter), one template is the default. A
 * letter lists the template of the PTK, else of the PTK's recruiter, else the default (forTalentRequest), read when it is
 * generated.
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstMcuTemplateItemModel> $items
 * @property-read int|null $items_count
 * @method static \Illuminate\Database\Eloquent\Builder|MstMcuTemplateModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstMcuTemplateModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstMcuTemplateModel query()
 */
	class MstMcuTemplateModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_recruitment_cost in the talent_recruitment database: the recruitment cost items. The user sets the type the report
 * groups by, whether the item is required (blocks Pass of its step) and the step where it is typed.
 *
 * @property \App\Enums\RecruitmentCostType $tipe
 * @property \App\Enums\RecruitmentStep $input_proses
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentCostModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentCostModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentCostModel query()
 */
	class MstRecruitmentCostModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_recruitment_form_field in the talent_recruitment database: a field of a form section. kode_field = the answer key,
 * unique in the form. tipe = App\Support\RecruitmentFormCatalog::FIELD_TYPES; a choice field reads sumber_opsi or its own options.
 *
 * binding = the system column its answer also fills (catalog); sistem = a later step needs it, so it stays active and required.
 * kode: RFF + counter.
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstRecruitmentFormFieldOptionModel> $options
 * @property-read int|null $options_count
 * @property-read \App\Models\MstRecruitmentFormSectionModel|null $section
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormFieldModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormFieldModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormFieldModel query()
 */
	class MstRecruitmentFormFieldModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_recruitment_form_field_option in the talent_recruitment database: a manual option of a choice field. kode: RFO + counter.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormFieldOptionModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormFieldOptionModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormFieldOptionModel query()
 */
	class MstRecruitmentFormFieldOptionModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_recruitment_form in the talent_recruitment database: one candidate form of a form template, built from sections and
 * fields. jenis_form = which kind it is (App\Enums\CandidateForm: where its bound answers go and how its status is read), one form
 * per kind in a template; NULL = a custom form whose answers are only stored. kode: RFM + counter.
 *
 * @property \App\Enums\CandidateForm $jenis_form
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstRecruitmentFormSectionModel> $sections
 * @property-read int|null $sections_count
 * @property-read \App\Models\MstRecruitmentFormTemplateModel|null $template
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormModel query()
 */
	class MstRecruitmentFormModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_recruitment_form_section in the talent_recruitment database: a section of a candidate form. berulang = the candidate
 * adds rows (min_baris.
 *
 * .max_baris), binding = the repeatable group its rows fill (family, training, ...). tampilan table = every field
 * is a row and kolom the columns (the C&B current / expected). tampil_jika = {field, operator, nilai}. kode: RFS + counter.
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstRecruitmentFormFieldModel> $fields
 * @property-read int|null $fields_count
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormSectionModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormSectionModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormSectionModel query()
 */
	class MstRecruitmentFormSectionModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_recruitment_form_template in the talent_recruitment database: a set of candidate forms (mst_recruitment_form). A
 * recruitment template picks one (mst_recruitment_template.kode_form_template) and its steps use that set's forms. One template is
 * the default, preselected for new recruitment templates. kode: RFT + counter. Frozen once a candidate got one of its forms (HR
 * picked them): its forms' content can no longer change (duplicate it instead).
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstRecruitmentFormModel> $forms
 * @property-read int|null $forms_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstRecruitmentTemplateModel> $recruitmentTemplates
 * @property-read int|null $recruitment_templates_count
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormTemplateModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormTemplateModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentFormTemplateModel query()
 */
	class MstRecruitmentFormTemplateModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_recruitment_sla in the talent_recruitment database: the PTK lead time (working days) per hr_master location.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentSlaModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentSlaModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentSlaModel query()
 */
	class MstRecruitmentSlaModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_recruitment_template in the talent_recruitment database: a recruitment process. kode: RTP + counter, insert with
 * createWithKode(). Its steps are grouped in stages by urutan (the same number = parallel), each step with the forms the candidate
 * fills in there. Recruiters use it (mst_recruitment_template_recruiter); one template is the default, for recruiters without
 * their own. When HR picks a candidate, the template of the PTK (forTalentRequest: the one HR chose on the PTK, else its recruiter's,
 * else the default) is copied into the candidate's process, which stays fixed from then on. So a template can always be edited (the user's call, 2026-10-27).
 *
 * @property-read \App\Models\MstRecruitmentFormTemplateModel|null $formTemplate
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstRecruitmentTemplateStepFormModel> $forms
 * @property-read int|null $forms_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstRecruitmentTemplateRecruiterModel> $recruiters
 * @property-read int|null $recruiters_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstRecruitmentTemplateStepModel> $steps
 * @property-read int|null $steps_count
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentTemplateModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentTemplateModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentTemplateModel query()
 */
	class MstRecruitmentTemplateModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_recruitment_template_recruiter in the talent_recruitment database: a recruiter (nik) uses this template for the PTKs
 * assigned to them. One template per recruiter. kode: RTR + counter.
 *
 * @property-read \App\Models\MstRecruitmentTemplateModel|null $template
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentTemplateRecruiterModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentTemplateRecruiterModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentTemplateRecruiterModel query()
 */
	class MstRecruitmentTemplateRecruiterModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_recruitment_template_step_form in the talent_recruitment database: a form the candidate fills in at a template step.
 *
 * kode_form = the form of the template's form set; jenis_form is copied from it (NULL = custom form). kode: RTF + counter.
 *
 * @property \App\Enums\CandidateForm $jenis_form
 * @property-read \App\Models\MstRecruitmentFormModel|null $form
 * @property-read \App\Models\MstRecruitmentTemplateStepModel|null $step
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentTemplateStepFormModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentTemplateStepFormModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentTemplateStepFormModel query()
 */
	class MstRecruitmentTemplateStepFormModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_recruitment_template_step in the talent_recruitment database: a step of a template, in stage urutan. kode: RTS + counter.
 *
 * @property \App\Enums\RecruitmentStep $tahapan
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\MstRecruitmentTemplateStepFormModel> $forms
 * @property-read int|null $forms_count
 * @property-read \App\Models\MstRecruitmentTemplateModel|null $template
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentTemplateStepModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentTemplateStepModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstRecruitmentTemplateStepModel query()
 */
	class MstRecruitmentTemplateStepModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_sumber_kandidat in the talent_recruitment database: where HR found a candidate outside the job portal (LinkedIn, JobStreet, .
 *
 * ..).
 *
 * @method static \Illuminate\Database\Eloquent\Builder|MstSumberKandidatModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstSumberKandidatModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstSumberKandidatModel query()
 */
	class MstSumberKandidatModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_surat_perusahaan in the talent_recruitment database: what letters need about a company and nothing else keeps
 * (address, contact number, header, recruitment manager). One row per company, filled in by HR.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|MstSuratPerusahaanModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstSuratPerusahaanModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstSuratPerusahaanModel query()
 */
	class MstSuratPerusahaanModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_tanda_tangan in the talent_recruitment database: each user's last signature image, offered again at the next offering letter.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|MstTandaTanganModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstTandaTanganModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MstTandaTanganModel query()
 */
	class MstTandaTanganModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_opsi in the psikotes database: an answer option (text or image).
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SoalDetailPsikotesModel> $soalPsikotesDetail
 * @property-read int|null $soal_psikotes_detail_count
 * @method static \Illuminate\Database\Eloquent\Builder|OpsiPsikotesModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|OpsiPsikotesModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|OpsiPsikotesModel query()
 */
	class OpsiPsikotesModel extends \Eloquent {}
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
 * Table mst_pengukuran in the psikotes database: score thresholds and descriptions per personality aspect. No timestamps.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|PengukuranPsikotesModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PengukuranPsikotesModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PengukuranPsikotesModel query()
 */
	class PengukuranPsikotesModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PersonalAccessTokenModel query()
 */
	class PersonalAccessTokenModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_pertanyaan in the psikotes database: the question text or image a soal shows.
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SoalPsikotesModel> $soalPsikotes
 * @property-read int|null $soal_psikotes_count
 * @method static \Illuminate\Database\Eloquent\Builder|PertanyaanPsikotesModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PertanyaanPsikotesModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PertanyaanPsikotesModel query()
 */
	class PertanyaanPsikotesModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_peserta in the psikotes database: the psikotes account of one person (logs in by email; the user's call, 2026-10-29:
 * the email is the person). The account takes the tests in attempts (trn_psikotes_sesi): each holds the tests, schedule and
 * answers of one psikotes (a PTK, a retest, a batch). id_batch_peserta, kode_candidate, is_* and tanggal_* here are the old
 * single-psikotes columns, read only to make attempt 1 of an account without attempts.
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\PsikotesSesiModel> $attempts
 * @property-read int|null $attempts_count
 * @property-read \App\Models\BatchPesertaModel|null $batch
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnPsikotesModel> $trnPsikotes
 * @property-read int|null $trn_psikotes_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnPsikotesIsiModel> $trnPsikotesIsi
 * @property-read int|null $trn_psikotes_isi_count
 * @method static \Illuminate\Database\Eloquent\Builder|PesertaPsikotesModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PesertaPsikotesModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PesertaPsikotesModel query()
 */
	class PesertaPsikotesModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_posisi in the hr_master database (reference data, managed elsewhere).
 *
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PosisiModel query()
 */
	class PosisiModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_provinsi in the hr_master database (reference data, managed elsewhere).
 *
 * @method static \Illuminate\Database\Eloquent\Builder|ProvinsiModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ProvinsiModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ProvinsiModel query()
 */
	class ProvinsiModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_psikotes_sesi in the psikotes database: one attempt of a psikotes account (the user's call, 2026-10-29). A recruitment
 * attempt (kode_candidate, kode_ptk) holds the tests given (is_*) and the schedule itself; a batch attempt (id_batch_peserta)
 * reads them from its batch. The answers carry id_sesi; api-psikotes logs in on, and saves to, the account's latest attempt.
 *
 * @property-read \App\Models\BatchPesertaModel|null $batch
 * @property-read \App\Models\PesertaPsikotesModel|null $peserta
 * @method static \Illuminate\Database\Eloquent\Builder|PsikotesSesiModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PsikotesSesiModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|PsikotesSesiModel query()
 */
	class PsikotesSesiModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_soal_detail in the psikotes database: one option of a soal, with its kunci_jawaban.
 *
 * @property-read \App\Models\OpsiPsikotesModel|null $opsi
 * @property-read \App\Models\SoalPsikotesModel|null $soalPsikotes
 * @method static \Illuminate\Database\Eloquent\Builder|SoalDetailPsikotesModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|SoalDetailPsikotesModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|SoalDetailPsikotesModel query()
 */
	class SoalDetailPsikotesModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_soal in the psikotes database: a question of one test (kode_test), with its options in mst_soal_detail.
 *
 * @property-read \App\Models\PertanyaanPsikotesModel|null $pertanyaanPsikotes
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SoalDetailPsikotesModel> $soalPsikotesDetail
 * @property-read int|null $soal_psikotes_detail_count
 * @property-read \App\Models\TestTypePsikotesModel|null $testType
 * @method static \Illuminate\Database\Eloquent\Builder|SoalPsikotesModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|SoalPsikotesModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|SoalPsikotesModel query()
 */
	class SoalPsikotesModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_talent_request_rule in the talent_recruitment database: the PTK rule of one company (read-only here, edited in
 * api-hris). jumlah_approver people must approve a PTK; min_level_atas is how many grade-group letters above the requester a
 * person must be to count as an approver; min_grup_requester is the lowest grade group (A-J) that may request a PTK (only
 * api-employee-self-service uses it). A company without a row uses the defaults below.
 *
 * Same rule and defaults as App\Models\TalentRequestRuleModel in api-employee-self-service: change both together.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TalentRequestRuleModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TalentRequestRuleModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TalentRequestRuleModel query()
 */
	class TalentRequestRuleModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table mst_test_type in the psikotes database: the tests (CFIT1.
 *
 * .4, PAPI, ...) and their duration.
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SoalPsikotesModel> $soalPsikotes
 * @property-read int|null $soal_psikotes_count
 * @method static \Illuminate\Database\Eloquent\Builder|TestTypePsikotesModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TestTypePsikotesModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TestTypePsikotesModel query()
 */
	class TestTypePsikotesModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_applied_candidate in the talent_recruitment database. kode: ACAND + YYYYMM + 4-digit monthly counter.
 *
 * @property int|float $tahun_pengalaman
 * @property \App\Enums\AppliedCandidateStatus $status
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @property-read \App\Models\BiodataModel|null $createdByBiodata
 * @property-read \App\Models\PosisiModel|null $posisi
 * @property-read \App\Models\ProvinsiModel|null $provinsi
 * @property-read \App\Models\BiodataModel|null $updatedByBiodata
 * @method static \Illuminate\Database\Eloquent\Builder|TrnAppliedCandidateModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnAppliedCandidateModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnAppliedCandidateModel query()
 */
	class TrnAppliedCandidateModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_account in the talent_recruitment database: a candidate's Portal 2 login.
 *
 * Created and reset by HR here (CandidateAccountController); api-recruitment-login logs the candidate in and owns
 * the migration.
 *
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCandidatePersonalAccessTokenModel> $tokens
 * @property-read int|null $tokens_count
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateAccountModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateAccountModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateAccountModel query()
 */
	class TrnCandidateAccountModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_cnb_item in the talent_recruitment database: one line and side of a C&B form. kode_field is the template line
 * (App\Support\CnbFormDefinition), kode_komponen_gaji its payroll component, nama_komponen the line's name (the template label, or
 * the candidate's name for a repeatable "other" line).
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateCnbItemModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateCnbItemModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateCnbItemModel query()
 */
	class TrnCandidateCnbItemModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_cnb in the talent_recruitment database: the candidate's C&B form (header and take-home pay), one per
 * candidate; the lines are in trn_candidate_cnb_item and the pay slips in trn_candidate_cnb_payslip. Locked once submitted_at is
 * set, until HR rejects it.
 *
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCandidateCnbItemModel> $items
 * @property-read int|null $items_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCandidateCnbPayslipModel> $payslips
 * @property-read int|null $payslips_count
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateCnbModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateCnbModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateCnbModel query()
 */
	class TrnCandidateCnbModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_cnb_payslip in the talent_recruitment database: one of the candidate's pay slips (at most 3).
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateCnbPayslipModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateCnbPayslipModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateCnbPayslipModel query()
 */
	class TrnCandidateCnbPayslipModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_cost in the talent_recruitment database: one recruitment cost item of a candidate, with its amount.
 *
 * @property \App\Enums\RecruitmentStep $tahapan
 * @property \App\Enums\RecruitmentCostType $tipe
 * @property-read \App\Models\MstRecruitmentCostModel|null $item
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateCostModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateCostModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateCostModel query()
 */
	class TrnCandidateCostModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_detail in the talent_recruitment database: psychotest-step details, one row per candidate.
 *
 * @property \App\Enums\Gender $jenis_kelamin
 * @property \App\Enums\EducationLevel $jenjang
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateDetailModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateDetailModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateDetailModel query()
 */
	class TrnCandidateDetailModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_family in the talent_recruitment database.
 *
 * @property \App\Enums\Gender $jenis_kelamin
 * @property-read \App\Models\MstHubunganModel|null $hubungan
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateFamilyModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateFamilyModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateFamilyModel query()
 */
	class TrnCandidateFamilyModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_form_answer in the talent_recruitment database: a candidate's answer to one form field. baris = the row of a
 * repeatable section (0 otherwise), kolom = the column of a table section (current / expected), NULL otherwise. Bound answers are
 * also written to their system column; every answer is kept here.
 *
 * @property-read \App\Models\MstRecruitmentFormFieldModel|null $field
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateFormAnswerModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateFormAnswerModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateFormAnswerModel query()
 */
	class TrnCandidateFormAnswerModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_form in the talent_recruitment database: a form of a candidate's process and HR's last decision on it.
 *
 * The form's status is worked out by TrnCandidateModel::formStatus(), never stored. kode_form = the form definition
 * (mst_recruitment_form); jenis_form is copied from it, NULL for a custom form.
 *
 * @property \App\Enums\CandidateForm $jenis_form
 * @property \App\Enums\RecruitmentStep $tahapan
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @property-read \App\Models\MstRecruitmentFormModel|null $form
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateFormModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateFormModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateFormModel query()
 */
	class TrnCandidateFormModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_history in the talent_recruitment database: one entry of a candidate's timeline. Append-only.
 *
 * @property \App\Enums\CandidateAction $aksi
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateHistoryModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateHistoryModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateHistoryModel query()
 */
	class TrnCandidateHistoryModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_job_experience in the talent_recruitment database.
 *
 * @property string|null $tanggal_mulai
 * @property string|null $tanggal_selesai
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateJobExperienceModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateJobExperienceModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateJobExperienceModel query()
 */
	class TrnCandidateJobExperienceModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate in the talent_recruitment database. A row is HR's pick: the shortlisted applicant copied here.
 *
 * kode: CAND + YYYYMM + 4-digit monthly counter.
 *
 * @property int|float $tahun_pengalaman
 * @property \App\Enums\CandidateStatus $status
 * @property \App\Enums\RecruitmentStatus $status_rekrutmen
 * @property \App\Enums\CandidateStage $tahap
 * @property-read \App\Models\TrnCandidateAccountModel|null $account
 * @property-read \App\Models\MstAlasanModel|null $alasanWithdraw
 * @property-read \App\Models\TrnAppliedCandidateModel|null $appliedCandidate
 * @property-read \App\Models\TrnCandidateCnbModel|null $cnb
 * @property-read \App\Models\BiodataModel|null $createdByBiodata
 * @property-read \App\Models\TrnCandidateDetailModel|null $detail
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnDocumentAdministrationModel> $documentAdministrations
 * @property-read int|null $document_administrations_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCandidateFamilyModel> $families
 * @property-read int|null $families_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCandidateFormModel> $forms
 * @property-read int|null $forms_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnInterviewModel> $interviews
 * @property-read int|null $interviews_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCandidateJobExperienceModel> $jobExperiences
 * @property-read int|null $job_experiences_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnMcuModel> $mcus
 * @property-read int|null $mcus_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnOfferingModel> $offerings
 * @property-read int|null $offerings_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnOnboardingModel> $onboardings
 * @property-read int|null $onboardings_count
 * @property-read \App\Models\PosisiModel|null $posisi
 * @property-read \App\Models\ProvinsiModel|null $provinsi
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCandidateReferenceModel> $references
 * @property-read int|null $references_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCandidateScreeningReviewModel> $screeningReviews
 * @property-read int|null $screening_reviews_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCandidateStepModel> $steps
 * @property-read int|null $steps_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnTechnicalTestResultModel> $technicalTestResults
 * @property-read int|null $technical_test_results_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnTechnicalTestModel> $technicalTests
 * @property-read int|null $technical_tests_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCandidateTrainingModel> $trainings
 * @property-read int|null $trainings_count
 * @property-read \App\Models\BiodataModel|null $updatedByBiodata
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateModel query()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateModel screeningRejected(bool $rejected = true)
 */
	class TrnCandidateModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_personal_access_token in the talent_recruitment database. The client holds "id|token";
 * only the SHA-256 of token is stored. api-recruitment-login issues tokens; this project checks them on the Portal 2
 * routes (ResolvePortalCandidate).
 *
 * @property-read \App\Models\TrnCandidateAccountModel|null $account
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidatePersonalAccessTokenModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidatePersonalAccessTokenModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidatePersonalAccessTokenModel query()
 */
	class TrnCandidatePersonalAccessTokenModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_psikotes in the talent_recruitment database: the psikotes attempt a candidate's Psychotest step uses: one made
 * for this candidate, or (digunakan_ulang) the email's latest attempt from another PTK / batch the recruiter chose to use.
 *
 * id_sesi_sebelumnya: the attempt used before, for cancelling a retest that has no answers yet.
 *
 * @property-read \App\Models\PsikotesSesiModel|null $sesi
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidatePsikotesModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidatePsikotesModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidatePsikotesModel query()
 */
	class TrnCandidatePsikotesModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_reference in the talent_recruitment database.
 *
 * @property-read \App\Models\MstHubunganModel|null $hubungan
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateReferenceModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateReferenceModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateReferenceModel query()
 */
	class TrnCandidateReferenceModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_screening_review in the talent_recruitment database: HR's Pass on screening, waiting for one of the PTK's
 * users (creator, approvers) to approve or reject it in MSS. The first decision wins (spec 2026-11-04-screening-user-approval).
 *
 * @property \App\Enums\ScreeningReviewStatus $status
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCandidateScreeningReviewerModel> $reviewers
 * @property-read int|null $reviewers_count
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateScreeningReviewModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateScreeningReviewModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateScreeningReviewModel query()
 */
	class TrnCandidateScreeningReviewModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_screening_reviewer in the talent_recruitment database: who may decide a screening review, stored when HR
 * passed screening. peran requester = the PTK creator (also when they are one of its approvers), approver = a PTK approver.
 *
 * @property-read \App\Models\TrnCandidateScreeningReviewModel|null $review
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateScreeningReviewerModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateScreeningReviewerModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateScreeningReviewerModel query()
 */
	class TrnCandidateScreeningReviewerModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_step in the talent_recruitment database: one step of a candidate's process, copied from the PTK's recruitment
 * template when HR picked the candidate. urutan is the stage. hasil is HR's decision on a step without a table of its own.
 *
 * @property \App\Enums\RecruitmentStep $tahapan
 * @property \App\Enums\StepProgress $hasil
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateStepModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateStepModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateStepModel query()
 */
	class TrnCandidateStepModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_candidate_training in the talent_recruitment database.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateTrainingModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateTrainingModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCandidateTrainingModel query()
 */
	class TrnCandidateTrainingModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_cnb_proposal_benefit in the talent_recruitment database: a benefit row of a C&B proposal version, a benefit line of the
 * candidate's C&B form template (kode_field, urutan) or a free row payroll added (nama), filled as cnb_isian with an answer per side
 * {jumlah, ya_tidak, hari, tenor_tahun, keterangan}.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalBenefitModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalBenefitModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalBenefitModel query()
 */
	class TrnCnbProposalBenefitModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_cnb_proposal_history in the talent_recruitment database: one step of a C&B proposal's approval (kirim, setujui, minta_revisi).
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalHistoryModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalHistoryModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalHistoryModel query()
 */
	class TrnCnbProposalHistoryModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_cnb_proposal_item in the talent_recruitment database: one payroll component on one side (current / proposal) of a C&B proposal version.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalItemModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalItemModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalItemModel query()
 */
	class TrnCnbProposalItemModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_cnb_proposal_koreksi in the talent_recruitment database: one correction payroll made to a line of the candidate's C&B
 * form (pindah / ubah / abaikan), applied by Generate (CnbProposalGenerator). Only corrected lines have a row.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalKoreksiModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalKoreksiModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalKoreksiModel query()
 */
	class TrnCnbProposalKoreksiModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_cnb_proposal in the talent_recruitment database: one version of the C&B proposal (payroll's proposal for a candidate).
 *
 * A candidate has many rows (spec 2026-11-12-cnb-proposal-versions-design.md); a row is never overwritten once an offer letter version
 * that was submitted to VP HR points at it (locked), payroll duplicates it instead. hasil is everything the calculation produced,
 * written at save time: the finished sheet, the CURRENT and PROPOSAL values, the formulas and names. dihitung_at null = not calculated.
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCnbProposalBenefitModel> $benefits
 * @property-read int|null $benefits_count
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCnbProposalHistoryModel> $history
 * @property-read int|null $history_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnCnbProposalItemModel> $items
 * @property-read int|null $items_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnOfferingProposalModel> $offeringProposals
 * @property-read int|null $offering_proposals_count
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnCnbProposalModel query()
 */
	class TrnCnbProposalModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_document_administration_item in the talent_recruitment database: one document of a request; an optional
 * one (wajib false) never holds the step back.
 *
 * The file path stays hidden: the file is served only through the download endpoints.
 *
 * @property \App\Enums\DocumentStatus $status
 * @property-read \App\Models\TrnDocumentAdministrationModel|null $administration
 * @property-read \App\Models\MstDokumenModel|null $dokumen
 * @property-read bool $has_file
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDocumentAdministrationItemModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDocumentAdministrationItemModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDocumentAdministrationItemModel query()
 */
	class TrnDocumentAdministrationItemModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_document_administration in the talent_recruitment database: the documents a candidate uploads, opened from
 * their Administration Form template (TrnCandidateModel::openDocumentAdministration). It passes by itself once every required
 * document is approved, and fails only when HR says so. alasan_gagal is internal.
 *
 * @property \App\Enums\DocumentAdministrationStatus $status
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnDocumentAdministrationItemModel> $items
 * @property-read int|null $items_count
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDocumentAdministrationModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDocumentAdministrationModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnDocumentAdministrationModel query()
 */
	class TrnDocumentAdministrationModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_interview_form_review in the talent_recruitment database: every approve / reject of a user interview form by its
 * reviewer (the reason is required on a reject), kept as the history of the review (the current state is on the form filler's
 * trn_interview_interviewer row).
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnInterviewFormReviewModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnInterviewFormReviewModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnInterviewFormReviewModel query()
 */
	class TrnInterviewFormReviewModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_interview_interviewer in the talent_recruitment database.
 *
 * The primary key is (kode_interview, nik); Eloquent has no composite keys, so saving is scoped by both columns.
 *
 * @property \App\Enums\InterviewerRole $peran
 * @property \App\Enums\InterviewRecommendation $rekomendasi
 * @property-read \App\Models\BiodataModel|null $biodata
 * @property-read string|null $form_link
 * @property-read string|null $form_link_expires_at
 * @property-read float|null $rata_rata
 * @property-read string|null $rekomendasi_aturan
 * @property-read string|null $review_link
 * @property-read \App\Models\TrnInterviewModel|null $interview
 * @method static \Illuminate\Database\Eloquent\Builder|TrnInterviewInterviewerModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnInterviewInterviewerModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnInterviewInterviewerModel query()
 */
	class TrnInterviewInterviewerModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_interview in the talent_recruitment database: one interview session (joint or separate).
 *
 * @property \App\Enums\InterviewStatus $status
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @property-read string|null $metode
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnInterviewInterviewerModel> $interviewers
 * @property-read int|null $interviewers_count
 * @property-read TrnInterviewModel|null $previous
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnInterviewScoreModel> $scores
 * @property-read int|null $scores_count
 * @method static \Illuminate\Database\Eloquent\Builder|TrnInterviewModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnInterviewModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnInterviewModel query()
 */
	class TrnInterviewModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_interview_score in the talent_recruitment database: one row per interviewer per chosen criterion.
 *
 * @property-read \App\Models\MstInterviewKriteriaModel|null $kriteria
 * @method static \Illuminate\Database\Eloquent\Builder|TrnInterviewScoreModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnInterviewScoreModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnInterviewScoreModel query()
 */
	class TrnInterviewScoreModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_job_vacancy in the talent_recruitment database: the vacancy of a PTK (ESS talent request). The row exists
 * from the moment a recruiter is assigned; it is posted when posted_at is set.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnJobVacancyModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnJobVacancyModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnJobVacancyModel query()
 */
	class TrnJobVacancyModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_mcu in the talent_recruitment database: a medical check-up HR schedules for a candidate.
 *
 * HR picks the lab (kode_lab, mst_lab) and records its result; an unfit MCU can get a second opinion, a new row pointing at it.
 * The report path stays hidden: the file is served only through the download endpoint.
 *
 * @property \App\Enums\McuResult $hasil
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @property-read bool $has_report
 * @property-read \App\Models\MstLabModel|null $lab
 * @property-read TrnMcuModel|null $sebelumnya
 * @method static \Illuminate\Database\Eloquent\Builder|TrnMcuModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnMcuModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnMcuModel query()
 */
	class TrnMcuModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_offering in the talent_recruitment database: one offering attempt. It holds the versions of the offer (the
 * candidate's C&B form belongs to the candidate: TrnCandidateCnbModel). It passes when HR approves the signed letter.
 *
 * @property \App\Enums\OfferingStatus $status
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnOfferingProposalModel> $proposals
 * @property-read int|null $proposals_count
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOfferingModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOfferingModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOfferingModel query()
 */
	class TrnOfferingModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_offering_proposal_allowance in the talent_recruitment database: an "Other Allowance" of a version.
 *
 * jenis negosiasi = the letter's item 12 (negotiated), mapping = A.5 (by grade, location or status).
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOfferingProposalAllowanceModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOfferingProposalAllowanceModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOfferingProposalAllowanceModel query()
 */
	class TrnOfferingProposalAllowanceModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_offering_proposal_history in the talent_recruitment database: one action on a version.
 *
 * @property \App\Enums\OfferingAction $aksi
 * @property-read \App\Models\MstAlasanModel|null $alasan
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOfferingProposalHistoryModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOfferingProposalHistoryModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOfferingProposalHistoryModel query()
 */
	class TrnOfferingProposalHistoryModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_offering_proposal in the talent_recruitment database: one version of an offer, which is also the offer
 * letter's content. created_by is "Offered by" on the letter. File paths stay hidden.
 *
 * @property \App\Enums\OfferingProposalStatus $status
 * @property \App\Enums\SignedStatus $signed_status
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnOfferingProposalAllowanceModel> $allowances
 * @property-read int|null $allowances_count
 * @property-read \App\Models\TrnCnbProposalModel|null $cnbProposal
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnOfferingProposalHistoryModel> $history
 * @property-read int|null $history_count
 * @property-read \App\Models\TrnOfferingModel|null $offering
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOfferingProposalModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOfferingProposalModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOfferingProposalModel query()
 */
	class TrnOfferingProposalModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_onboarding in the talent_recruitment database: one onboarding attempt of a candidate whose offer was signed.
 *
 * C&B checks the join date and presses Posting (the NIK is fixed); HR issues the PKWT/PKWTT letter.
 *
 * @property \App\Enums\OnboardingStatus $status
 * @property-read \App\Models\MstAlasanModel|null $alasan
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @property-read \App\Models\TrnOfferingModel|null $offering
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOnboardingModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOnboardingModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnOnboardingModel query()
 */
	class TrnOnboardingModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_psikotes_detail_isi in the psikotes database: the value filled in for a trn_psikotes_isi answer.
 *
 * @property-read \App\Models\SoalDetailPsikotesModel|null $soalPsikotesDetail
 * @property-read \App\Models\TrnPsikotesIsiModel|null $trnPsikotesIsi
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPsikotesDetailIsiModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPsikotesDetailIsiModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPsikotesDetailIsiModel query()
 */
	class TrnPsikotesDetailIsiModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_psikotes_detail in the psikotes database: an option picked for a trn_psikotes answer.
 *
 * @property-read \App\Models\SoalDetailPsikotesModel|null $soalPsikotesDetail
 * @property-read \App\Models\TrnPsikotesModel|null $trnPsikotes
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPsikotesDetailModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPsikotesDetailModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPsikotesDetailModel query()
 */
	class TrnPsikotesDetailModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_psikotes_isi in the psikotes database: a participant's answer to a fill-in question (IST, Kraepelin).
 *
 * @property-read \App\Models\PesertaPsikotesModel|null $peserta
 * @property-read \App\Models\SoalPsikotesModel|null $soalPsikotes
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnPsikotesDetailIsiModel> $trnPsikotesDetail
 * @property-read int|null $trn_psikotes_detail_count
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPsikotesIsiModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPsikotesIsiModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPsikotesIsiModel query()
 */
	class TrnPsikotesIsiModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_psikotes in the psikotes database: a participant's answer to a choice question (options picked in trn_psikotes_detail).
 *
 * @property-read \App\Models\PesertaPsikotesModel|null $peserta
 * @property-read \App\Models\SoalPsikotesModel|null $soalPsikotes
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TrnPsikotesDetailModel> $trnPsikotesDetail
 * @property-read int|null $trn_psikotes_detail_count
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPsikotesModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPsikotesModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnPsikotesModel query()
 */
	class TrnPsikotesModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_talent_pool in the talent_recruitment database: one row per released or blacklisted candidate.
 *
 * id: TP + YYYYMM + 4-digit monthly counter.
 * Blacklisted means blacklisted_at is not null. The blacklist follows the person: the same email, or the same
 * KTP number + birth date (both must be known). Blacklisting and un-blacklisting apply to every row that matches the row
 * they start from, one hop and not transitively (see ofPerson()).
 *
 * @property-read \App\Models\MstAlasanModel|null $alasan
 * @property-read \App\Models\BiodataModel|null $blacklistedByBiodata
 * @property-read \App\Models\BiodataModel|null $createdByBiodata
 * @property-read \App\Models\BiodataModel|null $updatedByBiodata
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentPoolModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentPoolModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentPoolModel query()
 */
	class TrnTalentPoolModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_talent_request_approver: who may approve a PTK, a snapshot taken when the PTK is created.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentRequestApproverModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentRequestApproverModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentRequestApproverModel query()
 */
	class TrnTalentRequestApproverModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_talent_request_bahasa: the languages a PTK asks for, with the written and spoken level.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentRequestBahasaModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentRequestBahasaModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentRequestBahasaModel query()
 */
	class TrnTalentRequestBahasaModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_talent_request_history in the talent_recruitment database: one changed field of a PTK. Append-only.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentRequestHistoryModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentRequestHistoryModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentRequestHistoryModel query()
 */
	class TrnTalentRequestHistoryModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_talent_request (PTK) in the talent_recruitment database. Created here (POST /talent-requests); approved and
 * cancelled in api-employee-self-service. kode: PTK + YYYYMM + 4-digit monthly counter, insert with createWithKode().
 *
 * Reads go through App\Support\TalentRequest.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentRequestModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentRequestModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTalentRequestModel query()
 */
	class TrnTalentRequestModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_technical_test in the talent_recruitment database: a test HR assigns to a candidate.
 *
 * The candidate uploads a .zip answer through Portal 2 before the deadline; the named assessor scores it.
 * File paths stay hidden: the files are served only through the download endpoints.
 *
 * @property \App\Enums\TechnicalTestStatus $status
 * @property-read \App\Models\BiodataModel|null $assessor
 * @property-read \App\Models\TrnCandidateModel|null $candidate
 * @property-read bool $has_brief
 * @property-read bool $has_jawaban
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTechnicalTestModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTechnicalTestModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTechnicalTestModel query()
 */
	class TrnTechnicalTestModel extends \Eloquent {}
}

namespace App\Models{
/**
 * Table trn_technical_test_result in the talent_recruitment database: one result file of a candidate's technical test, uploaded by
 * HR (disk technical_test_result, folder per candidate). The path stays hidden: the file is served through the file endpoint.
 *
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTechnicalTestResultModel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTechnicalTestResultModel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TrnTechnicalTestResultModel query()
 */
	class TrnTechnicalTestResultModel extends \Eloquent {}
}

namespace App\Models{
/**
 * @method static \Illuminate\Database\Eloquent\Builder|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User query()
 */
	class User extends \Eloquent {}
}

