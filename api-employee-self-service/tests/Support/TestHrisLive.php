<?php

namespace Tests\Support;

use App\Hris\HrisLive;
use PDO;

/**
 * Tests: the connection "hrisv1" (HRIS API v1, full-api option 2) reads the fixtures of the shared in-memory database, where
 * a test writes mst_biodata and the other HRIS tables itself. The HRIS API is never called.
 */
class TestHrisLive extends HrisLive
{
    public function __construct(private PDO $shared)
    {
    }

    public function pdo(): PDO
    {
        return $this->shared;
    }

    public function prepare(string $sql, array $bindings = []): void
    {
    }
}
