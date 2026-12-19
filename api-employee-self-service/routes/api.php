<?php

namespace App\Http\Controllers;

use App\Models\PesertaPsikotes;
use App\Models\TalentDevelopmentModel;
use App\Models\TalentPsikotest;
use App\Models\TalentRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware(['corsAuth', 'captureUA'])->group(function () {

	// api-portal-recruitment's MSS notifications (header X-Internal-Key, no employee token)
	Route::post('/internal/notification', [InternalNotificationController::class, 'store']);

	// full-api: HRIS API v1 webhook (header X-HRIS-Signature, no employee token): fills the HRIS copy of one employee
	Route::post('/hris/webhook', [HrisWebhookController::class, 'receive']);

	// Server cron triggers (header X-Cron-Secret, no employee token)
	Route::post('/cron/door_sync', [CronController::class, 'door_sync']);
	Route::post('/cron/approval_reminder', [CronController::class, 'approval_reminder']);

	// HRIS Schedule Leave & Absence (the user 10-12-2026), header X-Service-Key, no employee token:
	// - the HRIS server itself (no X-Nik): the leave requests of all employees it may see
	Route::middleware(['hrisOnBehalf:service'])->prefix('hris')->group(function () {
		Route::post('/leave_list', [LeaveController::class, 'hris_leave_list']);
		Route::post('/leave_balances', [LeaveController::class, 'hris_leave_balances']);
		// Adjust Leave Entitlement (HRIS Post / Unpost): penyesuaian jatah cuti satu tahun
		Route::post('/leave_adjust', [LeaveController::class, 'hris_leave_adjust']);
		// Extend Annual Leave (A5-52, 19-12-2026): perpanjang exp_date satu periode cuti
		Route::post('/leave_periods', [\App\Http\Controllers\Hris\HrisLeaveExtensionController::class, 'periods']);
		Route::post('/leave_extensions', [\App\Http\Controllers\Hris\HrisLeaveExtensionController::class, 'index']);
		Route::post('/leave_extend', [\App\Http\Controllers\Hris\HrisLeaveExtensionController::class, 'extend']);
		Route::post('/leave_extension_change', [\App\Http\Controllers\Hris\HrisLeaveExtensionController::class, 'change']);
		Route::post('/leave_extension_delete', [\App\Http\Controllers\Hris\HrisLeaveExtensionController::class, 'remove']);
		// full-api (12-12-2026): HRIS Time Management reads the shifts and daily activities of ESS here, not in the ESS databases
		Route::get('/time_masters', [\App\Http\Controllers\Hris\HrisTimeController::class, 'masters']);
		Route::post('/time_rows', [\App\Http\Controllers\Hris\HrisTimeController::class, 'rows']);
		Route::post('/shift_change', [\App\Http\Controllers\Hris\HrisTimeController::class, 'shiftChange']);
		// full-api (13-12-2026): the business trips of employees after a date (HRIS Termination check)
		Route::post('/trip_rows', [\App\Http\Controllers\Hris\HrisTripController::class, 'rows']);
		// full-api (12-12-2026): the cut-off pull of HRIS (hris:ess-pull) reads the final leave, permits, attendance corrections and medical claims here
		Route::post('/pull_final', [\App\Http\Controllers\Hris\HrisPullController::class, 'final']);
		Route::post('/pull_gone', [\App\Http\Controllers\Hris\HrisPullController::class, 'gone']);
		Route::post('/push', [\App\Http\Controllers\Hris\HrisPushController::class, 'push']);
		// 17-12-2026: HRIS Medical Process approved, rejected or revised a claim: its employee is told
		Route::post('/medical_decided', [\App\Http\Controllers\Hris\HrisPushController::class, 'medical_decided']);
	});
	// full-api (12-12-2026): the recruitment portal server (header X-Internal-Key = INTERNAL_API_KEY, as internal/notification), ESS data of the C&B proposal
	Route::middleware(['portalService'])->prefix('portal')->group(function () {
		Route::get('/medical_templates', [\App\Http\Controllers\Portal\PortalDataController::class, 'medical_templates']);
		Route::get('/leave_quota', [\App\Http\Controllers\Portal\PortalDataController::class, 'leave_quota']);
		Route::get('/shift_days', [\App\Http\Controllers\Portal\PortalDataController::class, 'shift_days']);
	});
	// - New Leave / Absence: HR picks an employee and HRIS asks here for that employee (X-Nik), with the same code, checks and
	//   approval by the leader as the mobile app
	Route::middleware(['hrisOnBehalf'])->prefix('hris')->group(function () {
		Route::get('/leave_type', [LeaveController::class, 'get_leave_type']);
		Route::get('/leave_summary', [LeaveController::class, 'leave_summary']);
		Route::get('/get_holiday', [GeneralController::class, 'get_holiday']);
		Route::get('/approver', [GeneralController::class, 'approver']);
		Route::get('/get_trn_leave', [LeaveController::class, 'get_trn_leave']);
		Route::get('/getFile', [GeneralController::class, 'get_file']);
		Route::post('/create_leave', [LeaveController::class, 'create_leave']);
		Route::patch('/cancel_leave', [LeaveController::class, 'cancel_leave']);
	});

	//// need login first or token to hit
	Route::middleware(['validateBearerToken', 'access', 'rememberLanguage'])->group(function () {
        Route::get('/employee_option', [DinasAccessController::class, 'employee_option']);
        // Dinas configuration: action keys are also enforced inside the controller.
        Route::match(['get', 'post'], '/dinas_target_access', [DinasAccessController::class, 'special_access']);
        Route::match(['get', 'put', 'delete'], '/dinas_target_access/{id}', [DinasAccessController::class, 'special_access'])->whereNumber('id');
        Route::match(['get', 'post'], '/dinas_golden_ticket', [DinasAccessController::class, 'golden_ticket']);
        Route::match(['get', 'put', 'delete'], '/dinas_golden_ticket/{id}', [DinasAccessController::class, 'golden_ticket'])->whereNumber('id');


		#### General ####
		Route::get('/get_holiday', [GeneralController::class, 'get_holiday']);
		Route::get('/get_city', [GeneralController::class, 'get_city']);
		Route::get('/get_province', [GeneralController::class, 'get_province']);
		Route::get('/get_hotel', [GeneralController::class, 'get_hotel']);
		Route::get('/sop_hr', [SopController::class, 'list_sop']);
		Route::get('/sop', [SopController::class, 'list_sop']);
		Route::get('/sop_manage', [SopController::class, 'list_sop_manage']);
		Route::get('/sop/{kode}', [SopController::class, 'get_sop']);
		Route::post('/sop', [SopController::class, 'create_sop']);
		Route::put('/sop/{kode}', [SopController::class, 'update_sop']);
		Route::delete('/sop/{kode}', [SopController::class, 'delete_sop']);
		Route::get('/get_family_member', [GeneralController::class, 'get_family_member']);
		Route::get('/approver', [GeneralController::class, 'approver']);
		Route::get('/get_trn_approval', [GeneralController::class, 'get_trn_approval']);
		Route::get('/get_trn_approval_history', [GeneralController::class, 'get_trn_approval_history']);
		Route::patch('/trn_approved', [GeneralController::class, 'trn_approved']);
		Route::patch('/trn_rejected', [GeneralController::class, 'trn_rejected']);
		Route::post('/approval/remind', [GeneralController::class, 'remind_superior']);
		Route::get('/getFile', [GeneralController::class, 'get_file']);
		Route::get('/dashboard', [GeneralController::class, 'dashboard']);
		Route::get('/daily_activity', [GeneralController::class, 'daily_activity']);
		Route::get('/monthly_activity', [GeneralController::class, 'monthly_activity']);
		#### General ####

		#### Push Notification (FCM) ####
		Route::post('/notification/device', [NotificationController::class, 'save_device']);
		Route::delete('/notification/device', [NotificationController::class, 'delete_device']);
		Route::post('/notification/send', [NotificationController::class, 'send'])->middleware('throttle:push_notification');
		Route::get('/notification', [NotificationController::class, 'inbox']);
		Route::get('/notification/unread_count', [NotificationController::class, 'unread_count']);
		Route::patch('/notification/read_all', [NotificationController::class, 'read_all']);
		Route::patch('/notification/{id}/read', [NotificationController::class, 'read'])->whereNumber('id');
		Route::delete('/notification/{id}', [NotificationController::class, 'delete_notification'])->whereNumber('id');
		#### Push Notification (FCM) ####

		#### Leave Controller ####
		Route::post('/create_leave', [LeaveController::class, 'create_leave']);
		Route::get('/get_trn_leave', [LeaveController::class, 'get_trn_leave']);
		Route::get('/leave_type', [LeaveController::class, 'get_leave_type']);
		Route::patch('/cancel_leave', [LeaveController::class, 'cancel_leave']);
		## Leave Controller ##

		#### Dinas, Transport, & Accomodation ####
		Route::post('/create_dinas', [DinasController::class, 'create_dinas']);
		Route::get('/get_dinas', [DinasController::class, 'get_dinas']);
		Route::get('/get_dinas_aktif', [DinasController::class, 'get_dinas_aktif']);
		Route::patch('/cancel_dinas', [DinasController::class, 'cancel_dinas']);
		Route::put('/update_dinas', [DinasController::class, 'update_dinas']);

		Route::post('/create_transport', [DinasController::class, 'create_transport']);
		Route::get('/get_transport', [DinasController::class, 'get_transport']);
		Route::patch('/cancel_transport', [DinasController::class, 'cancel_transport']);
		Route::patch('/confirm_transport', [DinasController::class, 'confirm_transport']);
		Route::patch('/reject_transport', [DinasController::class, 'reject_transport']);
		Route::get('/get_transport_by_dinas', [DinasController::class, 'transport_by_dinas']);

		Route::post('/create_akomodasi', [DinasController::class, 'create_akomodasi']);
		Route::get('/get_akomodasi', [DinasController::class, 'get_akomodasi']);
		Route::patch('/cancel_akomodasi', [DinasController::class, 'cancel_akomodasi']);
		Route::patch('/confirm_akomodasi', [DinasController::class, 'confirm_akomodasi']);
		Route::patch('/reject_akomodasi', [DinasController::class, 'reject_akomodasi']);
		Route::get('/get_akomodasi_by_dinas', [DinasController::class, 'akomodasi_by_dinas']);
		#### Dinas, Transport, & Accomodation ####

		#### Dinas new flow (trn_dinas_new) ####
		Route::get('/dinas_request/types', [DinasRequestController::class, 'types']);
        Route::patch('/dinas_request/transport/confirm', [DinasRequestLifecycleController::class, 'confirm_transport']);
        Route::patch('/dinas_request/hotel/confirm', [DinasRequestLifecycleController::class, 'confirm_hotel']);
        Route::post('/dinas_request/transport/cancellation', [DinasRequestLifecycleController::class, 'request_transport_cancellation']);
        Route::post('/dinas_request/hotel/cancellation', [DinasRequestLifecycleController::class, 'request_hotel_cancellation']);
        Route::patch('/dinas_request/cancellation/approve', [DinasRequestLifecycleController::class, 'approve_cancellation']);
        Route::patch('/dinas_request/cancellation/reject', [DinasRequestLifecycleController::class, 'reject_cancellation']);
        Route::get('/dinas_request/cancellation/inbox', [DinasRequestLifecycleController::class, 'cancellation_inbox']);
        Route::get('/dinas_request/cancellation/history', [DinasRequestLifecycleController::class, 'cancellation_history']);
        Route::get('/dinas_request/booking/history', [DinasRequestLifecycleController::class, 'booking_history']);
        Route::get('/dinas_notification', [DinasNotificationController::class, 'index']);
        Route::patch('/dinas_notification/read', [DinasNotificationController::class, 'read']);
		Route::get('/dinas_request/locations', [DinasRequestController::class, 'locations']);
		Route::get('/dinas_request/operators', [DinasRequestController::class, 'operators']);
		Route::get('/dinas_request/hotels', [DinasRequestController::class, 'hotels']);
		Route::get('/dinas_request/companies', [DinasRequestController::class, 'companies']);
		Route::post('/dinas_request', [DinasRequestController::class, 'create']);
		Route::get('/dinas_request', [DinasRequestController::class, 'list']);
		Route::get('/dinas_request/detail', [DinasRequestController::class, 'detail']);
		Route::get('/dinas_request/file', [DinasRequestController::class, 'file']);
		Route::put('/dinas_request/header', [DinasRequestEditController::class, 'update_header']);
		Route::post('/dinas_request/guest', [DinasRequestEditController::class, 'insert_guest']);
		Route::delete('/dinas_request/guest', [DinasRequestEditController::class, 'delete_guest']);
		Route::put('/dinas_request/passenger', [DinasRequestEditController::class, 'update_passenger']);
		Route::post('/dinas_request/destination', [DinasRequestEditController::class, 'insert_destination']);
        Route::put('/dinas_request/destination', [DinasRequestEditController::class, 'update_destination']);
        Route::post('/dinas_request/transport/reschedule', [DinasRescheduleController::class, 'transport']);
        Route::post('/dinas_request/hotel/reschedule', [DinasRescheduleController::class, 'hotel']);
        Route::get('/dinas_request/reschedule/approvals', [DinasRescheduleController::class, 'inbox']);
        Route::patch('/dinas_request/reschedule/decision', [DinasRescheduleController::class, 'decide']);
        Route::patch('/dinas_request/transport/change/withdraw', [DinasRowChangeController::class, 'withdraw_transport']);
        Route::patch('/dinas_request/hotel/change/withdraw', [DinasRowChangeController::class, 'withdraw_hotel']);
		Route::delete('/dinas_request/destination', [DinasRequestEditController::class, 'delete_destination']);
		Route::post('/dinas_request/transport', [DinasRequestEditController::class, 'insert_transport']);
		Route::put('/dinas_request/transport', [DinasRequestEditController::class, 'update_transport']);
		Route::delete('/dinas_request/transport', [DinasRequestEditController::class, 'delete_transport']);
		Route::post('/dinas_request/hotel', [DinasRequestEditController::class, 'insert_hotel']);
		Route::put('/dinas_request/hotel', [DinasRequestEditController::class, 'update_hotel']);
		Route::delete('/dinas_request/hotel', [DinasRequestEditController::class, 'delete_hotel']);
		Route::patch('/dinas_request/cancel', [DinasRequestEditController::class, 'cancel_trip']);
		Route::patch('/dinas_request/finish', [DinasRequestEditController::class, 'finish_trip']);
		Route::patch('/dinas_request/approve', [DinasRequestApprovalController::class, 'approve']);
		Route::patch('/dinas_request/reject', [DinasRequestApprovalController::class, 'reject']);
		#### Dinas new flow (trn_dinas_new) ####

		#### Medical ####
		Route::get('/get_medical_type', [MedicalController::class, 'get_medical_type']);
		Route::get('/get_trn_medical', [MedicalController::class, 'get_trn_medical']);
		Route::get('/get_medical_balance', [MedicalController::class, 'get_medical_balance']);
		Route::post('/create_medical', [MedicalController::class, 'create_medical']);
		Route::patch('/cancel_medical', [MedicalController::class, 'cancel_medical']);
		#### Medical ####

		#### Attendance ####
		Route::get('/attendance_correction_setting', [AttendanceController::class, 'attendance_correction_setting']);
		Route::post('/create_attendance', [AttendanceController::class, 'create_attendance']);
		Route::get('/get_trn_attendance', [AttendanceController::class, 'get_trn_attendance']);
		Route::post('/cancel_attendance', [AttendanceController::class, 'cancel_attendance']);

		#### Payslip ####
		Route::get('/payslip_gaji', [PayslipController::class, 'payslip_gaji']);
		Route::get('/payslip_gaji_pdf', [PayslipController::class, 'payslip_gaji_pdf']);

		Route::get('/team_activity', [ActivityController::class, 'team_activity']);

		#### My Team ####
		// Face Card from HRIS, no longer the informance database (the user, 10-12-2026)
		// PTKP change asked by the employee: to HRIS > Personal Data Change, decided by HR
		#### Mobil Pool (18-12-2026) ####
		Route::get('/mobil_pool/form', [MobilPoolController::class, 'form']);
		Route::get('/mobil_pool', [MobilPoolController::class, 'list']);
		Route::get('/mobil_pool/detail', [MobilPoolController::class, 'detail']);
		Route::post('/mobil_pool', [MobilPoolController::class, 'create']);
		Route::patch('/mobil_pool/cancel', [MobilPoolController::class, 'cancel']);
		Route::get('/ptkp_change', [\App\Http\Controllers\PtkpChangeController::class, 'index']);
		Route::post('/ptkp_change', [\App\Http\Controllers\PtkpChangeController::class, 'store']);
		Route::get('/face_card', [\App\Http\Controllers\FaceCardController::class, 'index']);
		Route::get('/face_card/{nik}', [\App\Http\Controllers\FaceCardController::class, 'show'])->whereAlphaNumeric('nik');
		Route::get('/basic_info', [SyncController::class, 'basic_info']);
		Route::get('/pdr/{nik}', [SyncController::class, 'pdr_nik']);
		Route::get('/pa_point_by_nik/{nik}', [SyncController::class, 'pa_point_by_nik']);
		Route::get('/assessment/{nik}', [SyncController::class, 'assessment_nik']);
		#### My Team ####
		Route::get('/team_member_attendance', [ActivityController::class, 'team_member_attendance']);
		Route::get('/team_member_summary', [ActivityController::class, 'team_member_summary']);

		#### Sync ####
		Route::post('sync/getSyncDataSize_new', [SyncController::class, 'getSyncDataSize_new']);
		Route::post('sync/employee_new', [SyncController::class, 'employee_new']);
		Route::post('sync/employeePhoto', [SyncController::class, 'employeePhoto']);

		Route::post('sync/education_new', [SyncController::class, 'education_new']);
		Route::post('sync/jobExperience_new', [SyncController::class, 'jobExperience_new']);

		Route::post('sync/jobHistory_new', [SyncController::class, 'jobHistory_new']);

		Route::post('sync/assessment_new', [SyncController::class, 'assessment_new']);

		Route::post('sync/inspection', [SyncController::class, 'inspections']);
		Route::post('sync/inspectionPhoto', [SyncController::class, 'inspectionPhoto']);

		Route::post('sync/pdr_new', [SyncController::class, 'pdr_new']);

		Route::post('sync/notes', [SyncController::class, 'notes']);

		Route::post('sync/pa_point', [SyncController::class, 'pa_point']);

		Route::post('sync/talent_development_new', [SyncController::class, 'talent_development_new']);
		Route::post('sync/talentDevelopmentPhoto', [SyncController::class, 'talentDevelopmentPhoto']);

		Route::post('sync/knowledge', [SyncController::class, 'knowledge']);

		Route::post('sync/idp_new', [SyncController::class, 'idp_new']);
		Route::post('sync/idpPhoto', [SyncController::class, 'idpPhoto']);
		#### Sync ####

		Route::get('idp', [IDPActualController::class, 'idp']);
		Route::get('idp_target_by_nik', [IDPActualController::class, 'idp_target_nik']);
		Route::get('idp_actual_new', [IDPActualController::class, 'idp_actual_new']);
		Route::get('idp_actual_by_target_id', [IDPActualController::class, 'idp_actual_by_target_id']);
		Route::get('idp_actual_photo/{id}/{index}', [IDPActualController::class, 'idp_actual_photo'])
			->whereNumber('index')->name('idp_actual_photo');

		Route::get('talent_development', [TalentDevelopmentActualController::class, 'talent_development']);
		Route::get('talent_development_target_by_nik', [TalentDevelopmentActualController::class, 'td_target_nik']);
		Route::get('talent_development_actual_new', [TalentDevelopmentActualController::class, 'td_actual_new']);
		Route::get('talent_development_actual_by_target_id', [TalentDevelopmentActualController::class, 'td_actual_by_target_id']);
		Route::get('talent_development_actual_photo/{id}/{index}', [TalentDevelopmentActualController::class, 'td_actual_photo'])
			->whereNumber('index')->name('talent_development_actual_photo');
		Route::get('penilaian/{id}', [TalentDevelopmentActualController::class, 'get_penilaian_by_id']);

		#### IDP & Talent Development, upload from the app (from informance V1) ####
		Route::post('idp_actual', [InformanceUploadController::class, 'idp_actual']);
		Route::post('idp_actual_review', [InformanceUploadController::class, 'idp_actual_review']);
		Route::put('idp_actual_review/{id}', [InformanceUploadController::class, 'idp_actual_review'])->whereNumber('id');
		Route::post('talent_development_actual', [InformanceUploadController::class, 'talent_development_actual']);
		Route::post('talent_development_actual_review', [InformanceUploadController::class, 'talent_development_actual_review']);
		Route::put('talent_development_actual_review/{id}', [InformanceUploadController::class, 'talent_development_actual_review'])->whereNumber('id');
		Route::post('penilaian/{id}', [InformanceUploadController::class, 'penilaian']);
		#### IDP & Talent Development, online mode ####

		#### MSS Migration from Informance to ESS ####
		Route::get('/employee/{nik}', [MSSController::class, 'getEmployee'])->whereAlphaNumeric('nik');
		Route::get('/dashboard_personal', [MSSController::class, 'dashboardPersonal']);

		#### MSS: PTK (talent request) ####
		Route::get('/talent_request/access', [MSSController::class, 'talentRequestAccessInfo']);
		Route::get('/talent_request/vacant_positions', [MSSController::class, 'vacantPositions']);
		Route::get('/talent_request/form_options', [MSSController::class, 'talentRequestFormOptions']);
		Route::get('/talent_request/prefill', [MSSController::class, 'talentRequestPrefill']);
		Route::get('/talent_request/intern_units', [MSSController::class, 'talentRequestInternUnits']);
		Route::get('/talent_request/intern_positions', [MSSController::class, 'talentRequestInternPositions']);
		Route::get('/talent_request', [MSSController::class, 'listTalentRequest']);
		// MSS Candidate Approval: screening approvals of the PTK users, forwarded to api-portal-recruitment
		// Exit clearance and exit interview: forwarded to HRIS 3200 (HRIS_ESS_URL) with the caller's token
		Route::get('/offboarding/tasks', [ExitClearanceController::class, 'tasks']);
		Route::post('/offboarding/clearance/{id}/submit', [ExitClearanceController::class, 'submit'])->whereNumber('id');
		Route::post('/offboarding/clearance/{id}/confirm', [ExitClearanceController::class, 'confirm'])->whereNumber('id');
		Route::post('/offboarding/interview/{id}/answers', [ExitClearanceController::class, 'answers'])->whereNumber('id');
		Route::get('/screening_review', [ScreeningReviewController::class, 'index']);
		Route::get('/screening_review/{id}', [ScreeningReviewController::class, 'show'])->whereNumber('id');
		Route::get('/screening_review/{id}/cv', [ScreeningReviewController::class, 'cv'])->whereNumber('id');
		Route::put('/screening_review/{id}/approve', [ScreeningReviewController::class, 'approve'])->whereNumber('id');
		Route::put('/screening_review/{id}/reject', [ScreeningReviewController::class, 'reject'])->whereNumber('id');
		Route::post('/talent_request', [MSSController::class, 'createTalentRequest']);
		Route::get('/talent_request/{kode}', [MSSController::class, 'showTalentRequest'])->whereAlphaNumeric('kode');
		Route::put('/talent_request/{kode}/approve', [MSSController::class, 'approveTalentRequest'])->whereAlphaNumeric('kode');
		Route::put('/talent_request/{kode}/cancel', [MSSController::class, 'cancelTalentRequest'])->whereAlphaNumeric('kode');

		Route::match(['get', 'post'], '/send-email', [EmailController::class, 'sendEmail']);
	});
});

Route::get('/', function () {
	$format = 'Y-m-d H:i:s.u\Z';
	$utc = gmdate($format);
	$date = Carbon::parse($utc)->setTimezone('Asia/Jakarta')->toDateTimeString();

	return "$date";
});

Route::get('/expired', function () {

	$res = [
		"expired_token" => true,
		"message" => __('messages.auth.expired_token')
	];

	return response()->json($res, 200);
});

Route::get('/encrypt', function (Request $request) {
	$base = new BaseController();

	$res = [
		"username" => 'contoh.user',
		"password" => 'password',
		"notification_id_care" => 'abcd',
	];

	$enc = urlencode($base->uencode("PTK202401004"));
	return response()->json($enc, 200);
});

Route::get('/decrypt', function (Request $request) {

	$base = new BaseController();

	$encypted_string = "";
	$decrypted_string = $base->udecode($encypted_string);
	return $decrypted_string;
});

Route::get('/decrypt_aes', function () {
	// $base = new BaseController();

	// $result = [];
	// foreach ($password as $pass) {
	//     $result[] = Crypt::decryptString($pass);
	// }
	// return $result;
	// $base->jsonTrue($res);
});
