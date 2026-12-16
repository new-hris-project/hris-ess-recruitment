<?php

// Keep in sync with api-hris/app/Services/ApprovalEmailService.php

namespace App\Services;

use App\Support\AfterResponse;
use RuntimeException;

use App\Mail\ApprovalRequestEmail;
use App\Mail\ESSEmail;
use App\Models\TrnUserLanguageModel;
use App\Models\BiodataModel;
use App\Models\TrnApprovalEmailTokenModel;
use App\Models\TrnCutiModel;
use App\Models\TrnDinasCancellationModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasRescheduleRequestModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Emails the current approver of a request with one-tap Approve / Reject links (design: docs/superpowers/specs/
 * 2026-11-03-approval-request-email-design.md). Call AFTER the request's transaction committed. Never throws: a failed email
 * must not break the submit. Opening a link is handled by ApprovalLinkService.
 */
class ApprovalEmailService
{
    protected function trip_for_email(string $id): ?TrnDinasNewModel
    {
        return TrnDinasNewModel::find($id);
    }

    public const DINAS = 'dinas';

    public const DINAS_CANCELLATION = 'dinas_cancellation';
    public const DINAS_RESCHEDULE = 'dinas_reschedule';

    public const CUTI = 'cuti';
    public const IZIN = 'izin';
    public const MEDICAL = 'medical';
    /** Request types of the leave and medical approval (step 'superior'). */
    public const REQUESTS = [self::CUTI, self::IZIN, self::MEDICAL];
    /** An attendance correction is only emailed for its cancellation (step 'cancellation'): its approval has no email. */
    public const ATTENDANCE = 'attendance';

    /**
     * Superior step of a new cuti / izin / medical request: one email for each superior of the owner who may decide it now (the push
     * to them is TransactionNotificationService::submitted). A failure for one superior does not stop the other. Never throws.
     */
    public function send_request(string $type, string $id): void
    {
        try {
            $trn = (new RequestApprovalDescriber())->find($type, $id);
            $owner = $trn ? BiodataModel::where('nik', (string) $trn->nik)->first(['nik', 'nik_superior_01', 'nik_superior_02']) : null;
            if (! $trn || ! $owner) {
                return;
            }
            $niks = array_values(array_unique(array_filter([(string) $owner->nik_superior_01, (string) $owner->nik_superior_02])));
            foreach ($niks as $nik) {
                try {
                    if ($nik !== (string) $trn->nik && (new RequestDecisionService())->refusal($type, $trn, $nik) === null) {
                        $this->send($type, $id, 'superior', 1, $nik);
                    }
                } catch (Throwable $e) {
                    Log::error("Approval email not sent: {$e->getMessage()}", ['type' => $type, 'id' => $id, 'nik' => $nik]);
                }
            }
        } catch (Throwable $e) {
            Log::error("Approval email not sent: {$e->getMessage()}", ['type' => $type, 'id' => $id]);
        }
    }

    /**
     * The owner of an approved cuti / izin asked to cancel it (LeaveController::cancel_leave): one email for each superior of the
     * owner, with Approve / Reject links for the cancellation (step 'cancellation'). Nothing is sent unless the cancellation still
     * waits for a decision. Call after the request was saved. Never throws.
     */
    public function send_cancel_request(string $type, string $id): void
    {
        try {
            $trn = (new RequestApprovalDescriber())->find($type, $id);
            $owner = $trn ? BiodataModel::where('nik', (string) $trn->nik)->first(['nik', 'nik_superior_01', 'nik_superior_02']) : null;
            if (! $trn || ! $owner || ! LeaveSaldoService::cancelPending($trn)) {
                return;
            }
            $niks = array_values(array_unique(array_filter([(string) $owner->nik_superior_01, (string) $owner->nik_superior_02])));
            foreach ($niks as $nik) {
                try {
                    if ($nik !== (string) $trn->nik) {
                        $this->send($type, $id, 'cancellation', 1, $nik);
                    }
                } catch (Throwable $e) {
                    Log::error("Cancellation email not sent: {$e->getMessage()}", ['type' => $type, 'id' => $id, 'nik' => $nik]);
                }
            }
        } catch (Throwable $e) {
            Log::error("Cancellation email not sent: {$e->getMessage()}", ['type' => $type, 'id' => $id]);
        }
    }

