<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * POST /onboardings/{id}/letter {nomor_spk}: the number is typed by HR, required the first time the letter is issued and
 * optional on a later issue (to correct it). Unique among the letters.
 */
class OnboardingLetterRequest extends ApiRequest
{
	protected string $label = 'Contract letter';

	public function rules(): array
	{
		$onboarding = $this->route('onboarding');
		$first = $onboarding?->nomor_surat === null;

		return [
			'nomor_spk' => [$first ? 'required' : 'sometimes', 'string', 'max:30',
				Rule::unique('talent_recruitment.trn_onboarding', 'nomor_surat')->ignore($onboarding?->id)],
			// the signer chosen in HRIS (User Group "VP HR"); kept with the letter (the user, 10-12-2026)
			'nik_penandatangan' => ['nullable', 'string', 'max:20'],
		];
	}
}
