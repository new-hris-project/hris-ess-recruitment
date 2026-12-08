<?php

namespace App\Http\Controllers;

use App\Services\DinasRefusal;
use App\Models\TrnDinasNewModel;
use App\Services\DinasSuperiorDecisionService;
use Illuminate\Http\Request;

/**
 * Final approval by the trip's approver_nik for the current revision. Trips also show in the approval inbox.
 */
class DinasRequestApprovalController extends DinasRequestController
{
    // PATCH dinas_request/approve: id.
    public function approve(Request $request)
    {
        $this->decide($request->input('id', ''), function (TrnDinasNewModel $trip, string $user) {
            (new DinasSuperiorDecisionService())->approve($trip, $user);
        }, __('domain.business_trip_approved_c4bca8'));
    }

    // PATCH dinas_request/reject: id, reason. Final, also in a re-approval round (the whole trip is rejected).
    public function reject(Request $request)
    {
        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '') {
            $this->jsonFalse(DinasRefusal::key('reason_is_required')->payload());
        }

        $this->decide($request->input('id', ''), function (TrnDinasNewModel $trip, string $user) use ($reason) {
            (new DinasSuperiorDecisionService())->reject($trip, $user, $reason);
        }, __('domain.business_trip_rejected_84247e'));
    }

    private function decide($id, callable $decision, string $message): void
    {
        $user = (string) $this->getNik(request()->bearerToken());

        $this->in_transaction(function () use ($id, $decision, $user) {
            $decision($this->lock_trip($id), $user);
        }, __('domain.failed_to_save_the_approval_84b45d'));

        $this->answer($id, $user, $message);
    }
}
