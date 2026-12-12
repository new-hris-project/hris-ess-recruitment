<?php

namespace Tests\Support;

use App\Hris\HrisLive;
use App\Hris\HrisRows;

/**
 * Tests on the dev database: HRIS data still comes from the HRIS API v1 (HrisLive), and a test lays its own employees over it
 * (a superior, an employee the data does not have). Since full-api option 2 api-ess cannot write HRIS data, so a test that
 * needs "A reports to B" says so here instead of saving mst_biodata. Nothing leaves the request.
 */
class OverlayHrisLive extends HrisLive
{
    /** nik => mst_biodata columns laid over (or added to) what HRIS answered */
    private array $people = [];

    public static function install(): self
    {
        $live = new self();
        app()->instance(HrisLive::class, $live);

        return $live;
    }

    public function person(string $nik, array $columns): self
    {
        $this->people[$nik] = $columns + ($this->people[$nik] ?? []);

        return $this;
    }

    public function prepare(string $sql, array $bindings = []): void
    {
        parent::prepare($sql, $bindings);
        if ($this->people === [] || ! preg_match('/(?<![a-z_0-9])mst_biodata(?![a-z_0-9])/i', $sql)) {
            return;
        }
        $cols = explode(',', HrisRows::TABLES['mst_biodata']);
        $read = $this->pdo()->prepare('SELECT * FROM "mst_biodata" WHERE "nik" = ?');
        $write = $this->pdo()->prepare('INSERT OR REPLACE INTO "mst_biodata" ("'.implode('","', $cols).'") VALUES ('.implode(',', array_fill(0, count($cols), '?')).')');
        foreach ($this->people as $nik => $columns) {
            $read->execute([$nik]);
            $row = array_merge(array_fill_keys($cols, null), ['tanggal_lahir' => '1990-01-01', 'nama' => 'TEST '.$nik], $read->fetch(\PDO::FETCH_ASSOC) ?: [], ['nik' => $nik], $columns);
            $write->execute(array_map(fn ($c) => $row[$c], $cols));
        }
    }
}
