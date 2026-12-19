<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\TrnCutiModel;

/**
 * Who may decide a cuti / izin / medical / attendance request and whether it still waits for that person. Read-only: the caller owns
 * the transaction, the writes, the notification and the response. A refusal is returned or thrown as ApprovalRefusal. Shared by
 * GeneralController::trn_approved / trn_rejected and (later) the approval email link.
 */
class RequestDecisionService
{
    public const LABELS = [
        'cuti' => 'Leave',
        'izin' => 'Permission',
        'dinas' => 'Business Trip',
        'medical' => 'Medical',
        'attendance' => 'Attendance',
    ];

    /** The type's name in the API message language (domain.trn_label_*); LABELS stays English for push and email. */
    public static function label(string $type): string
    {
        $key = 'domain.trn_label_' . $type;
        $text = __($key);

        return $text === $key ? (self::LABELS[$type] ?? ucfirst($type)) : $text;
    }

    /** Whether the employee has a superior other than themself (nik_superior_01 / _02): without one nobody can decide a request. */
    public function has_superior(string $nik): bool
    {
        $owner = BiodataModel::where('nik', $nik)->first(['nik', 'nik_superior_01', 'nik_superior_02']);

        return array_filter([(string) $owner?->nik_superior_01, (string) $owner?->nik_superior_02], fn (string $n): bool => $n !== '' && $n !== $nik) !== [];
    }

    /** Whether $nik is a direct superior of the owner of $trn (mst_biodata.nik_superior_01 / _02). */
    public function is_superior_of(object $trn, string $nik): bool
    {
        $owner = BiodataModel::where('nik', (string) $trn->nik)->first(['nik', 'nik_superior_01', 'nik_superior_02']);

        return in_array($nik, array_map(fn (mixed $n): string => (string) $n, [$owner?->nik_superior_01, $owner?->nik_superior_02]), true);
    }

    /**
     * Why $nik cannot decide on $trn now, or null when they can (the cancellation request of an approved cuti / izin is decided
     * elsewhere). Who: the employee's superior; a cuti at its final stage (salary-deduction days, already approved by the superior)
     * only its unpaid-leave approver. Status: a request already canceled, rejected or decided at this stage cannot be decided again.
     */
    public function refusal(string $type, object $trn, string $nik): ?ApprovalRefusal
    {
        $final_stage = $type == 'cuti' && isset($trn->approved_at) && ! isset($trn->approved_final_at);

        // a leave the superior approved: an unpaid-leave approver who comes after another one already decided gets "already processed"
        $late_final = $type == 'cuti' && isset($trn->approved_at) && isset($trn->approved_final_at)
            && ! $this->is_superior_of($trn, $nik) && app(LeaveSaldoService::class)->isPotongGajiApprover((string) $trn->nik, $nik);
        $allowed = $late_final || ($final_stage
            ? app(LeaveSaldoService::class)->isPotongGajiApprover((string) $trn->nik, $nik)
            : $this->is_superior_of($trn, $nik));
        if (! $allowed) {
            return new ApprovalRefusal($final_stage
                ? __('domain.only_the_assigned_unpaid_leave_approver_can_decide_this_leave_bc1eb5')
                : __('domain.only_the_employee_s_leader_can_decide_this_request_882bd7'), 403);
        }

        $processed = in_array($type, ['medical', 'attendance'])
            ? isset($trn->canceled_at) || isset($trn->approved_superior_at) || isset($trn->rejected_superior_at) || isset($trn->approved_hrd_at) || isset($trn->rejected_hrd_at)
            : isset($trn->canceled_at) || isset($trn->rejected_at) || ($type == 'cuti' ? isset($trn->approved_final_at) : isset($trn->approved_at));

        return $processed ? new ApprovalRefusal(__('domain.value_has_already_been_processed_d1b41e', ['arg1' => self::label($type)])) : null;
    }

    /**
     * Sequential cuti approval: the superior first (approved_at / by), then for a request with salary-deduction days one of the unpaid-leave approvers
     * (LeaveSaldoService::potongGajiApprovers: HRIS User Group right + data scope; approved_final_at / by). Without such days, or when the superior is one of them, the final
     * approval is filled together with the superior's. Call refusal() first. Loads cuti_detail on $trn.
     *
     * @return array{final: bool, final_approver: ?string, final_approvers: list<string>} 'final' tells whether this decision completes the cuti
     * @throws ApprovalRefusal
     */
    public function cuti_plan(TrnCutiModel $trn, string $nik): array
    {
        $trn->load('cuti_detail');

        if (isset($trn->canceled_at) || isset($trn->rejected_at) || isset($trn->approved_final_at)) {
            throw new ApprovalRefusal(__('domain.leave_has_already_been_processed_c0a5fc'));
        }

        $saldo = app(LeaveSaldoService::class);
        $needs_final = $saldo->needsFinalApproval($trn);
        $final_approvers = $needs_final ? $saldo->potongGajiApprovers((string) $trn->nik) : [];
        $final_approver = $final_approvers[0] ?? null;

        if ($needs_final && $final_approver === null) {
            throw new ApprovalRefusal(__('domain.unpaid_leave_approval_has_not_been_set_for_this_employee_s_company_and_locat_573983'), 400, 'unpaid_leave_approval_not_set');
        }

        $superior_stage = ! isset($trn->approved_at);
        if (! $superior_stage && ! in_array($nik, $final_approvers, true)) {
            throw new ApprovalRefusal(__('domain.only_the_assigned_unpaid_leave_approver_can_approve_this_leave_bab38d'), 403);
        }

        return ['final' => ! $superior_stage || ! $needs_final || in_array($nik, $final_approvers, true), 'final_approver' => $final_approver, 'final_approvers' => $final_approvers];
    }
}
