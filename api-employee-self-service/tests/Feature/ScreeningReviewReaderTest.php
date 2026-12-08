<?php

namespace Tests\Feature;

use App\Services\ScreeningReviewReader;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Uses the configured dummy dev database; read-only (SELECTs), it writes nothing.
class ScreeningReviewReaderTest extends TestCase
{
    private function reviewers_table(): string
    {
        return resolve('db_prefix') . resolve('db_talent_recruitment') . 'trn_candidate_screening_reviewer';
    }

    public function test_a_nik_without_reviews_gets_nothing(): void
    {
        $result = (new ScreeningReviewReader())->list('0000000000', 'pending', 1, 20);

        $this->assertSame([], $result['data']);
        $this->assertSame(['pending' => 0, 'decided' => 0], $result['counts']);
        $this->assertSame(0, $result['total']);
    }

    public function test_a_reviewer_sees_their_reviews_with_their_role(): void
    {
        $reviewer = DB::table($this->reviewers_table())->orderByDesc('id')->first();
        if (!$reviewer) $this->markTestSkipped('No screening reviewer rows in the dev database.');

        $reader = new ScreeningReviewReader();
        $pending = $reader->list((string) $reviewer->nik, 'pending', 1, 50);
        $decided = $reader->list((string) $reviewer->nik, 'decided', 1, 50);

        $this->assertSame($pending['counts'], $decided['counts']);
        $this->assertSame($pending['total'], $pending['counts']['pending']);
        $this->assertSame($decided['total'], $decided['counts']['decided']);

        $rows = array_merge($pending['data'], $decided['data']);
        $this->assertContains((int) $reviewer->id_review, array_column($rows, 'id'));
        foreach ($rows as $row) {
            $this->assertContains($row['peran'], ['requester', 'approver']);
            $this->assertSame($row['status'] === 'pending', array_key_exists($row['id'], array_column($pending['data'], null, 'id')));
        }
    }

    public function test_only_pending_reviews_of_an_active_candidate_can_be_decided(): void
    {
        $reviewer = DB::table($this->reviewers_table())->orderByDesc('id')->first();
        if (!$reviewer) $this->markTestSkipped('No screening reviewer rows in the dev database.');

        $rows = (new ScreeningReviewReader())->list((string) $reviewer->nik, 'decided', 1, 50)['data'];

        foreach ($rows as $row) {
            $this->assertFalse($row['can_decide']);
        }
    }
}
