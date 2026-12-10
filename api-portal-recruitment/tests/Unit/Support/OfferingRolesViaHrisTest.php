<?php

namespace Tests\Unit\Support;

use App\Support\OfferingRoles;
use Illuminate\Http\Request;
use Tests\TestCase;

/** A call of HRIS 3200: C&B, VP HR and the recruiter come from HRIS User Group (the user, 10-12-2026), not from a slot of the structure. */
class OfferingRolesViaHrisTest extends TestCase
{
	private function hris(array $keys): void
	{
		$request = Request::create('/api/x');
		$request->attributes->set('via_hris', true);
		$request->attributes->set('hris_keys', $keys);
		$this->app->instance('request', $request);
	}

	public function test_cnb_and_vp_hr_are_the_buttons_of_the_hris_user(): void
	{
		$this->hris(['recruitment_cnb_proposal.create']);
		$this->assertTrue(OfferingRoles::isCnb('E1'));
		$this->assertFalse(OfferingRoles::isVpHr('E1'));
		$this->assertFalse(OfferingRoles::isCnb(null));

		$this->hris(['recruitment_cnb_approval.approve']);
		$this->assertFalse(OfferingRoles::isCnb('E1'));
		$this->assertTrue(OfferingRoles::isVpHr('E1'));
	}

	public function test_hris_checks_the_recruiter_itself(): void
	{
		$this->hris([]);
		$this->assertTrue(OfferingRoles::isRecruiter('E9'));
		$this->assertFalse(OfferingRoles::isRecruiter(''));
	}
}
