<?php

/*
| Route -> ess_mobile access key, read by App\Http\Middleware\CheckAccess. See docs/access-check.md.
|   'METHOD uri' => 'key'        the user needs that key
|   'METHOD uri' => ['k1', 'k2'] the user needs one of them (endpoint shared by several screens)
|   'METHOD uri' => null         any logged-in ess_mobile user (the employee's own data and shared lookups)
|   'METHOD uri' => false        no ess_mobile screen uses it: refused in enforce mode
| A route missing here is refused in enforce mode. uri is as in routes/api.php, without the leading slash.
| Keys must exist in the access catalog (docs/sql/2026-10-28-seed-ess-mobile-keys.sql).
*/

return [
    'PUT dinas_request/destination' => null,
    'POST dinas_request/transport/reschedule' => null,
    'POST dinas_request/hotel/reschedule' => null,
    'GET dinas_request/reschedule/approvals' => null,
    'PATCH dinas_request/reschedule/decision' => null,
    'PATCH dinas_request/transport/change/withdraw' => null,
    'PATCH dinas_request/hotel/change/withdraw' => null,

    'GET employee_option' => null,
    // MSS Candidate Approval: api-portal-recruitment decides who sees and decides each approval (the PTK's creator and approvers)
    // Exit clearance and exit interview: HRIS decides who may do what (the leaver, the PIC, the direct superior, the HRD PIC)
    'GET offboarding/tasks' => null,
    'POST offboarding/clearance/{id}/submit' => null,
    'POST offboarding/clearance/{id}/confirm' => null,
    'POST offboarding/interview/{id}/answers' => null,
    'GET screening_review' => null,
    'GET screening_review/{id}' => null,
    'GET screening_review/{id}/cv' => null,
    'PUT screening_review/{id}/approve' => null,
    'PUT screening_review/{id}/reject' => null,
    'GET dinas_target_access' => 'ess_mobile.dinas.dinas_target_access.view',
    'POST dinas_target_access' => 'ess_mobile.dinas.dinas_target_access.create',
    'GET dinas_target_access/{id}' => 'ess_mobile.dinas.dinas_target_access.view',
    'PUT dinas_target_access/{id}' => 'ess_mobile.dinas.dinas_target_access.edit',
    'DELETE dinas_target_access/{id}' => 'ess_mobile.dinas.dinas_target_access.delete',
    'GET dinas_golden_ticket' => 'ess_mobile.dinas.dinas_golden_ticket.view',
    'POST dinas_golden_ticket' => 'ess_mobile.dinas.dinas_golden_ticket.create',
    'GET dinas_golden_ticket/{id}' => 'ess_mobile.dinas.dinas_golden_ticket.view',
    'PUT dinas_golden_ticket/{id}' => 'ess_mobile.dinas.dinas_golden_ticket.edit',
    'DELETE dinas_golden_ticket/{id}' => 'ess_mobile.dinas.dinas_golden_ticket.delete',
    // Dinas release B lifecycle. Actor and ownership checks also run under the trip lock.
    'PATCH dinas_request/transport/confirm' => null,
    'PATCH dinas_request/hotel/confirm' => null,
    'POST dinas_request/transport/cancellation' => null,
    'POST dinas_request/hotel/cancellation' => null,
    'PATCH dinas_request/cancellation/approve' => 'ess_mobile.approval.approval.approve',
    'PATCH dinas_request/cancellation/reject' => 'ess_mobile.approval.approval.reject',
    'GET dinas_request/cancellation/inbox' => 'ess_mobile.approval.approval.view',
    'GET dinas_request/cancellation/history' => null,
    'GET dinas_request/booking/history' => null,
    'GET dinas_notification' => null,
    'PATCH dinas_notification/read' => null,
    // GENERAL
    'GET get_holiday' => null,
    'GET get_city' => null,
    'GET get_province' => null,
    'GET get_hotel' => null,
    'GET get_family_member' => null,
    'GET approver' => null,
    'GET getFile' => null,
    'GET dashboard' => null,
    'GET daily_activity' => null,
    'GET monthly_activity' => null,
    'GET dashboard_personal' => null,
    'GET employee/{nik}' => null,

    // SOP: everyone reads, writes need a key
    'GET sop_hr' => null,
    'GET sop' => null,
    'GET sop_manage' => 'ess_mobile.sop.sop.edit',
    'GET sop/{kode}' => null,
    'POST sop' => 'ess_mobile.sop.sop.create',
    'PUT sop/{kode}' => 'ess_mobile.sop.sop.edit',
    'DELETE sop/{kode}' => 'ess_mobile.sop.sop.delete',

    // APPROVAL (superior approves the requests of the team)
    'GET get_trn_approval' => 'ess_mobile.approval.approval.view',
    'GET get_trn_approval_history' => 'ess_mobile.approval.approval.view',
    'PATCH trn_approved' => 'ess_mobile.approval.approval.approve',
    'PATCH trn_rejected' => 'ess_mobile.approval.approval.reject',
    // "Remind my superior": the owner of a pending request. No key: the service refuses anyone but the owner.
    'POST approval/remind' => null,

    // PUSH NOTIFICATION
    'POST notification/device' => null,
    'DELETE notification/device' => null,
    'POST notification/send' => 'ess_mobile.notification.notification.send', // can notify every active employee
    'GET notification' => null,
    'GET notification/unread_count' => null,
    'PATCH notification/read_all' => null,
    'PATCH notification/{id}/read' => null,
    'DELETE notification/{id}' => null,

    // LEAVE (own requests)
    'POST create_leave' => null,
    'GET get_trn_leave' => null,
    'GET leave_type' => null,
    'PATCH cancel_leave' => null,

    // DINAS, TRANSPORT & ACCOMMODATION: own requests are open, confirming and rejecting a booking is the booking officer's
    'POST create_dinas' => null,
    'GET get_dinas' => null,
    'GET get_dinas_aktif' => null,
    'PATCH cancel_dinas' => null,
    'PUT update_dinas' => null,
    'POST create_transport' => null,
    'GET get_transport' => null,
    'PATCH cancel_transport' => null,
    'PATCH confirm_transport' => 'ess_mobile.transport.transport.confirm',
    'PATCH reject_transport' => 'ess_mobile.transport.transport.reject',
    'GET get_transport_by_dinas' => null,
    'POST create_akomodasi' => null,
    'GET get_akomodasi' => null,
    'PATCH cancel_akomodasi' => null,
    'PATCH confirm_akomodasi' => 'ess_mobile.accommodation.accommodation.confirm',
    'PATCH reject_akomodasi' => 'ess_mobile.accommodation.accommodation.reject',
    'GET get_akomodasi_by_dinas' => null,

    // DINAS NEW FLOW (trn_dinas_new): the requester's and the employee's own trips and the lookups to build one
    'GET dinas_request/types' => null,
    'GET dinas_request/locations' => null,
    'GET dinas_request/operators' => null,
    'GET dinas_request/hotels' => null,
    'GET dinas_request/companies' => null,
    'POST dinas_request' => null,
    'GET dinas_request' => null,
    'GET dinas_request/detail' => null,
    'GET dinas_request/file' => null,
    'PUT dinas_request/header' => null,
    'POST dinas_request/guest' => null,
    'DELETE dinas_request/guest' => null,
    'PUT dinas_request/passenger' => null,
    'POST dinas_request/destination' => null,
    'DELETE dinas_request/destination' => null,
    'POST dinas_request/transport' => null,
    'PUT dinas_request/transport' => null,
    'DELETE dinas_request/transport' => null,
    'POST dinas_request/hotel' => null,
    'PUT dinas_request/hotel' => null,
    'DELETE dinas_request/hotel' => null,
    'PATCH dinas_request/cancel' => null,
    'PATCH dinas_request/finish' => null,
    'PATCH dinas_request/approve' => 'ess_mobile.approval.approval.approve',
    'PATCH dinas_request/reject' => 'ess_mobile.approval.approval.reject',

    // MEDICAL (own claims)
    'GET get_medical_type' => null,
    'GET get_trn_medical' => null,
    'GET get_medical_balance' => null,
    'POST create_medical' => null,
    'PATCH cancel_medical' => null,

    // ATTENDANCE (own)
    'POST create_attendance' => null,
    'GET get_trn_attendance' => null,
    'POST cancel_attendance' => null,
    'GET attendance_correction_setting' => null,

    // PAYSLIP (own)
    'GET payslip_gaji' => null,
    'GET payslip_gaji_pdf' => null,

    // MY TEAM (CheckAccess gates the screen, the controllers still limit to the caller's superior chain)
    'GET team_activity' => 'ess_mobile.team.team.view',
    'GET team_member_attendance' => 'ess_mobile.team.team.view',
    'GET team_member_summary' => 'ess_mobile.team.team.view',
    // HRIS decides whom the employee may see (Facecard menu: everyone; otherwise the own team)
    // the employee's own PTKP (HR decides it in HRIS)
    'GET mobil_pool/form' => null,
    'GET mobil_pool' => null,
    'GET mobil_pool/detail' => null,
    'POST mobil_pool' => null,
    'PATCH mobil_pool/cancel' => null,
    'GET ptkp_change' => null,
    'POST ptkp_change' => null,
    'GET face_card' => null,
    'GET face_card/{nik}' => null,
    'GET basic_info' => 'ess_mobile.team.team.view',
    'GET pdr/{nik}' => 'ess_mobile.team.team.view',
    'GET pa_point_by_nik/{nik}' => 'ess_mobile.team.team.view',
    'GET assessment/{nik}' => 'ess_mobile.team.team.view',

    // SYNC (offline data upload from the app)
    'POST sync/getSyncDataSize_new' => 'ess_mobile.sync.sync.run',
    'POST sync/employee_new' => 'ess_mobile.sync.sync.run',
    'POST sync/employeePhoto' => 'ess_mobile.sync.sync.run',
    'POST sync/education_new' => 'ess_mobile.sync.sync.run',
    'POST sync/jobExperience_new' => 'ess_mobile.sync.sync.run',
    'POST sync/jobHistory_new' => 'ess_mobile.sync.sync.run',
    'POST sync/assessment_new' => 'ess_mobile.sync.sync.run',
    'POST sync/inspection' => 'ess_mobile.sync.sync.run',
    'POST sync/inspectionPhoto' => 'ess_mobile.sync.sync.run',
    'POST sync/pdr_new' => 'ess_mobile.sync.sync.run',
    'POST sync/notes' => 'ess_mobile.sync.sync.run',
    'POST sync/pa_point' => 'ess_mobile.sync.sync.run',
    'POST sync/talent_development_new' => 'ess_mobile.sync.sync.run',
    'POST sync/talentDevelopmentPhoto' => 'ess_mobile.sync.sync.run',
    'POST sync/knowledge' => 'ess_mobile.sync.sync.run',
    'POST sync/idp_new' => 'ess_mobile.sync.sync.run',
    'POST sync/idpPhoto' => 'ess_mobile.sync.sync.run',

    // IDP & TALENT DEVELOPMENT
    'GET idp' => ['ess_mobile.development.development.idp_task_view', 'ess_mobile.development.development.idp_mentee_view', 'ess_mobile.development.development.view'],
    'GET idp_target_by_nik' => ['ess_mobile.development.development.idp_task_view', 'ess_mobile.development.development.view'],
    'GET idp_actual_new' => ['ess_mobile.development.development.idp_task_view', 'ess_mobile.development.development.view'],
    'GET idp_actual_by_target_id' => ['ess_mobile.development.development.idp_task_view', 'ess_mobile.development.development.view'],
    'GET idp_actual_photo/{id}/{index}' => ['ess_mobile.development.development.idp_task_view', 'ess_mobile.development.development.view'],
    'GET talent_development' => 'ess_mobile.development.development.view',
    'GET talent_development_target_by_nik' => 'ess_mobile.development.development.view',
    'GET talent_development_actual_new' => 'ess_mobile.development.development.view',
    'GET talent_development_actual_by_target_id' => 'ess_mobile.development.development.view',
    'GET talent_development_actual_photo/{id}/{index}' => 'ess_mobile.development.development.view',
    'GET penilaian/{id}' => 'ess_mobile.development.development.view',
    'POST idp_actual' => 'ess_mobile.development.development.upload',
    'POST talent_development_actual' => 'ess_mobile.development.development.upload',
    'POST penilaian/{id}' => 'ess_mobile.development.development.upload',
    'POST idp_actual_review' => ['ess_mobile.development.development.idp_mentoring_review', 'ess_mobile.development.development.review'],
    'PUT idp_actual_review/{id}' => ['ess_mobile.development.development.idp_mentoring_review', 'ess_mobile.development.development.review'],
    'POST talent_development_actual_review' => 'ess_mobile.development.development.review',
    'PUT talent_development_actual_review/{id}' => 'ess_mobile.development.development.review',

    // TALENT REQUEST (PTK)
    'GET talent_request/access' => 'ess_mobile.talent_request.talent_request.view',
    'GET talent_request/vacant_positions' => 'ess_mobile.talent_request.talent_request.view',
    'GET talent_request/form_options' => 'ess_mobile.talent_request.talent_request.view',
    'GET talent_request/prefill' => 'ess_mobile.talent_request.talent_request.view',
    'GET talent_request/intern_units' => 'ess_mobile.talent_request.talent_request.view',
    'GET talent_request/intern_positions' => 'ess_mobile.talent_request.talent_request.view',
    'GET talent_request' => 'ess_mobile.talent_request.talent_request.view',
    'POST talent_request' => 'ess_mobile.talent_request.talent_request.create',
    'GET talent_request/{kode}' => 'ess_mobile.talent_request.talent_request.view',
    'PUT talent_request/{kode}/approve' => 'ess_mobile.talent_request.talent_request.approve',
    'PUT talent_request/{kode}/cancel' => 'ess_mobile.talent_request.talent_request.cancel',

    // EMAIL: sends arbitrary mail with attachments from storage/app, no screen should call it
    'GET send-email' => false,
    'POST send-email' => false,
];
