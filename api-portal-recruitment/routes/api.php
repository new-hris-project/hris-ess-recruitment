<?php

use App\Http\Controllers\AppliedCandidateController;
use App\Http\Controllers\ApplyController;
use App\Http\Controllers\AtasanController;
use App\Http\Controllers\InternalEquityController;
use App\Http\Controllers\CandidateAccountController;
use App\Http\Controllers\CnbApprovalController;
use App\Http\Controllers\ContractLetterController;
use App\Http\Controllers\CnbProposalController;
use App\Http\Controllers\CandidateController;
use App\Http\Controllers\CandidateDatabaseController;
use App\Http\Controllers\CandidateDetailController;
use App\Http\Controllers\CandidateFormController;
use App\Http\Controllers\CandidatePsikotesController;
use App\Http\Controllers\CandidateFamilyController;
use App\Http\Controllers\CandidateCostController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\MstRecruitmentCostController;
use App\Http\Controllers\InternalScreeningReviewController;
use App\Http\Controllers\CandidateHistoryController;
use App\Http\Controllers\CandidateIdentityController;
use App\Http\Controllers\CandidateJobExperienceController;
use App\Http\Controllers\CandidateReferenceController;
use App\Http\Controllers\CandidateStepController;
use App\Http\Controllers\CandidateTrainingController;
use App\Http\Controllers\DocumentAdministrationController;
use App\Http\Controllers\InterviewController;
use App\Http\Controllers\InterviewerController;
use App\Http\Controllers\InterviewInterviewerController;
use App\Http\Controllers\InterviewKriteriaController;
use App\Http\Controllers\InterviewScoreController;
use App\Http\Controllers\InterviewTemplateController;
use App\Http\Controllers\JobVacancyController;
use App\Http\Controllers\KaryawanController;
use App\Http\Controllers\LokasiController;
use App\Http\Controllers\McuController;
use App\Http\Controllers\McuTemplateController;
use App\Http\Controllers\MstAlasanController;
use App\Http\Controllers\MstDokumenController;
use App\Http\Controllers\MstHubunganController;
use App\Http\Controllers\MstSumberKandidatController;
use App\Http\Controllers\MstLabController;
use App\Http\Controllers\BpjsKesTambahanController;
use App\Http\Controllers\CandidateCnbController;
use App\Http\Controllers\OfferingController;
use App\Http\Controllers\OfferingLetterController;
use App\Http\Controllers\OfferingProposalController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PortalStatusController;
use App\Http\Controllers\PosisiController;
use App\Http\Controllers\PublicInterviewFormController;
use App\Http\Controllers\PublicInterviewReviewController;
use App\Http\Controllers\PublicJobController;
use App\Http\Controllers\PublicMasterController;
use App\Http\Controllers\PortalDocumentAdministrationController;
use App\Http\Controllers\PortalCnbController;
use App\Http\Controllers\PortalOfferingController;
use App\Http\Controllers\PortalMcuController;
use App\Http\Controllers\PortalTechnicalTestController;
use App\Http\Controllers\TalentRequestController;
use App\Http\Controllers\RecruitmentDashboardController;
use App\Http\Controllers\RecruitmentSlaController;
use App\Http\Controllers\TipeKaryawanController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PortalProcessController;
use App\Http\Controllers\RecruitmentFormController;
use App\Http\Controllers\RecruitmentFormTemplateController;
use App\Http\Controllers\RecruitmentTemplateController;
use App\Http\Controllers\PesertaPsikotesController;
use App\Http\Controllers\PsikotesController;
use App\Http\Controllers\PsikotesScoreController;
use App\Http\Controllers\ShortlistController;
use App\Http\Controllers\StrukturOrganisasiController;
use App\Http\Controllers\SuratPerusahaanController;
use App\Http\Controllers\TalentPoolController;
use App\Http\Controllers\TechnicalTestController;
use App\Http\Controllers\TechnicalTestResultController;
use Illuminate\Support\Facades\Route;
use Carbon\Carbon;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group (prefix: /api).
|
*/

// numeric ids of the candidate detail groups (families, trainings, ...) and of requested documents
Route::pattern('id', '[0-9]+');
Route::pattern('item', '[0-9]+');
Route::pattern('payslip', '[0-9]+');

Route::get('/', function () {
	$format = 'Y-m-d H:i:s.u\Z';
	$utc = gmdate($format);
	$date = Carbon::parse($utc)->setTimezone('Asia/Jakarta')->toDateTimeString();

	return "$date";
});

