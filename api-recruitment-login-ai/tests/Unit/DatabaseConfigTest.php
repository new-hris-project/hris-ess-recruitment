<?php

namespace Tests\Unit;

use Tests\TestCase;

/** New tables must match hr_master_2026 (InnoDB, utf8mb4_general_ci) so nik etc. join and reference without conversion. */
class DatabaseConfigTest extends TestCase
{
    public function test_talent_recruitment_connection_matches_hr_master_table_standard(): void
    {
        $connection = config('database.connections.talent_recruitment');

        $this->assertSame('mysql', $connection['driver']);
        $this->assertSame('InnoDB', $connection['engine']);
        $this->assertSame('utf8mb4', $connection['charset']);
        $this->assertSame('utf8mb4_general_ci', $connection['collation']);
    }
}
