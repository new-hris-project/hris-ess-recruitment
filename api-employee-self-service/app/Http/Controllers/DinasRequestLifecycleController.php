<?php

namespace App\Http\Controllers;

use App\Models\TrnDinasBookingRoundModel;
use App\Models\TrnDinasCancellationModel;
use App\Models\TrnDinasHotelModel;
use App\Models\TrnDinasTransportModel;
use App\Services\DinasBookingRoundService;
use App\Services\DinasCancellationService;
use App\Services\DinasRefusal;
use Illuminate\Http\Request;

class DinasRequestLifecycleController extends DinasRequestController
{
    public function confirm_transport(Request $request)
    {
        return $this->booking_action($request, TrnDinasTransportModel::class, true);
    }

    public function confirm_hotel(Request $request)
    {
        return $this->booking_action($request, TrnDinasHotelModel::class, true);
    }

    public function request_transport_cancellation(Request $request)
    {
        return $this->booking_action($request, TrnDinasTransportModel::class, false);
    }

    public function request_hotel_cancellation(Request $request)
    {
        return $this->booking_action($request, TrnDinasHotelModel::class, false);
    }

    private function booking_action(Request $request, string $class, bool $confirm)
    {
        $input = $request->all();
        $by = (string) $this->getNik($request->bearerToken());
        $result = null;
        $this->in_transaction(function () use ($input, $by, $class, $confirm, &$result) {
            $rounds = new DinasBookingRoundService();
            [$row, $trip] = $rounds->lock_booking($class, $input['id'] ?? '');
            if ($trip->kode_candidate !== null || ($confirm ? ! $rounds->may_confirm($trip, $by) : $trip->created_by !== $by)) {
                throw DinasRefusal::key('offer_requester_or_confirmer_only');
            }
            (new DinasCancellationService())->refuse_if_cancellation_pending($trip);
            $round = $rounds->expected($row, $input['id_round'] ?? '');
            if ($confirm) {
                if (! in_array($input['decision'] ?? '', ['accept', 'reject'], true)) {
                    throw DinasRefusal::key('offer_decision_invalid');
                }
                $reason = $input['reason'] ?? null;
                if ($reason !== null && ! is_string($reason)) {
                    throw DinasRefusal::key('reason_must_be_text');
                }
                $result = $rounds->confirm($row, $round->id, $input['offer_version'] ?? '', $input['decision'] === 'accept', $reason, $by);
            } else {
                if (! is_string($input['reason'] ?? null) || trim($input['reason']) === '') {
                    throw DinasRefusal::key('reason_is_required');
                }
                $result = (new DinasCancellationService())->request_booking_cancellation($round, trim($input['reason']), $by);
            }
        }, 'Failed to update booking lifecycle');

        return $this->jsonTrue(['message' => $confirm ? 'Offer decision recorded' : 'Supplier cancellation requested', 'data' => $result]);
    }

    public function submit_cancellation(Request $request)
    {
        $input = $request->all();
        $by = (string) $this->getNik($request->bearerToken());
        $result = null;
        $this->in_transaction(function () use ($input, $by, &$result) {
            $trip = $this->lock_trip($input['id'] ?? '');
            if (! is_string($input['reason'] ?? null)) {
                throw DinasRefusal::key('reason_is_required');
            }
            $result = (new DinasCancellationService())->request_trip($trip, $input['revision'] ?? '', trim($input['reason']), $by);
        }, 'Failed to submit cancellation request');

        // After commit; a repeated identical submit returns the same pending request and mails the superior again with fresh links.
        (new \App\Services\ApprovalEmailService())->send_dinas_cancellation($result->id);

        return $this->jsonTrue(['message' => 'Dinas cancellation request submitted', 'data' => $result]);
    }

    public function approve_cancellation(Request $request)
    {
        return $this->decide_cancellation($request, true);
    }

    public function reject_cancellation(Request $request)
    {
        return $this->decide_cancellation($request, false);
    }

    private function decide_cancellation(Request $request, bool $approve)
    {
        $input = $request->all();
        $by = (string) $this->getNik($request->bearerToken());
        $result = null;
        $this->in_transaction(function () use ($input, $by, $approve, &$result) {
            $reference = TrnDinasCancellationModel::find($input['id'] ?? '');
            if (! $reference) {
                throw DinasRefusal::key('cancellation_request_not_found');
            }
            $trip = $this->lock_trip($reference->id_dinas);
            $locked = TrnDinasCancellationModel::where('id', $reference->id)->lockForUpdate()->firstOrFail();
            $reason = $input['reason'] ?? null;
            if ($reason !== null && ! is_string($reason)) {
                throw DinasRefusal::key('reason_must_be_text');
            }
            $result = (new DinasCancellationService())->decide_trip($trip, $locked, $input['revision'] ?? '', $approve, $reason, $by);
        }, 'Failed to decide cancellation request');

        return $this->jsonTrue(['message' => 'Dinas cancellation decision recorded', 'data' => $result]);
    }

    public function cancellation_inbox(Request $request)
    {
        $by = (string) $this->getNik($request->bearerToken());
        $input = $request->all();
        $query = TrnDinasCancellationModel::where('approver_nik', $by);
        if (($input['history'] ?? '0') !== '1') {
            $query->where('status', 'pending');
        }

        return $this->jsonTrue(['message' => 'Dinas cancellation inbox', 'data' => $query->orderByDesc('id')->paginate(20)]);
    }

    public function cancellation_history(Request $request)
    {
        $input = $request->all();
        $by = (string) $this->getNik($request->bearerToken());
        $id = $input['id_dinas'] ?? '';
        // The designated cancellation superior may differ from the original trip approver.
        $designated = TrnDinasCancellationModel::where('id_dinas', $id)->where('approver_nik', $by)->exists();
        if (! $designated) {
            $this->visible_trip($id, $by);
        }

        return $this->jsonTrue(['message' => 'Dinas cancellation history', 'data' => TrnDinasCancellationModel::where('id_dinas', $id)->orderByDesc('id')->paginate(20)]);
    }

    public function booking_history(Request $request)
    {
        $input = $request->all();
        $by = (string) $this->getNik($request->bearerToken());
        $trip = $this->visible_trip($input['id_dinas'] ?? '', $by);

        return $this->jsonTrue(['message' => 'Booking history', 'data' => TrnDinasBookingRoundModel::where('id_dinas', $trip->id)
            ->with(['events' => fn ($q) => $q->orderBy('id'), 'cancellations'])->orderBy('id')->paginate(20)]);
    }
}