    public function send_dinas_reschedule(int $id): void
    {
        try {
            $request = TrnDinasRescheduleRequestModel::find($id);
            if ($request && $request->status === 'waiting_superior' && $request->approver_nik && $request->approver_nik !== $request->created_by) {
                app(DinasNotificationService::class)->approval_requested((string) $request->id_dinas, $request->approver_nik, 'Trip reschedule needs approval',
                    ($this->name($request->created_by) ?? 'Someone').' asks to reschedule a ticket of business trip '.$request->id_dinas.'. It needs your approval.');
                $this->send(self::DINAS_RESCHEDULE, (string) $id, 'reschedule', 1, $request->approver_nik);
            }
        } catch (Throwable $e) {
            Log::error('Reschedule approval email failed', ['id' => $id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Final step of a cuti with salary-deduction days: the superior approved it, now the unpaid-leave approver
     * (LeaveSaldoService::potongGajiApprovers: HRIS User Group right + data scope; one of them) decides. The push to them is
     * TransactionNotificationService::approvedBySuperior. Call after the superior's decision committed. Never throws.
     */
    public function send_cuti_final(string $id): void
    {
        try {
            $trn = TrnCutiModel::find($id);
            // every unpaid-leave approver of the employee gets the email; the first decision counts
            foreach ($trn ? app(LeaveSaldoService::class)->potongGajiApprovers((string) $trn->nik) : [] as $nik) {
                if ((new RequestDecisionService())->refusal(self::CUTI, $trn, $nik) === null) {
                    $this->send(self::CUTI, $id, 'final', 1, $nik);
                }
            }
        } catch (Throwable $e) {
            Log::error("Approval email not sent: {$e->getMessage()}", ['type' => self::CUTI, 'id' => $id, 'step' => 'final']);
        }
    }

    /** Step 1 (superior) of a new dinas trip, for its current revision. Nothing is sent when the trip no longer waits for that approver (rule A3, decided, canceled). */
    public function send_dinas_superior(string $trip_id): void
    {
        try {
            $trip = $this->trip_for_email($trip_id);
            if (! $trip || $trip->kode_candidate !== null || ! $trip->approver_nik || (new DinasSuperiorDecisionService())->refusal($trip, $trip->approver_nik) !== null) {
                return;
            }
            // Push first: it does not depend on a valid email address, and a failed email must not stop it.
            app(DinasNotificationService::class)->approval_requested($trip->id, $trip->approver_nik, 'Business trip needs approval',
                ($this->name($trip->created_by) ?? 'Someone').' submitted business trip '.$trip->id.'. It needs your approval.');
            $this->send(self::DINAS, $trip->id, 'superior', (int) $trip->revision, $trip->approver_nik);
        } catch (Throwable $e) {
            Log::error("Approval email not sent: {$e->getMessage()}", ['dinas' => $trip_id]);
        }
    }

    /** The superior's decision on a dinas cancellation request. */
    public function send_dinas_cancellation(int $cancellation_id): void
    {
        try {
            $request = TrnDinasCancellationModel::find($cancellation_id);
            if (! $request || $request->status !== 'pending') {
                return;
            }
            if ($request->approver_nik) {
                app(DinasNotificationService::class)->approval_requested((string) $request->id_dinas, $request->approver_nik, 'Trip cancellation needs approval',
                    ($this->name($request->requested_by) ?? 'Someone').' asks to cancel business trip '.$request->id_dinas.'. It needs your approval.');
            }
            $this->send(self::DINAS_CANCELLATION, (string) $request->id, 'cancellation', (int) $request->revision, $request->approver_nik);
        } catch (Throwable $e) {
            Log::error("Approval email not sent: {$e->getMessage()}", ['cancellation' => $cancellation_id]);
        }
    }

    /**
     * The approver's own language, 'id' or 'en': the one saved in trn_user_language, Indonesian when there is none or the lookup fails
     * (same rule as the daily approval reminder). Never throws.
     */
    public function locale_of(string $nik): string
    {
        try {
            return ESSEmail::normalize_locale(TrnUserLanguageModel::where('nik', $nik)->value('locale'));
        } catch (Throwable $e) {
            Log::warning("Approver language not read, using 'id': {$e->getMessage()}", ['nik' => $nik]);

            return 'id';
        }
    }

    /** A line of lang/{id,en}/email.php under 'approval', in $locale. */
    public function text(string $key, string $locale, array $replace = []): string
    {
        return (string) __('email.approval.'.$key, $replace, $locale);
    }

    /**
     * [subject, one-line body, details] of a request in $locale ('id' or 'en'), for the email and the reject page; null when it does
     * not exist.
     */
    public function describe(string $type, string $id, string $locale = 'id', string $step = 'superior'): ?array
    {
        if (in_array($type, self::REQUESTS, true) || $type === self::ATTENDANCE) {
            return (new RequestApprovalDescriber())->describe($type, $id, $locale, $step);
        }
        if ($type === self::DINAS_RESCHEDULE) {
            $request = TrnDinasRescheduleRequestModel::find($id);
            $trip = $request ? TrnDinasNewModel::find($request->id_dinas) : null;
            if (! $request || ! $trip) {
                return null;
            }
            $oldDates = array_intersect_key($request->original_values, $request->requested_values);

            return [$this->text('needed', $locale, ['what' => $this->text('what.dinas_reschedule', $locale)]), $this->text('body.dinas_reschedule', $locale),
                $this->clean($this->trip_details($trip, $locale) + [$this->text('label.reason', $locale) => $request->reason,
                    $this->text('label.original_dates', $locale) => implode(' / ', $oldDates), $this->text('label.requested_dates', $locale) => implode(' / ', $request->requested_values)])];
        }
        if ($type === self::DINAS_CANCELLATION) {
            $request = TrnDinasCancellationModel::find($id);
            $trip = $request ? TrnDinasNewModel::find($request->id_dinas) : null;
            if (! $request || ! $trip) {
                return null;
            }
            $requester = (string) $this->name($request->requested_by);
            $details = [$this->text('label.requester', $locale) => $requester] + $this->trip_details($trip, $locale)
                + [$this->text('label.cancellation_reason', $locale) => trim((string) $request->requested_reason)];

            return [$this->text('needed', $locale, ['what' => $this->text('what.dinas_cancellation', $locale)]),
                $this->text('body.dinas_cancellation', $locale, ['requester' => $requester]), $this->clean($details)];
        }

        $trip = TrnDinasNewModel::find($id);
        if (! $trip) {
            return null;
        }
        $requester = (string) $this->name($trip->created_by);
        $employee = $this->name($trip->nik);
        $body = $trip->created_by === $trip->nik || $employee === null
            ? $this->text('body.dinas', $locale, ['requester' => $requester])
            : $this->text('body.dinas_for', $locale, ['requester' => $requester, 'employee' => $employee]);

        return [$this->text('needed', $locale, ['what' => $this->text('what.dinas', $locale)]), $body,
            $this->clean([$this->text('label.requester', $locale) => $requester] + $this->trip_details($trip, $locale))];
    }

    /** The email goes out after the answer (AfterResponse): the one who submits does not wait for the mail server. */
    private function send(string $type, string $id, string $step, int $revision, string $nik): void
    {
        AfterResponse::run(function () use ($type, $id, $step, $revision, $nik): void {
            try {
                $this->deliver($type, $id, $step, $revision, $nik);
            } catch (Throwable $e) {
                Log::error("Approval email not sent: {$e->getMessage()}", ['type' => $type, 'id' => $id]);
            }
        });
    }

    private function deliver(string $type, string $id, string $step, int $revision, string $nik): void
    {
        $recipient = BiodataModel::where('nik', $nik)->first(['nik', 'nama', 'email_kantor', 'email_pribadi']);
        $address = trim((string) ($recipient?->email_kantor ?: $recipient?->email_pribadi));
        if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
            Log::warning('Approval email skipped, no valid email in mst_biodata', ['type' => $type, 'id' => $id, 'nik' => $nik]);

            return;
        }
        $locale = $this->locale_of($nik);
        if (! $described = $this->describe($type, $id, $locale, $step)) {
            return;
        }
        [$subject, $body, $details] = $described;

        $expires = Carbon::now()->addHours(max(1, (int) config('ess.approval_link_ttl_hours', 72)));
        $links = $this->issue($type, $id, $step, $revision, $nik, $expires);

        Mail::to($address)->send(new ApprovalRequestEmail(
            $subject, $body, $recipient->nama, $details, $links['approve'], $links['reject'],
            config('ess.hris_web_url') ?: null, $expires->copy()->locale($locale)->translatedFormat('j M Y H:i'), $locale,
        ));
    }

    /** One token row per button (only the hash is stored). Returns action => link. */
    private function issue(string $type, string $id, string $step, int $revision, string $nik, Carbon $expires): array
    {
        if (! filter_var(config('ess.approval_link_base'), FILTER_VALIDATE_URL)) {
            throw new RuntimeException('Configure ESS_APPROVAL_LINK_BASE with the ESS application URL');
        }
        $links = [];
        foreach (['approve', 'reject'] as $action) {
            $token = Str::random(48);
            (new TrnApprovalEmailTokenModel())->forceFill([
                'token_hash' => TrnApprovalEmailTokenModel::hash_token($token),
                'approver_nik' => $nik,
                'request_type' => $type,
                'request_id' => $id,
                'step' => $step,
                'revision' => $revision,
                'action' => $action,
                'expires_at' => $expires,
            ])->save();
            $links[$action] = rtrim((string) config('ess.approval_link_base'), '/').'/approval/'.$token;
        }

        return $links;
    }

    private function trip_details(TrnDinasNewModel $trip, string $locale): array
    {
        $trip->loadMissing(['request_type', 'trip_type', 'origin_kota', 'destinations.destination_kota']);
        $cities = $trip->destinations->sortBy('seq')->map(fn (mixed $leg): mixed => $leg->destination_kota?->nama)->filter()->all();
        $route = $cities ? trim(($trip->origin_kota?->nama ?? '').' > '.implode(' > ', $cities), ' >') : null;
        $start = Carbon::parse($trip->start_date)->locale($locale)->translatedFormat('j M Y');
        $end = Carbon::parse($trip->end_date)->locale($locale)->translatedFormat('j M Y');

        return [
            $this->text('label.employee', $locale) => $this->name($trip->nik),
            $this->text('label.type', $locale) => $trip->request_type?->nama ?? $trip->trip_type?->nama,
            $this->text('label.date', $locale) => $start === $end ? $start : "$start - $end",
            $this->text('label.route', $locale) => $route,
            $this->text('label.purpose', $locale) => trim((string) $trip->purpose),
        ];
    }

    private function name(?string $nik): ?string
    {
        return $nik ? BiodataModel::where('nik', $nik)->value('nama') : null;
    }

    private function clean(array $details): array
    {
        return array_filter($details, fn (mixed $value): mixed => $value !== null && $value !== '');
    }
}