Route::middleware(['corsAuth', 'captureUA'])->group(function () {

	//// public routes (no token needed)

	#### Applying ####
	Route::post('apply', [ApplyController::class, 'store'])->middleware('throttle:apply');

	#### The schedule, curled every minute by the host's cron (header X-Cron-Key) ####
	Route::post('cron/run', [CronController::class, 'run']);

	#### MSS's screening approvals, called by api-employee-self-service (header X-Internal-Key + the employee's nik), plain JSON ####
	Route::prefix('internal/screening-reviews')->middleware('internalKey')->group(function () {
		Route::get('/', [InternalScreeningReviewController::class, 'index']);
		Route::get('{id}', [InternalScreeningReviewController::class, 'show'])->whereNumber('id');
		Route::get('{id}/cv', [InternalScreeningReviewController::class, 'cv'])->whereNumber('id');
		Route::post('{id}/approve', [InternalScreeningReviewController::class, 'approve'])->whereNumber('id');
		Route::post('{id}/reject', [InternalScreeningReviewController::class, 'reject'])->whereNumber('id');
	});

	#### The same screening approvals, called by the ESS app itself (its own ess_mobile token; the NIK comes from the token), plain JSON ####
	Route::prefix('mss/screening-reviews')->middleware('validateEssBearerToken')->group(function () {
		Route::get('/', [InternalScreeningReviewController::class, 'index']);
		Route::get('{id}', [InternalScreeningReviewController::class, 'show'])->whereNumber('id');
		Route::get('{id}/cv', [InternalScreeningReviewController::class, 'cv'])->whereNumber('id');
		Route::post('{id}/approve', [InternalScreeningReviewController::class, 'approve'])->whereNumber('id');
		Route::post('{id}/reject', [InternalScreeningReviewController::class, 'reject'])->whereNumber('id');
	});

	#### Public job vacancies (the career site), plain JSON ####
	Route::middleware('throttle:120,1')->group(function () {
		Route::get('jobs', [PublicJobController::class, 'index']);
		Route::get('jobs/{jobId}', [PublicJobController::class, 'show'])->where('jobId', 'JOB-[0-9]+');
		// the domicile options of the application form
		Route::get('provinsi', [PublicMasterController::class, 'provinsi']);
		// the last-position options of the application form (search, at most 30)
		Route::get('posisi', [PublicMasterController::class, 'posisi']);
		// the "how did you hear about us" options of the application form
		Route::get('source-info', [PublicMasterController::class, 'sourceInfo']);
	});

	#### The user interview form behind a link, without login (web-career /interview-form/{token}), plain JSON ####
	Route::prefix('interview-form/{token}')->where(['token' => '[A-Za-z0-9]{32,64}'])->group(function () {
		Route::get('/', [PublicInterviewFormController::class, 'show'])->middleware('throttle:60,1');
		// the NIK check: few tries a minute
		Route::post('open', [PublicInterviewFormController::class, 'open'])->middleware('throttle:10,1');
		Route::post('submit', [PublicInterviewFormController::class, 'submit'])->middleware('throttle:10,1');
	});

	#### The review of the user interview form behind a link, without login (web-career /interview-review/{token}), plain JSON ####
	Route::prefix('interview-review/{token}')->where(['token' => '[A-Za-z0-9]{32,64}'])->group(function () {
		Route::get('/', [PublicInterviewReviewController::class, 'show'])->middleware('throttle:60,1');
		Route::post('open', [PublicInterviewReviewController::class, 'open'])->middleware('throttle:10,1');
		// the approver corrects the user report before deciding (UAT 2026-11-30)
		Route::post('save', [PublicInterviewReviewController::class, 'save'])->middleware('throttle:20,1');
		Route::post('approve', [PublicInterviewReviewController::class, 'approve'])->middleware('throttle:10,1');
		Route::post('reject', [PublicInterviewReviewController::class, 'reject'])->middleware('throttle:10,1');
	});

	#### Portal 2: the candidate's own pages, with a candidate login token from api-recruitment-login ####
	Route::prefix('portal')->middleware('portalCandidate')->group(function () {
		Route::get('/', [PortalController::class, 'show']);
		Route::post('submit', [PortalController::class, 'submit']);
		Route::put('detail', [CandidateDetailController::class, 'update']);

		Route::apiResource('families', CandidateFamilyController::class)->parameters(['families' => 'id']);
		Route::apiResource('trainings', CandidateTrainingController::class)->parameters(['trainings' => 'id']);
		Route::apiResource('job-experiences', CandidateJobExperienceController::class)->parameters(['job-experiences' => 'id']);
		Route::apiResource('references', CandidateReferenceController::class)->parameters(['references' => 'id']);

		// read-only, so the submit lock never blocks it
		Route::get('mcus', [PortalMcuController::class, 'index']);
	});

	// the candidate's process and the forms sent back by HR (not blocked by the application form's submit lock)
	Route::prefix('portal')->middleware('portalCandidate:unlocked')->group(function () {
		Route::get('process', [PortalProcessController::class, 'show']);
		Route::post('forms/{jenisForm}/submit', [PortalProcessController::class, 'submit']);
		// what web-career reads (spec 2026-10-22-portal-candidate-endpoints-design.md)
		Route::get('status', [PortalStatusController::class, 'show']);
		Route::get('notifications', [PortalStatusController::class, 'notifications']);
		Route::post('withdraw', [PortalStatusController::class, 'withdraw']);
		Route::get('masters', [PortalStatusController::class, 'masters']);
		Route::get('masters/{list}', [PortalStatusController::class, 'search']);
		Route::get('mcus/{id}/letter', [PortalMcuController::class, 'letter'])->where('id', '[0-9]+');
	});

	// technical tests stay open after the profile form is submitted
	Route::prefix('portal/technical-tests')->middleware('portalCandidate:unlocked')->group(function () {
		Route::get('/', [PortalTechnicalTestController::class, 'index']);
		Route::get('{id}/brief', [PortalTechnicalTestController::class, 'brief']);
		Route::post('{id}/answer', [PortalTechnicalTestController::class, 'answer']);
	});

	// document uploads stay open after the profile form is submitted
	Route::prefix('portal/document-administrations')->middleware('portalCandidate:unlocked')->group(function () {
		Route::get('/', [PortalDocumentAdministrationController::class, 'index']);
		Route::post('{id}/documents/{item}/upload', [PortalDocumentAdministrationController::class, 'upload']);
		Route::put('{id}/documents/{item}/data', [PortalDocumentAdministrationController::class, 'saveData']);
		Route::get('{id}/documents/{item}/file', [PortalDocumentAdministrationController::class, 'file']);
	});

	// the C&B form (a template form, open with its step) stays open after the profile form is submitted
	Route::prefix('portal/cnb')->middleware('portalCandidate:unlocked')->group(function () {
		Route::get('/', [PortalCnbController::class, 'show']);
		Route::put('/', [PortalCnbController::class, 'save']);
		Route::post('submit', [PortalCnbController::class, 'submit']);
		Route::post('payslips', [PortalCnbController::class, 'uploadPayslip']);
		Route::delete('payslips/{id}', [PortalCnbController::class, 'deletePayslip']);
		Route::get('payslips/{id}/file', [PortalCnbController::class, 'payslipFile'])->where('id', '[0-9]+');
	});

	// the offer letter stays open after the profile form is submitted
	Route::prefix('portal/offering')->middleware('portalCandidate:unlocked')->group(function () {
		Route::get('/', [PortalOfferingController::class, 'show']);
		Route::get('letter', [PortalOfferingController::class, 'letter']);
		Route::post('signed', [PortalOfferingController::class, 'uploadSigned']);
		Route::get('signed', [PortalOfferingController::class, 'signed']);
	});

	//// need login first or token to hit
	Route::middleware(['validateBearerToken', 'recruiter.owns'])->group(function () {

		#### Masters (each /dropdown is registered before its resource, so it is not read as a kode) ####
		Route::get('alasan/dropdown', [MstAlasanController::class, 'dropdown']);
		Route::apiResource('alasan', MstAlasanController::class);
		Route::apiResource('hubungan', MstHubunganController::class);
		Route::apiResource('sumber-kandidat', MstSumberKandidatController::class)->parameters(['sumber-kandidat' => 'sumberKandidat']);
		Route::get('interview-kriteria/dropdown', [InterviewKriteriaController::class, 'dropdown']);
		Route::apiResource('interview-kriteria', InterviewKriteriaController::class)->parameters(['interview-kriteria' => 'kriteria']);
		Route::get('interview-template/dropdown', [InterviewTemplateController::class, 'dropdown']);
		Route::apiResource('interview-template', InterviewTemplateController::class)->parameters(['interview-template' => 'template']);
		Route::get('mcu-template/dropdown', [McuTemplateController::class, 'dropdown']);
		Route::apiResource('mcu-template', McuTemplateController::class)->parameters(['mcu-template' => 'template']);
		// recruitment process templates and the slots that use them from a date on
		Route::get('recruitment-templates/dropdown', [RecruitmentTemplateController::class, 'dropdown']);
		Route::get('recruitment-templates/preview', [RecruitmentTemplateController::class, 'preview']);
		Route::apiResource('recruitment-templates', RecruitmentTemplateController::class)->parameters(['recruitment-templates' => 'template'])->where(['template' => '[A-Za-z0-9]+']);
		Route::post('recruitment-templates/{template}/duplicate', [RecruitmentTemplateController::class, 'duplicate'])->where('template', '[A-Za-z0-9]+');
		// form templates (sets of candidate forms a recruitment template picks) and their forms
		Route::get('recruitment-form-templates/dropdown', [RecruitmentFormTemplateController::class, 'dropdown']);
		Route::get('recruitment-form-templates/catalog', [RecruitmentFormTemplateController::class, 'catalog']);
		Route::get('recruitment-form-templates/payroll-components', [RecruitmentFormController::class, 'payrollComponents']);
		Route::apiResource('recruitment-form-templates', RecruitmentFormTemplateController::class)->parameters(['recruitment-form-templates' => 'formTemplate'])->where(['formTemplate' => '[A-Za-z0-9]+']);
		Route::post('recruitment-form-templates/{formTemplate}/duplicate', [RecruitmentFormTemplateController::class, 'duplicate'])->where('formTemplate', '[A-Za-z0-9]+');
		Route::post('recruitment-form-templates/{formTemplate}/forms', [RecruitmentFormController::class, 'store'])->where('formTemplate', '[A-Za-z0-9]+');
		Route::apiResource('recruitment-forms', RecruitmentFormController::class)->only(['show', 'update', 'destroy'])->parameters(['recruitment-forms' => 'form'])->where(['form' => '[A-Za-z0-9]+']);
		Route::get('struktur-organisasi/dropdown', [StrukturOrganisasiController::class, 'dropdown']);
		Route::apiResource('dokumen', MstDokumenController::class)->parameters(['dokumen' => 'dokumen']);
		Route::get('recruitment-sla', [RecruitmentSlaController::class, 'index']);
		Route::match(['put', 'patch'], 'recruitment-sla/{recruitmentSla}', [RecruitmentSlaController::class, 'update'])->whereNumber('recruitmentSla');
		Route::get('recruitment-dashboard', [RecruitmentDashboardController::class, 'index']);
		Route::get('recruitment-dashboard/options', [RecruitmentDashboardController::class, 'options']);
		Route::get('recruitment-dashboard/{tab}', [RecruitmentDashboardController::class, 'insights'])->whereIn('tab', ['action', 'process', 'recruiters', 'demand']);
		Route::apiResource('recruitment-cost', MstRecruitmentCostController::class)->parameters(['recruitment-cost' => 'recruitmentCost'])->where(['recruitmentCost' => '[A-Za-z0-9]+']);
		Route::get('lab/dropdown', [MstLabController::class, 'dropdown']);
		Route::apiResource('lab', MstLabController::class);
		// company details for letters: every active company with HR's entry; PUT creates or updates it
		Route::get('surat-perusahaan', [SuratPerusahaanController::class, 'index']);
		Route::get('surat-perusahaan/{kode}', [SuratPerusahaanController::class, 'show']);
		Route::match(['put', 'patch'], 'surat-perusahaan/{kode}', [SuratPerusahaanController::class, 'upsert']);
		Route::delete('surat-perusahaan/{kode}', [SuratPerusahaanController::class, 'destroy']);
		// read-only masters of hr_master
		Route::get('posisi/dropdown', [PosisiController::class, 'dropdown']);
		Route::get('lokasi/dropdown', [LokasiController::class, 'dropdown']);
		Route::get('karyawan/dropdown', [KaryawanController::class, 'dropdown']);
		Route::get('tipe-karyawan/dropdown', [TipeKaryawanController::class, 'dropdown']);
		Route::get('talent-requests/dropdown', [TalentRequestController::class, 'dropdown']);

		#### PTK (created and approved in ESS, read here) and its job vacancy ####
		Route::get('talent-requests/recruiters', [TalentRequestController::class, 'recruiters']);
		Route::get('talent-requests/prefill',[TalentRequestController::class, 'prefill']);
		Route::get('talent-requests/slots', [TalentRequestController::class, 'slots']);
		Route::post('talent-requests', [TalentRequestController::class, 'store']);
		Route::get('talent-requests', [TalentRequestController::class, 'index']);
		Route::get('talent-requests/{kode}', [TalentRequestController::class, 'show'])->where('kode', '[A-Za-z0-9]+');
		Route::get('talent-requests/{kode}/companies', [TalentRequestController::class, 'companies'])->where('kode', '[A-Za-z0-9]+');
		Route::get('talent-requests/{kode}/history', [TalentRequestController::class, 'history'])->where('kode', '[A-Za-z0-9]+');
		Route::patch('talent-requests/{kode}/flags', [TalentRequestController::class, 'flags'])->where('kode', '[A-Za-z0-9]+');
		Route::put('talent-requests/{kode}/recruiter', [TalentRequestController::class, 'assignRecruiter'])->where('kode', '[A-Za-z0-9]+');
		// OD verifies (or rejects) an approved PTK before a recruiter is assigned (UAT 2026-11-30)
		Route::post('talent-requests/{kode}/od-verify', [TalentRequestController::class, 'odVerify'])->where('kode', '[A-Za-z0-9]+')
			->middleware('access:hris_web.recruitment.recruitment_employee_request.od_verify');
		Route::post('talent-requests/{kode}/od-reject', [TalentRequestController::class, 'odReject'])->where('kode', '[A-Za-z0-9]+')
			->middleware('access:hris_web.recruitment.recruitment_employee_request.od_verify');
		Route::put('talent-requests/{kode}/template', [TalentRequestController::class, 'assignTemplate'])->where('kode', '[A-Za-z0-9]+');
		Route::post('talent-requests/{kode}/cancel', [TalentRequestController::class, 'cancel'])->where('kode', '[A-Za-z0-9]+');
		Route::post('talent-requests/{kode}/vacancy', [JobVacancyController::class, 'store'])->where('kode', '[A-Za-z0-9]+');
		Route::match(['put', 'patch'], 'talent-requests/{kode}/vacancy', [JobVacancyController::class, 'update'])->where('kode', '[A-Za-z0-9]+');
		Route::get('vacancy', [JobVacancyController::class, 'index']);

		Route::get('atasan/dropdown', [AtasanController::class, 'dropdown']);
		Route::get('interviewer/dropdown', [InterviewerController::class, 'dropdown']);

		#### Applicants ####
		Route::post('applied-candidates/check', [CandidateIdentityController::class, 'check']);
		Route::post('applied-candidates/review', [AppliedCandidateController::class, 'review']);
		Route::apiResource('applied-candidates', AppliedCandidateController::class)->parameters(['applied-candidates' => 'appliedCandidate']);
		Route::get('applied-candidates/{appliedCandidate}/cv', [AppliedCandidateController::class, 'cv']);
		Route::post('applied-candidates/{appliedCandidate}/to-pool', [AppliedCandidateController::class, 'toPool']);
		Route::post('applied-candidates/{appliedCandidate}/reject', [AppliedCandidateController::class, 'reject']);

		#### Candidates (HR's picks; picking is final, so no delete) ####
		Route::get('candidate-database', [CandidateDatabaseController::class, 'index']);
		Route::get('candidate-database/export', [CandidateDatabaseController::class, 'export']);
		Route::get('candidate-database/{email}', [CandidateDatabaseController::class, 'show'])->where('email', '[^/]+');
		// HRIS Manual Input: the recruiter fills the application form for the candidate, who starts at screening (UAT 2026-12-01)
		Route::post('candidates/manual', [CandidateController::class, 'manual']);
		Route::apiResource('candidates', CandidateController::class)->except('destroy');
		Route::post('candidates/{candidate}/release', [CandidateController::class, 'release']);
		Route::get('candidates/{candidate}/cv', [CandidateController::class, 'cv']);
		Route::put('candidates/{candidate}/poh', [CandidateController::class, 'poh']);
		Route::post('candidates/{candidate}/account', [CandidateAccountController::class, 'generate']);
		Route::post('candidates/{candidate}/account/extend', [CandidateAccountController::class, 'extend']);
		Route::get('candidates/{candidate}/account/password', [CandidateAccountController::class, 'password']);
		Route::post('candidates/{candidate}/withdraw', [CandidateController::class, 'withdraw']);
		Route::get('candidates/{candidate}/history', [CandidateHistoryController::class, 'index']);
		// the process from the PTK's recruitment template (HR no longer chooses the steps)
		Route::get('candidates/{candidate}/steps', [CandidateStepController::class, 'index']);
		Route::get('candidates/{candidate}/process', [CandidateStepController::class, 'index']);
		Route::put('candidates/{candidate}/costs', [CandidateCostController::class, 'bulk']);
		Route::put('candidates/{candidate}/costs/{item}', [CandidateCostController::class, 'update'])->where('item', '[A-Za-z0-9]+');
		Route::delete('candidates/{candidate}/costs/{item}', [CandidateCostController::class, 'destroy'])->where('item', '[A-Za-z0-9]+');
		Route::post('candidates/{candidate}/steps/{tahapan}/result', [CandidateStepController::class, 'result']);
		// the screening notes from Prescreen, editable on the screening step until the Confirm (UAT 2026-12-02)
		Route::put('candidates/{candidate}/screening-notes', [CandidateStepController::class, 'screeningNotes']);
		// the Shortlist: the Recruitment Asst. Manager / Manager approves confirmed CVs before they go to the PTK users (UAT 2026-12-01)
		Route::prefix('shortlist')->group(function () {
			$shortlist = fn(string $action): string => 'access:hris_web.recruitment.recruitment_shortlist.' . $action;
			Route::get('/', [ShortlistController::class, 'index'])->middleware($shortlist('view'));
			Route::get('history', [ShortlistController::class, 'history'])->middleware($shortlist('view'));
			Route::post('approve', [ShortlistController::class, 'approve'])->middleware($shortlist('approve'));
			Route::get('{review}/cv', [ShortlistController::class, 'cv'])->whereNumber('review')->middleware($shortlist('view'));
			Route::get('{review}/profile-form', [ShortlistController::class, 'profileForm'])->whereNumber('review')->middleware($shortlist('view'));
			Route::post('{review}/send-back', [ShortlistController::class, 'sendBack'])->whereNumber('review')->middleware($shortlist('approve'));
		});
		Route::get('candidates/{candidate}/forms', [CandidateFormController::class, 'index']);
		Route::post('candidates/{candidate}/forms/{jenisForm}/review', [CandidateFormController::class, 'review']);
		Route::get('candidate-forms', [CandidateFormController::class, 'queue']);

		// the master lists of the candidate forms, for HR (the same as Portal 2's /portal/masters)
		Route::get('candidate-masters', [\App\Http\Controllers\CandidateMasterController::class, 'masters']);
		Route::get('candidate-masters/{list}', [\App\Http\Controllers\CandidateMasterController::class, 'search'])->where('list', 'kota|kecamatan|institusi');

		Route::get('candidates/{candidate}/detail', [CandidateDetailController::class, 'show']);
		Route::put('candidates/{candidate}/detail', [CandidateDetailController::class, 'update']);
		Route::delete('candidates/{candidate}/detail', [CandidateDetailController::class, 'destroy']);

		Route::apiResource('candidates.families', CandidateFamilyController::class)->parameters(['families' => 'id']);
		Route::apiResource('candidates.trainings', CandidateTrainingController::class)->parameters(['trainings' => 'id']);
		Route::apiResource('candidates.job-experiences', CandidateJobExperienceController::class)->parameters(['job-experiences' => 'id']);
		Route::apiResource('candidates.references', CandidateReferenceController::class)->parameters(['references' => 'id']);

		// HR no longer fills in the candidate's forms (UAT 2026-12-01: the application / C&B form is the candidate's own, on the
		// portal); HR still uploads the signed offering letter for them
		Route::post('candidates/{candidate}/offering/signed', [PortalOfferingController::class, 'uploadSigned']);

		#### Talent pool ####
		Route::apiResource('talent-pools', TalentPoolController::class)->parameters(['talent-pools' => 'talentPool']);
		Route::post('talent-pools/{talentPool}/blacklist', [TalentPoolController::class, 'blacklist']);
		Route::delete('talent-pools/{talentPool}/blacklist', [TalentPoolController::class, 'unblacklist']);
		Route::post('talent-pools/{talentPool}/process', [TalentPoolController::class, 'process']);
		Route::get('talent-pools/{talentPool}/cv', [TalentPoolController::class, 'cv']);

		#### Interviews ####
		Route::apiResource('interviews', InterviewController::class);
		Route::post('interviews/{interview}/reschedule', [InterviewController::class, 'reschedule']);
		// who fills / approves the user report, set apart from the invitation (UAT 2026-11-30)
		Route::put('interviews/{interview}/form-roles', [InterviewController::class, 'formRoles']);
		Route::get('interviews/{interview}/result', [InterviewController::class, 'result']);
		Route::post('interviews/{interview}/user-form/reopen', [InterviewController::class, 'reopenUserForm']);
		Route::apiResource('interviews.interviewers', InterviewInterviewerController::class)->parameters(['interviewers' => 'nik']);
		Route::apiResource('interviews.scores', InterviewScoreController::class)->scoped();

		#### Technical tests ####
		// the technical test is only its result files (uploaded by HR), then HR's pass / fail on the step
		Route::get('candidates/{candidate}/technical-test-results', [TechnicalTestResultController::class, 'index']);
		Route::post('candidates/{candidate}/technical-test-results', [TechnicalTestResultController::class, 'store']);
		Route::get('candidates/{candidate}/technical-test-results/{id}/file', [TechnicalTestResultController::class, 'file']);
		Route::delete('candidates/{candidate}/technical-test-results/{id}', [TechnicalTestResultController::class, 'destroy']);
		Route::get('candidates/{candidate}/technical-tests', [TechnicalTestController::class, 'index']);
		Route::post('candidates/{candidate}/technical-tests', [TechnicalTestController::class, 'store']);
		Route::get('technical-tests/{technicalTest}', [TechnicalTestController::class, 'show']);
		Route::patch('technical-tests/{technicalTest}', [TechnicalTestController::class, 'update']);
		Route::post('technical-tests/{technicalTest}/cancel', [TechnicalTestController::class, 'cancel']);
		Route::post('technical-tests/{technicalTest}/assess', [TechnicalTestController::class, 'assess']);
		Route::get('technical-tests/{technicalTest}/brief', [TechnicalTestController::class, 'brief']);
		Route::get('technical-tests/{technicalTest}/answer', [TechnicalTestController::class, 'answer']);

		#### MCU ####
		Route::get('candidates/{candidate}/mcus', [McuController::class, 'index']);
		Route::post('candidates/{candidate}/mcus', [McuController::class, 'store']);
		Route::get('mcus/{mcu}', [McuController::class, 'show']);
		Route::patch('mcus/{mcu}', [McuController::class, 'update']);
		Route::post('mcus/{mcu}/cancel', [McuController::class, 'cancel']);
		Route::post('mcus/{mcu}/result', [McuController::class, 'record']);
		Route::patch('mcus/{mcu}/result', [McuController::class, 'correct']);
		Route::post('mcus/{mcu}/second-opinion', [McuController::class, 'secondOpinion']);
		Route::get('mcus/{mcu}/report', [McuController::class, 'report']);
		Route::post('mcus/{mcu}/letter', [McuController::class, 'letter']);
		Route::patch('candidates/{candidate}/join-date', [McuController::class, 'joinDate']);

		#### Document administration ####
		Route::get('candidates/{candidate}/document-administrations', [DocumentAdministrationController::class, 'index']);
		Route::prefix('document-administrations/{documentAdministration}')->group(function () {
			Route::get('/', [DocumentAdministrationController::class, 'show']);
			Route::post('fail', [DocumentAdministrationController::class, 'fail']);
			Route::post('documents/{item}/upload', [DocumentAdministrationController::class, 'upload']);
			Route::post('documents/{item}/approve', [DocumentAdministrationController::class, 'approve']);
			Route::put('documents/{item}/data', [DocumentAdministrationController::class, 'correctData'])->whereNumber('item');
			Route::post('documents/{item}/reject', [DocumentAdministrationController::class, 'reject']);
			Route::get('documents/{item}/file', [DocumentAdministrationController::class, 'file']);
		});

		#### Offering ####
		Route::get('candidates/{candidate}/onboarding', [OnboardingController::class, 'forCandidate']);
		Route::post('candidates/{candidate}/onboarding', [OnboardingController::class, 'store']);
		// the list and the bulk PKWTT come before the {onboarding} group, so `pkwtt` is not read as an id
		Route::get('onboardings', [OnboardingController::class, 'index']);
		Route::post('onboardings/pkwtt', [OnboardingController::class, 'generatePkwtt']);
		Route::prefix('onboardings/{onboarding}')->group(function () {
			Route::get('/', [OnboardingController::class, 'show']);
			Route::patch('/', [OnboardingController::class, 'update']);
			Route::post('post', [OnboardingController::class, 'post']);
			Route::post('reject', [OnboardingController::class, 'reject']);
			Route::post('cost-submit', [OnboardingController::class, 'submitCost']);
			Route::post('cost-reopen', [OnboardingController::class, 'reopenCost']);
			Route::post('transfer', [OnboardingController::class, 'transfer']);
			Route::get('hris', [OnboardingController::class, 'hris']);
			// Confirmation Data: what Pass would send to HRIS, checked by HRIS, nothing sent (2026-12-04)
			Route::get('hris-preview', [OnboardingController::class, 'hrisPreview']);
			Route::get('letter', [OnboardingController::class, 'letter']);
			// re-download is payroll's (Contract Letters menu), not the recruiter's
			Route::get('letter/pdf', [OnboardingController::class, 'letterPdf'])->middleware('access:hris_web.recruitment.recruitment_contract_letter.download');
			Route::post('letter', [OnboardingController::class, 'issueLetter']);
		});
		// Contract Letters: every issued PKWT / PKWTT letter, for payroll to download again
		Route::get('contract-letters', [ContractLetterController::class, 'index'])->middleware('access:hris_web.recruitment.recruitment_contract_letter.view');
		Route::get('candidates/{candidate}/cnb', [CandidateCnbController::class, 'show']);
		// payroll edits / adds / removes its own C&B form lines after the recruiter confirmed, then confirms it second (UAT 2026-12-03)
		Route::get('candidates/{candidate}/cnb/components', [CandidateCnbController::class, 'components'])->middleware('access:hris_web.recruitment.recruitment_cnb_proposal.create');
		Route::put('candidates/{candidate}/cnb', [CandidateCnbController::class, 'save'])->middleware('access:hris_web.recruitment.recruitment_cnb_proposal.create');
		Route::post('candidates/{candidate}/cnb/confirm', [CandidateCnbController::class, 'confirm'])->middleware('access:hris_web.recruitment.recruitment_cnb_proposal.create');
		Route::post('candidates/{candidate}/cnb/unconfirm', [CandidateCnbController::class, 'unconfirm'])->middleware('access:hris_web.recruitment.recruitment_cnb_proposal.create');
		// the family members added to the BPJS Kesehatan (picked at the offering)
		Route::get('candidates/{candidate}/bpjs-kes-tambahan', [BpjsKesTambahanController::class, 'show']);
		Route::patch('candidates/{candidate}/bpjs-kes-tambahan', [BpjsKesTambahanController::class, 'update']);
		// C&B proposal versions (payroll's proposal, many per candidate); each route needs its hris_web access key (middleware `access`)
		Route::prefix('candidates/{candidate}/cnb-proposals')->group(function () {
			$key = fn(string $action): string => 'access:hris_web.recruitment.recruitment_cnb_proposal.' . $action;
			Route::get('/', [CnbProposalController::class, 'index'])->middleware($key('view'));
			Route::get('latest', [CnbProposalController::class, 'latest'])->middleware($key('view'));
			Route::get('prefill', [CnbProposalController::class, 'prefill'])->middleware($key('create'));
			Route::get('options', [CnbProposalController::class, 'options'])->middleware($key('view'));
			Route::post('calculate', [CnbProposalController::class, 'calculate'])->middleware($key('calculate'));
			Route::post('generate', [CnbProposalController::class, 'generate'])->middleware($key('create'));
			Route::put('penempatan', [CnbProposalController::class, 'savePlacement'])->middleware($key('create'));
			Route::get('cek-penempatan', [CnbProposalController::class, 'checkPlacement'])->middleware($key('create'));
			Route::get('koreksi', [CnbProposalController::class, 'koreksi'])->middleware($key('view'));
			Route::put('koreksi', [CnbProposalController::class, 'saveKoreksi'])->middleware($key('create'));
			Route::delete('koreksi/{id}', [CnbProposalController::class, 'deleteKoreksi'])->whereNumber('id')->middleware($key('create'));
			Route::post('/', [CnbProposalController::class, 'store'])->middleware($key('create'));
			Route::get('{versi}', [CnbProposalController::class, 'show'])->whereNumber('versi')->middleware($key('view'));
			Route::put('{versi}', [CnbProposalController::class, 'update'])->whereNumber('versi')->middleware($key('create'));
			Route::post('{versi}/duplicate', [CnbProposalController::class, 'duplicate'])->whereNumber('versi')->middleware($key('duplicate'));
			Route::post('{versi}/submit', [CnbProposalController::class, 'submit'])->whereNumber('versi')->middleware($key('create'));
			Route::post('{versi}/jawaban', [CnbProposalController::class, 'answer'])->whereNumber('versi')->middleware($key('create'));
		});
		// Internal Equity of a candidate (UAT 2026-12-03, before one global set): salary ranges shown on every C&B proposal version of the
		// candidate and on its C&B approval, uploaded by payroll; an upload replaces the candidate's rows
		Route::get('candidates/{candidate}/internal-equity', [InternalEquityController::class, 'index'])
			->middleware('access:hris_web.recruitment.recruitment_cnb_proposal.view,hris_web.recruitment.recruitment_cnb_approval.view');
		Route::put('candidates/{candidate}/internal-equity', [InternalEquityController::class, 'replace'])
			->middleware('access:hris_web.recruitment.recruitment_cnb_proposal.upload_internal_equity');
		// VP HR's approval of C&B proposals (hris_web.recruitment.recruitment_cnb_approval.*, seeded 2026-11-24)
		Route::prefix('cnb-approvals')->group(function () {
			$approval = fn(string $action): string => 'access:hris_web.recruitment.recruitment_cnb_approval.' . $action;
			Route::get('/', [CnbApprovalController::class, 'index'])->middleware($approval('view'));
			Route::get('{id}', [CnbApprovalController::class, 'show'])->whereNumber('id')->middleware($approval('view'));
			Route::post('{id}/approve', [CnbApprovalController::class, 'approve'])->whereNumber('id')->middleware($approval('approve'));
			Route::post('{id}/revise', [CnbApprovalController::class, 'revise'])->whereNumber('id')->middleware($approval('approve'));
		});
		// the benefit names payroll picks from on a C&B proposal
		Route::get('candidates/{candidate}/cnb/payslips/{payslip}/file', [CandidateCnbController::class, 'payslip']);
		Route::get('offering-proposals/tanda-tangan', [OfferingLetterController::class, 'mySignature']);
		Route::get('candidates/{candidate}/offerings', [OfferingController::class, 'index']);
		Route::post('candidates/{candidate}/offerings', [OfferingController::class, 'store']);
		Route::prefix('offerings/{offering}')->group(function () {
			Route::get('/', [OfferingController::class, 'show']);
			Route::post('cancel', [OfferingController::class, 'cancel']);
			Route::get('proposal-suggestion', [OfferingController::class, 'suggestion']);
			Route::post('proposals', [OfferingProposalController::class, 'store']);
		});
		Route::prefix('offering-proposals/{offeringProposal}')->group(function () {
			Route::patch('/', [OfferingProposalController::class, 'update']);
			Route::delete('/', [OfferingProposalController::class, 'destroy']);
			foreach (['submit', 'approve', 'revise', 'reject', 'offer', 'negotiate', 'decline'] as $action) {
				Route::post($action, [OfferingProposalController::class, $action]);
			}
			Route::post('letter', [OfferingProposalController::class, 'uploadLetter']);
			Route::post('letter/preview', [OfferingLetterController::class, 'preview']);
			Route::post('letter/send', [OfferingLetterController::class, 'send']);
			Route::get('letter', [OfferingProposalController::class, 'letter']);
			Route::get('signed', [OfferingProposalController::class, 'signed']);
			Route::post('signed/approve', [OfferingProposalController::class, 'approveSigned']);
			Route::post('signed/reject', [OfferingProposalController::class, 'rejectSigned']);
		});

		#### Psikotes (the psikotes database; copied from api-talent-acquisition) ####
		Route::prefix('psikotes')->group(function () {
			Route::post('candidates', [PesertaPsikotesController::class, 'register']);
			Route::post('candidates/{email}/reset-login', [PesertaPsikotesController::class, 'resetTokenPsikotes'])->where('email', '[^/]+');
			Route::get('candidates/{email}/scores/{testType}', [PsikotesScoreController::class, 'getTestScore'])->where('email', '[^/]+');
			Route::get('candidates/{email}/images', [PsikotesScoreController::class, 'getTestImage'])->where('email', '[^/]+');
			Route::get('batches', [PsikotesController::class, 'getAllBatchPsikotest']);
			Route::post('batches', [PsikotesController::class, 'batchPsikotest']);
			Route::get('batches/{batch}', [PsikotesController::class, 'getPesertaByBatch']);
			Route::patch('batches/{batch}', [PsikotesController::class, 'updateBatch']);
			Route::post('invitations', [PsikotesController::class, 'sendEmailPsikotest']);
			Route::post('scores/search', [PsikotesScoreController::class, 'getTestScoreByEmail']);
			Route::post('scores/kpl/search', [PsikotesScoreController::class, 'getTestScoreByEmailKpl']);
		});
		// a recruitment candidate's psikotes: no batch, HR picks the tests and the schedule; an attempt per psikotes (retest, another PTK)
		Route::get('candidates/{candidate}/psikotes/account', [CandidatePsikotesController::class, 'show']);
		Route::get('candidates/{candidate}/psikotes/history', [CandidatePsikotesController::class, 'history']);
		Route::post('candidates/{candidate}/psikotes', [CandidatePsikotesController::class, 'store']);
		// a retest waits for the Recruitment Asst. Manager / Manager (UAT 2026-11-30)
		Route::post('candidates/{candidate}/psikotes/retest/{keputusan}', [CandidatePsikotesController::class, 'decideRetest'])
			->whereIn('keputusan', ['approve', 'reject'])->middleware('access:hris_web.recruitment.recruitment_process.approve_retest');
		Route::post('candidates/{candidate}/psikotes/use', [CandidatePsikotesController::class, 'useResult']);
		Route::patch('candidates/{candidate}/psikotes', [CandidatePsikotesController::class, 'update']);
		Route::delete('candidates/{candidate}/psikotes/attempt', [CandidatePsikotesController::class, 'cancel']);
		Route::post('candidates/{candidate}/psikotes/invitation', [CandidatePsikotesController::class, 'invitation']);
		Route::post('candidates/{candidate}/psikotes/reset-login', [CandidatePsikotesController::class, 'resetLogin']);
		Route::get('candidates/{candidate}/psikotes/scores/{test}', [CandidatePsikotesController::class, 'score']);
		Route::get('candidates/{candidate}/psikotes/images', [CandidatePsikotesController::class, 'images']);
		Route::get('candidates/{candidate}/psikotes', [PsikotesScoreController::class, 'getScore']);
		Route::get('candidates/{candidate}/psikotes/report', [PsikotesScoreController::class, 'getScoreCheck']);

	});

});
