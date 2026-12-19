<?php

namespace Tests\Unit;

use App\Models\ActivityModel;
use PHPUnit\Framework\TestCase;

class ActivityDaysAheadTest extends TestCase
{
    public function test_only_a_long_leave_of_its_own_quota_opens_further_than_30_days(): void
    {
        $this->assertSame(30, ActivityModel::daysAhead(0, false));
        $this->assertSame(30, ActivityModel::daysAhead(30, false));
        $this->assertSame(98, ActivityModel::daysAhead(45, false));
        $this->assertSame(165, ActivityModel::daysAhead(90, false));
        // annual leave: max_day is the balance left, not the length of one leave
        $this->assertSame(30, ActivityModel::daysAhead(45, true));
    }
}
