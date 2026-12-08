<?php

namespace Tests\Unit;

use App\Models\BiodataModel;
use App\Services\DinasCancellationService;
use Tests\TestCase;

class DinasCancellationApproverTest extends TestCase
{
    private function requester(?string $first, ?string $second): BiodataModel
    {
        $requester = new BiodataModel();
        $requester->nik_superior_01 = $first;
        $requester->nik_superior_02 = $second;

        return $requester;
    }

    public function test_cancellation_goes_to_the_requesters_superior(): void
    {
        $service = new DinasCancellationService();

        $this->assertSame('A_SUP', $service->cancellation_approver($this->requester('A_SUP', 'A_SUP2')));
        $this->assertSame('A_SUP2', $service->cancellation_approver($this->requester(null, 'A_SUP2')));
    }

    public function test_nobody_found_returns_null(): void
    {
        $service = new DinasCancellationService();

        $this->assertNull($service->cancellation_approver($this->requester(null, null)));
        $this->assertNull($service->cancellation_approver($this->requester('  ', null)));
        $this->assertNull($service->cancellation_approver(null));
    }
}
