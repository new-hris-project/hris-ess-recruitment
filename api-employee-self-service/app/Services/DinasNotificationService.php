<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\TrnDinasBookingRoundModel;
use App\Models\TrnDinasChangeLogModel;
use App\Models\TrnDinasHotelModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasRescheduleRequestModel;
use App\Models\TrnDinasTransportModel;
use App\Support\AfterResponse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Delivery runs after commit and cannot roll back a booking or requester edit. Every event is also stored for the inbox
 * (DinasInboxService); its key makes a retry or a repeated call insert nothing.
 */
class DinasNotificationService
{
    public const OM_EMAIL_KEY = 'hris_web.om.ess_transport_accommodation.send_email';

    /**
     * An approver is asked to decide on a trip, a cancellation or a reschedule. Push only: ApprovalEmailService sends the email with
     * the Approve / Reject links. Call it after the request committed; a failed push is only logged.
     */
    public function approval_requested(string $id_dinas, string $nik, string $title, string $body): void
    {
        $this->push([$nik], $title, $body, $id_dinas);
    }

    /**
     * The trip is approved (by the superior, OM or the golden ticket): OM can start booking. OM gets an inbox row and an email, no push
     * (see remind_unbooked). The requester and the employee traveller get an email and a push; $auto says the system approved it.
     * A guest or candidate has no account and is told by OM's issued notice instead. Only the first call per revision notifies.
     */
    public function approved(string $id, bool $auto = false): void
    {
        $this->after_commit('Dinas approval notification failed', $id, function () use ($id, $auto): void {
            $trip = TrnDinasNewModel::find($id);
            if ($trip && $trip->approved_final_at && ! $trip->canceled_at && ! $trip->rejected_at
                && (new DinasInboxService())->record('approved:'.$id.':'.$trip->revision, $id, 'approved', 'om', null,
                    'Trip approved', 'Book transport and hotel')) {
                $this->send($this->om_niks(), 'Business trip approved', 'Business trip '.$id.' is approved. Book transport and hotel.');
                // Mobil Pool asked with the trip now waits for Office Management (18-12-2026)
                MobilPoolService::trip_approved($id);
                $people = (new DinasBookingRoundService())->confirmers($trip);
                $text = $auto ? 'Business trip '.$id.' was approved automatically by the system.' : 'Business trip '.$id.' was approved.';
                $this->send($people, 'Business trip approved', $text);
                $this->push($people, 'Business trip approved', $text, $id);
            }
        });
    }

    /** The superior rejected the trip: the requester is told with the reason. The decision is final, so this runs once. */
    public function rejected(string $id): void
    {
        $this->after_commit('Dinas rejection notification failed', $id, function () use ($id): void {
            $trip = TrnDinasNewModel::find($id);
            if ($trip && $trip->rejected_at && $trip->created_by) {
                $reason = trim((string) $trip->rejected_reason);
                $text = 'The superior rejected business trip '.$id.'.'.($reason !== '' ? ' Reason: '.$reason : '');
                $this->send([$trip->created_by], 'Business trip rejected', $text);
                $this->push([$trip->created_by], 'Business trip rejected', $text, $id);
            }
        });
    }

    /** The requester accepted or rejected a booking offer of a transport or hotel row. */
    public function offer_decided(TrnDinasBookingRoundModel $round, bool $accept): void
    {
        $row = $round->id_transport ? 'transport' : 'hotel';
        $this->after_commit('Dinas offer notification failed', $round->id_dinas, function () use ($round, $accept, $row): void {
            $change = ucfirst($row).' offer '.($accept ? 'accepted' : 'rejected').' by the requester';
            $next = $accept ? 'Issue the '.$row : 'Publish a new offer';
            if ((new DinasInboxService())->record('offer:'.$round->id.':'.$round->offer_version.':'.($accept ? 'accepted' : 'rejected'), $round->id_dinas,
                $accept ? 'offer_accepted' : 'offer_rejected', 'om', null, $change, $next, $row, (int) ($round->id_transport ?: $round->id_hotel))) {
                $this->email_om($round->id_dinas, 'Business trip offer '.($accept ? 'accepted' : 'rejected'), 'Business trip '.$round->id_dinas.': '.$change.'. Next: '.$next.'.');
            }
        });
    }

