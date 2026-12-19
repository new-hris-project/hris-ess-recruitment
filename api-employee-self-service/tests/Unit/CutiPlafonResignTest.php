<?php

namespace Tests\Unit;

use App\Models\BiodataModel;
use App\Services\CutiPlafonService;
use Tests\TestCase;

/** A5-55: the annual leave days of an employee who leaves, and the entry day of the year an employee joins */
class CutiPlafonResignTest extends TestCase
{
    private function run_(string $method, array $args, array $days = [15, 20]): int
    {
        $s = new CutiPlafonService();
        (new \ReflectionProperty($s, 'month_days'))->setValue($s, $days);

        return (new \ReflectionMethod($s, $method))->invoke($s, ...$args);
    }

    private function left(?string $resign, string $start = '2027-01-01', int $days = 12, string $join = '2020-03-01', array $rule = [15, 20]): int
    {
        $b = new BiodataModel();
        $b->tanggal_bergabung = $join;
        $b->tanggal_resign = $resign;

        return $this->run_('sampaiKeluar', [$days, $b, $start], $rule);
    }

    public function test_only_the_months_worked_count_for_who_leaves(): void
    {
        $this->assertSame(6, $this->left('2027-06-25'));
        $this->assertSame(6, $this->left('2027-06-20'));
        $this->assertSame(5, $this->left('2027-06-19'));
        $this->assertSame(0, $this->left('2027-01-10'));
        $this->assertSame(12, $this->left('2027-12-20'));
        $this->assertSame(6, $this->left('2027-06-10', rule: [15, 5]));
        // left before the period starts
        $this->assertSame(0, $this->left('2026-12-31'));
        // a period of which the twelve months are over stays whole
        $this->assertSame(12, $this->left('2027-06-25', '2026-01-01'));
        $this->assertSame(12, $this->left('2027-01-05', '2026-01-01'));
    }

    public function test_active_and_rehired_employees_keep_all_days(): void
    {
        $this->assertSame(12, $this->left(null));
        $this->assertSame(12, $this->left('0000-00-00'));
        $this->assertSame(12, $this->left('2027-03-01', join: '2027-05-01'));
    }

    public function test_the_entry_day_decides_the_join_month(): void
    {
        $days = fn (string $join, array $rule = [15, 20]) => $this->run_('hitung', [collect(), 'C', \Carbon\Carbon::parse($join), \Carbon\Carbon::parse('2027-01-01')], $rule);
        $this->assertSame(10, $days('2026-03-10'));
        $this->assertSame(10, $days('2026-03-15'));
        $this->assertSame(9, $days('2026-03-16'));
        $this->assertSame(10, $days('2026-03-16', [16, 20]));
    }
}
