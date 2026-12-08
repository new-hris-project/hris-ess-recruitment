<?php

namespace Tests\Feature;

use App\Services\DinasSpecialAccessService;
use Tests\TestCase;

/** ESS Mobile: a trip is for yourself (or guests you sponsor). Dinas Special Access is HRIS web only. */
class DinasEmployeeOptionTest extends TestCase
{
    public function test_mobile_creates_only_for_the_user(): void
    {
        $policy = new DinasSpecialAccessService();
        $this->assertSame(['A'], $policy->allowed_niks('A'));
        $this->assertSame([], $policy->allowed_niks(''));
        $this->assertTrue($policy->can_request_for('A', 'A'));
        $this->assertFalse($policy->can_request_for('A', 'B'));
        $this->assertFalse($policy->can_request_for('', ''));
    }
}