    /** A city of a booked row changed: OM has to publish a new offer before it can be accepted or issued. */
    public function new_offer_needed(TrnDinasBookingRoundModel $round): void
    {
        $row = $round->id_transport ? 'transport' : 'hotel';
        $this->after_commit('Dinas offer notification failed', $round->id_dinas, function () use ($round, $row): void {
            if ((new DinasInboxService())->record('needs_offer:'.$round->id.':'.$round->offer_version, $round->id_dinas, 'offer_needed', 'om', null,
                ucfirst($row).' city changed by the requester', 'Publish a new offer', $row, (int) ($round->id_transport ?: $round->id_hotel))) {
                $this->email_om($round->id_dinas, 'Business trip needs a new offer', 'Business trip '.$round->id_dinas.': the requester changed the city of the '.$row.'. Publish a new offer.');
            }
        });
    }

    /** A supplier booking has to be cancelled with the supplier. */
    public function supplier_follow_up(TrnDinasBookingRoundModel $round, int $id_cancellation): void
    {
        $row = $round->id_transport ? 'transport' : 'hotel';
        $this->after_commit('Dinas supplier follow-up notification failed', $round->id_dinas, function () use ($round, $id_cancellation, $row): void {
            if ((new DinasInboxService())->record('supplier:'.$id_cancellation, $round->id_dinas, 'supplier_follow_up', 'om', null,
                'Supplier cancellation requested for the '.$row, 'Cancel with the supplier', $row, (int) ($round->id_transport ?: $round->id_hotel))) {
                $this->email_om($round->id_dinas, 'Supplier cancellation needed', 'Business trip '.$round->id_dinas.': cancel the '.$row.' with the supplier.');
            }
        });
    }

    /** OM answered "not available" for a booked item: the trip cancellation ended and the ticket stays. */
    public function trip_cancellation_denied(string $id, int $id_cancellation, string $reason): void
    {
        $this->after_commit('Dinas cancellation notification failed', $id, function () use ($id, $id_cancellation, $reason): void {
            $trip = TrnDinasNewModel::find($id);
            if ($trip && $trip->created_by) {
                (new DinasInboxService())->record('trip_cancel_denied:'.$id_cancellation, $id, 'trip_cancel_denied', 'person', $trip->created_by,
                    'Cancellation not possible: '.$reason, 'The booking stays as it is');
                $this->send([$trip->created_by], 'Business trip cancellation not possible',
                    'Office Management could not cancel the booked items of business trip '.$id.'. The booking stays as it is. Reason: '.$reason);
                $this->push([$trip->created_by], 'Cancellation not possible', $reason, $id);
            }
        });
    }

    /** Every booked item was cancelled with the supplier and the trip is now canceled. */
    public function trip_canceled(string $id, int $id_cancellation): void
    {
        $this->after_commit('Dinas cancellation notification failed', $id, function () use ($id, $id_cancellation): void {
            $trip = TrnDinasNewModel::find($id);
            if ($trip && $trip->created_by) {
                (new DinasInboxService())->record('trip_canceled:'.$id_cancellation, $id, 'trip_canceled', 'person', $trip->created_by,
                    'The trip is canceled and its bookings were cancelled', 'No action needed');
                $this->send([$trip->created_by], 'Business trip canceled',
                    'Business trip '.$id.' is canceled and all its bookings were cancelled with the supplier.');
                $this->push([$trip->created_by], 'Business trip canceled', 'Trip '.$id.' is canceled and its bookings were cancelled.', $id);
            }
        });
    }

