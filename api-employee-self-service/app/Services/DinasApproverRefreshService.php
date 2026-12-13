<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\TrnDinasCancellationModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasRescheduleRequestModel;

/**
 * A trip approval is stored on the request (approver_nik) when it is made. When the requester's superior changes while it
 * is still waiting, the new superior must be the one who sees and decides it (decision 13-12-2026), so waiting requests
 * are pointed at the current superior before the inbox or the reminder reads them.
 */
class DinasApproverRefreshService
{
    public function sync(): void
    {
        $approvers = new DinasApproverService();

        foreach (TrnDinasNewModel::whereStatus(TrnDinasNewModel::STATUS_PENDING_SUPERIOR)->whereNull('kode_candidate')->get() as $trip) {
            try {
                $current = $approvers->resolve_for_trip((int)($trip->employee_travels ?? 1), (string)$trip->nik, (string)$trip->created_by);
            } catch (\Throwable) {
                continue;
            }
            if ($current !== (string)$trip->approver_nik) {
                $trip->approver_nik = $current;
                $trip->saveQuietly();
            }
        }

        foreach (TrnDinasCancellationModel::where('status', 'pending')->get() as $request) {
            $this->move($request, (string)$request->requested_by, $approvers);
        }

        foreach (TrnDinasRescheduleRequestModel::where('status', 'waiting_superior')->get() as $request) {
            $this->move($request, (string)$request->created_by, $approvers);
        }
    }

    private function move($request, string $by, DinasApproverService $approvers): void
    {
        $current = $approvers->requester_superior(BiodataModel::where('nik', $by)->first());
        if ($current && $current !== $by && $current !== (string)$request->approver_nik) {
            $request->approver_nik = $current;
            $request->saveQuietly();
        }
    }
}
