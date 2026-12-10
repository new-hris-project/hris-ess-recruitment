<?php

namespace App\Http\Requests;

/**
 * POST /onboardings/pkwtt {onboarding_ids?: [int]}: the onboardings to give the PKWTT letter; none = every posted one.
 * The cap (config recruitment.pkwtt_bulk_max) is checked by the controller, which answers 422.
 */
class OnboardingPkwttRequest extends ApiRequest
{
	protected string $label = 'PKWTT';

	public function rules(): array
	{
		return [
			'onboarding_ids' => ['sometimes', 'array'],
			// the signer of every letter made in this call, chosen in HRIS (the user, 10-12-2026)
			'nik_penandatangan' => ['nullable', 'string', 'max:20'],
			'onboarding_ids.*' => ['integer', 'distinct'],
		];
	}
}