    /** The superior rejected the trip cancellation: the trip stays as it is. */
    public function trip_cancellation_rejected(string $id, int $id_cancellation, string $reason): void
    {
        $this->after_commit('Dinas cancellation notification failed', $id, function () use ($id, $id_cancellation, $reason): void {
            $trip = TrnDinasNewModel::find($id);
            if ($trip && $trip->created_by) {
                (new DinasInboxService())->record('trip_cancel_rejected:'.$id_cancellation, $id, 'trip_cancel_rejected', 'person', $trip->created_by,
                    'Cancellation rejected by the superior: '.$reason, 'The trip stays as it is');
                $this->send([$trip->created_by], 'Business trip cancellation rejected',
                    'The superior rejected the cancellation of business trip '.$id.'. The trip stays as it is. Reason: '.$reason);
                $this->push([$trip->created_by], 'Cancellation rejected', $reason, $id);
            }
        });
    }

    /** The superior approved the cancellation and nothing was booked, so the trip is canceled without OM. */
    public function trip_canceled_unbooked(string $id, int $id_cancellation): void
    {
        $this->after_commit('Dinas cancellation notification failed', $id, function () use ($id, $id_cancellation): void {
            $trip = TrnDinasNewModel::find($id);
            if ($trip && $trip->created_by) {
                (new DinasInboxService())->record('trip_canceled_unbooked:'.$id_cancellation, $id, 'trip_canceled_unbooked', 'person', $trip->created_by,
                    'The superior approved the cancellation and the trip is canceled', 'No action needed');
                $this->send([$trip->created_by], 'Business trip canceled',
                    'The superior approved the cancellation of business trip '.$id.'. The trip is canceled.');
                $this->push([$trip->created_by], 'Business trip canceled', 'The superior approved the cancellation of trip '.$id.'.', $id);
            }
        });
    }

    /**
     * The superior approved the trip cancellation but items are booked: OM now cancels them with the suppliers and the trip stays frozen
     * until then, so the requester is told the superior has answered. Email and push only, no inbox row: the inbox gets its row from
     * trip_canceled or trip_cancellation_denied when OM is done. Runs once, because a repeated identical decision returns early.
     */
    public function trip_cancellation_approved_booked(string $id): void
    {
        $this->after_commit('Dinas cancellation notification failed', $id, function () use ($id): void {
            $trip = TrnDinasNewModel::find($id);
            if ($trip && $trip->created_by) {
                $text = 'The superior approved the cancellation of business trip '.$id.'. Office Management is now cancelling its bookings with the suppliers. You will be told when the trip is canceled.';
                $this->send([$trip->created_by], 'Business trip cancellation approved', $text);
                $this->push([$trip->created_by], 'Cancellation approved', $text, $id);
            }
        });
    }

    /** The superior rejected a reschedule request: the booking keeps its dates. The person who asked is told. */
    public function reschedule_rejected(string $id, int $id_request, string $reason): void
    {
        $this->reschedule_answer($id, $id_request, 'reschedule_rejected', 'Reschedule rejected by the superior: '.$reason,
            'Business trip reschedule rejected', 'The superior rejected your reschedule request for business trip '.$id.'. The booking keeps its dates. Reason: '.$reason);
    }

    /** OM answered that the new date or time is not available: the booking keeps its dates. The person who asked is told. */
    public function reschedule_unavailable(string $id, int $id_request, string $reason): void
    {
        $this->reschedule_answer($id, $id_request, 'reschedule_unavailable', 'Reschedule not available: '.$reason,
            'Business trip reschedule not available', 'Office Management could not reschedule the booking of business trip '.$id.'. The booking keeps its dates. Reason: '.$reason);
    }

    private function reschedule_answer(string $id, int $id_request, string $kind, string $change, string $subject, string $message): void
    {
        $this->after_commit('Dinas reschedule notification failed', $id, function () use ($id, $id_request, $kind, $change, $subject, $message): void {
            $request = TrnDinasRescheduleRequestModel::find($id_request);
            if ($request && $request->created_by) {
                (new DinasInboxService())->record($kind.':'.$id_request, $id, $kind, 'person', $request->created_by,
                    $change, 'The booking keeps its dates', $request->item_type, (int) $request->item_id);
                $this->send([$request->created_by], $subject, $message);
                $this->push([$request->created_by], $subject, $change, $id);
            }
        });
    }

