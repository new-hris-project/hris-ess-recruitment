<?php

namespace App\Http\Controllers;

use App\Models\TrnDinasHotelModel;
use App\Models\TrnDinasRescheduleRequestModel;
use App\Models\TrnDinasTransportModel;
use App\Services\ApprovalEmailService;
use App\Services\DinasBookingRoundService;
use App\Services\DinasCancellationService;
use App\Services\DinasRefusal;
use App\Services\DinasRescheduleService;
use Illuminate\Http\Request;

class DinasRescheduleController extends DinasRequestController
{
    public function transport(Request $request): void { $this->request_reschedule($request, TrnDinasTransportModel::class); }
    public function hotel(Request $request): void { $this->request_reschedule($request, TrnDinasHotelModel::class); }

    private function request_reschedule(Request $request, string $class): void
    {
        $by = (string) $this->getNik($request->bearerToken());
        $result = null;
        $this->in_transaction(function () use ($request, $class, $by, &$result): void {
            [$row] = (new DinasBookingRoundService())->lock_booking($class, $request->input('id'));
            $result = (new DinasRescheduleService())->request($row, $request->all(), $by);
        }, 'Failed to request reschedule');
        if ($result->status === 'waiting_superior') {
            (new ApprovalEmailService())->send_dinas_reschedule((int) $result->id);
        }
        $this->jsonTrue(['message' => __('domain.dinas_reschedule_requested'), 'data' => $result]);
    }

    public function inbox(Request $request): void
    {
        $by = (string) $this->getNik($request->bearerToken());
        $data = TrnDinasRescheduleRequestModel::where('approver_nik', $by)->where('status', 'waiting_superior')
            ->where('created_by', '<>', $by)->orderByDesc('id')->paginate(20);
        $this->jsonTrue(['data' => $data->items(), 'current_page' => $data->currentPage(), 'total_page' => $data->lastPage()]);
    }

    public function decide(Request $request): void
    {
        $by = (string) $this->getNik($request->bearerToken());
        $result = null;
        $this->in_transaction(function () use ($request, $by, &$result): void {
            $record = $this->locked_request($request);
            $approve = $request->input('approve');
            // An empty "reason" reaches here as null (ConvertEmptyStringsToNull), so treat null like a missing key.
            /** @var mixed $reason */
            $reason = $request->input('reason') ?? '';
            if (! in_array($approve, [0, 1, '0', '1', false, true], true) || ! is_string($reason)) {
                throw DinasRefusal::key('approve_must_be_0_or_1_and_reason_must_be_text');
            }
            $result = (new DinasRescheduleService())->decide_superior($record, (bool) $approve, $reason, $by);
        }, 'Failed to decide reschedule');
        $this->jsonTrue(['message' => __('domain.dinas_reschedule_decided'), 'data' => $result]);
    }



    private function locked_request(Request $request): TrnDinasRescheduleRequestModel
    {
        $id = $request->input('id');
        $reference = is_scalar($id) ? TrnDinasRescheduleRequestModel::find($id) : null;
        if (! $reference) {
            throw DinasRefusal::key('reschedule_request_not_found');
        }
        $class = $reference->item_type === 'transport' ? TrnDinasTransportModel::class : TrnDinasHotelModel::class;
        [$row, $trip] = (new DinasBookingRoundService())->lock_booking($class, $reference->item_id);
        if ($error = $this->closed_refusal($trip)) { throw $error; }
        (new DinasCancellationService())->refuse_if_cancellation_pending($trip);
        (new DinasBookingRoundService())->expected($row, $request->input('id_round'));

        return TrnDinasRescheduleRequestModel::where('id', $reference->id)->lockForUpdate()->firstOrFail();
    }
}
