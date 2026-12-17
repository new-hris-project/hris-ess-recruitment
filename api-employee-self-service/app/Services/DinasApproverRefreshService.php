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

        $trips = TrnDinasNewModel::whereStatus(TrnDinasNewModel::STATUS_PENDING_SUPERIOR)->whereNull('kode_candidate')->get();
        $cancellations = TrnDinasCancellationModel::where('status', 'pending')->get();
        $reschedules = TrnDinasRescheduleRequestModel::where('status', 'waiting_superior')->get();
        // every requester in one HRIS call; one by one, the inbox got slower with each trip that waits in the company
        app(\App\Hris\HrisLive::class)->loadEmployees([...$trips->pluck('nik'), ...$trips->pluck('created_by'),
            ...$cancellations->pluck('requested_by'), ...$reschedules->pluck('created_by')]);

        foreach ($trips as $trip) {
            try {
                // same rule as when the approver was stored: a new trip by the superior of nik (a trip made in HRIS, guest trips
                // included, has another creator), a changed one by the superior of who made it (DinasApprovalService)
                $current = (int)$trip->revision > 1
                    ? $approvers->requester_superior(BiodataModel::where('nik', $trip->created_by)->first())
                    : $approvers->resolve((string)$trip->nik, (string)$trip->created_by);
            } catch (\Throwable) {
                continue;
            }
            if ($current && $current !== (string)$trip->approver_nik) {
                $trip->approver_nik = $current;
                $trip->saveQuietly();
            }
        }

        foreach ($cancellations as $request) {
            $this->move($request, (string)$request->requested_by, $approvers);
        }

        foreach ($reschedules as $request) {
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