    /** OM issued one or more passengers of a row. Passengers issued within the same minute are one event. */
    public function issued(string $id, string $row, int $row_id): void
    {
        $this->after_commit('Dinas issue notification failed', $id, function () use ($id, $row, $row_id): void {
            $trip = TrnDinasNewModel::find($id);
            if (! $trip) {
                return;
            }
            $inbox = new DinasInboxService();
            $outside = $this->outside_passengers($row, $row_id);
            foreach (array_unique(array_filter([$trip->created_by, $trip->nik])) as $nik) {
                // Only a new inbox row notifies: passengers issued in the same minute are one event.
                if ($inbox->record('issued:'.$row.':'.$row_id.':'.$nik.':'.Carbon::now()->format('YmdHi'), $id, 'issued', 'person', $nik,
                    ucfirst($row).' issued by Office Management', 'No action needed', $row, $row_id)) {
                    $text = 'Business trip '.$id.': your '.$row.' was issued by Office Management.';
                    // A guest or candidate has no account and no email on file: the requester gets their names and forwards the ticket.
                    $note = $outside && $nik === $trip->created_by
                        ? ' It includes '.implode(', ', $outside).', who cannot be emailed from here. Please forward the ticket details to them.' : '';
                    $this->send([$nik], ucfirst($row).' issued', $text.$note);
                    $this->push([$nik], ucfirst($row).' issued', $text, $id);
                }
            }
        });
    }

    /** @return array<int, string> Names of the issued guests and candidates of a transport or hotel row. */
    private function outside_passengers(string $row, int $row_id): array
    {
        $model = $row === 'hotel' ? TrnDinasHotelModel::find($row_id) : TrnDinasTransportModel::find($row_id);
        $names = [];
        foreach ($model ? $model->passengers()->whereNotNull('issued_at')->with('passenger')->get() : [] as $link) {
            $passenger = $link->passenger;
            if ($passenger && ($passenger->passenger_type === 'guest' || $passenger->is_candidate)) {
                $names[] = trim((string) $passenger->guest_name) !== '' ? trim((string) $passenger->guest_name) : 'a candidate';
            }
        }

        return array_values(array_unique($names));
    }

    /** $version is the offer version when the caller has one, so a retry of the same offer is not announced twice. */
    public function booked(string $id, ?string $version = null): void
    {
        $this->after_commit('Dinas booking notification failed', $id, function () use ($id, $version): void {
            $trip = TrnDinasNewModel::find($id);
            if ($trip) {
                $niks = (new DinasBookingRoundService())->confirmers($trip);
                $inbox = new DinasInboxService();
                foreach ($niks as $nik) {
                    $inbox->record('booked:'.$id.':'.$nik.':'.($version ?? Str::uuid()->toString()), $id, 'booked', 'person', $nik,
                        'A booking is ready', 'Confirm or reject the offer');
                }
                $this->send($niks, 'Business trip booking ready',
                    'A booking for business trip '.$id.' is ready. Review the current offer and confirm or reject it.');
                $this->push($niks, 'A booking is ready', 'Business trip '.$id.': confirm or reject the offer.', $id);
            }
        });
    }

    public function changed(string $id): void
    {
        $this->after_commit('Dinas change notification failed', $id, function () use ($id): void {
            $trip = TrnDinasNewModel::find($id);
            if (! $trip || ! $trip->approved_final_at) {
                return;
            }
            $ids = TrnDinasChangeLogModel::where('id_dinas', $id)->where('notification_pending', 1)->pluck('id');
            if ($ids->isEmpty()) {
                return;
            }
            // One event per submission: the newest pending log row names it, and a retry of the email reuses the same key.
            (new DinasInboxService())->record('changed:'.$id.':'.$ids->max(), $id, 'changed', 'om', null,
                'The requester changed the trip', 'Review the change log before booking or issuing');
            AfterResponse::run(function () use ($id, $ids): void {
                if ($this->deliver($this->om_niks(), 'Business trip changed', 'The requester changed business trip '.$id.'. Review its change log before booking or issuing.')) {
                    TrnDinasChangeLogModel::whereIn('id', $ids)->update(['notification_pending' => false]);
                }
            });
        });
    }

