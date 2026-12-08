<?php

namespace Tests\Unit;

use App\Services\DinasApproverService;
use App\Services\DinasRefusal;
use Tests\TestCase;

class DinasApproverChoiceTest extends TestCase
{
    public function test_superior_one_is_preferred(): void
    {
        $this->assertSame('A1', (new DinasApproverService)->choose('A1', 'B2', 'R'));
    }

    public function test_superior_two_is_used_when_one_is_missing(): void
    {
        $service = new DinasApproverService;

        $this->assertSame('B2', $service->choose(null, 'B2', 'R'));
        $this->assertSame('B2', $service->choose('  ', 'B2', 'R'));
    }

    public function test_superior_two_is_used_when_one_is_the_requester(): void
    {
        $this->assertSame('B2', (new DinasApproverService)->choose('R', 'B2', 'R'));
    }

    public function test_no_usable_superior_is_refused(): void
    {
        $service = new DinasApproverService;

        foreach ([[null, null], ['', ' '], ['R', null], ['R', 'R']] as [$first, $second]) {
            try {
                $service->choose($first, $second, 'R');
                $this->fail('expected a refusal');
            } catch (DinasRefusal $e) {
                $this->assertSame('employee_superior_missing', $e->refusal_code);
            }
        }
    }
}
