<?php

namespace Tests\Unit\Support;

use App\Support\OfferingRoles;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * A call of HRIS 3200: C&B and VP HR come from HRIS User Group (the user, 10-12-2026), not from a slot of the structure.
 * The recruiter of a PTK stays a holder of the recruitment tree of the structure (the list of Assign Recruiter, as the old app).
 */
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
}