    /**
     * Reminds OM of approved trips that leave within $days and still need booking. The claimer gets it when someone claimed the
     * trip. One reminder per trip per day; a booked trip leaves the queue, so the reminders stop by themselves.
     */
    public function remind_unbooked(int $days): int
    {
        $today = Carbon::today();
        $trips = (new DinasListQueryService())->not_arranged(TrnDinasNewModel::query())
            ->whereBetween('start_date', [$today->toDateString(), $today->copy()->addDays($days)->toDateString()])->get();
        $inbox = new DinasInboxService();
        $sent = 0;
        foreach ($trips as $trip) {
            $audience = $trip->claimed_by ? 'person' : 'om';
            $message = 'Business trip '.$trip->id.' leaves on '.$trip->start_date.' and still needs booking.';
            if ($inbox->record('reminder:'.$trip->id.':'.$today->format('Ymd'), $trip->id, 'reminder', $audience, $trip->claimed_by,
                'Trip leaves on '.$trip->start_date.' and is not fully booked', 'Book transport and hotel')) {
                $sent++;
                // No phone push here: visible_trip does not admit an OM user by role, so a tapped push could say "trip not found".
                $this->send($trip->claimed_by ? [$trip->claimed_by] : $this->om_niks(), 'Business trip needs booking', $message);
            }
        }

        return $sent;
    }

    /**
     * Email for an OM-only event: the OM user who claimed the trip, else every active OM seat. No push, for the reason given in
     * remind_unbooked.
     */
    private function email_om(string $id, string $subject, string $message): void
    {
        $claimed_by = TrnDinasNewModel::where('id', $id)->value('claimed_by');
        $this->send($claimed_by ? [$claimed_by] : $this->om_niks(), $subject, $message);
    }

    /**
     * Who gets the emails meant for OM: the holders of the "Send Email OM" action (role, not the organization structure).
     *
     * @return array<int, string>
     */
    private function om_niks(): array
    {
        return app(AccessKeyService::class)->holders(self::OM_EMAIL_KEY);
    }

    private function after_commit(string $failure, string $id, callable $work): void
    {
        DB::connection('ess_transaction')->afterCommit(function () use ($failure, $id, $work): void {
            try {
                $work();
            } catch (Throwable $e) {
                Log::error($failure, ['id_dinas' => $id, 'error' => $e->getMessage()]);
            }
        });
    }

    /**
     * Push to the phones of people. It goes straight to PushNotificationService, not NotificationService::send, which would also
     * write a row to the /notification inbox: the app already shows these events from /dinas_notification. context and
     * context_id let the app open the trip when the push is tapped. A failed push is only logged.
     */
    private function push(array $niks, string $title, string $body, string $id): void
    {
        try {
            AfterResponse::run(fn () => app(PushNotificationService::class)->sendToNiks($niks, $title, $body, null, ['context' => 'dinas_request', 'context_id' => $id]));
        } catch (Throwable $e) {
            Log::error('Dinas push notification failed', ['id_dinas' => $id, 'error' => $e->getMessage()]);
        }
    }

    /** The email goes out after the answer (AfterResponse); a failure is only logged. */
    private function send(array $niks, string $subject, string $message): void
    {
        AfterResponse::run(fn () => $this->deliver($niks, $subject, $message));
    }

    /** One failing address never blocks the others. False only when every delivery failed, so the caller can retry later. */
    private function deliver(array $niks, string $subject, string $message): bool
    {
        return (new StaffEmailService())->send($niks, $subject, $message, [], ['source' => 'dinas']);
    }
}
