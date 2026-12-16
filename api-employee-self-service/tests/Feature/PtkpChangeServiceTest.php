<?php

namespace Tests\Feature;

use App\Services\PtkpChangeException;
use App\Services\PtkpChangeService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/** PTKP change of mobile ESS: proof required, family optional, straight to HRIS (the user, 16-12-2026). Made-up people. */
class PtkpChangeServiceTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private array $requests = [];

    private mixed $answer = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.hris_api_v1.url' => 'http://hris.test/hris-api/v1', 'services.hris_api_v1.key' => 'k', 'app.locale' => 'en']);
        app()->setLocale('en');
        $this->travelTo('2026-12-16 10:00:00');
        Http::fake(function (Request $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                str_ends_with($path, 'employees/ptkp') => Http::response(['data' => [['employee_no' => 'E1', 'ptkp_code' => 'TK/0']]]),
                str_ends_with($path, 'employees/details') => Http::response(['data' => [['id' => 7, 'attributes' => ['rel' => 'Spouse', 'nama' => 'Person Two', 'jk' => 'Female', 'tgl' => '1990-01-02', 'kawin' => 'Nikah', 'tanggungan' => '']]]]),
                str_contains($path, 'masters/') => Http::response(['data' => [['name' => 'Spouse', 'active' => true], ['name' => 'Old', 'active' => false]], 'meta' => ['total' => 2]]),
                $r->method() === 'POST' => $this->answer ?? Http::response(['number' => 'PDR/2026/0009', 'status' => 'Open'], 201),
                default => Http::response(['data' => $this->requests]),
            };
        });
    }

    private function send(array $in): array
    {
        return (new PtkpChangeService('E1'))->send($in + ['ptkp_code' => 'K/1', 'attachments' => [['name' => 'kk.png', 'content' => self::PNG]]]);
    }

    private function refusal(array $in): array
    {
        try {
            $this->send($in);
        } catch (PtkpChangeException $e) {
            return [$e->getCode(), $e->getMessage()];
        }
        $this->fail('Not refused.');
    }

    public function test_the_request_goes_to_hris_for_the_employee_of_the_token_with_the_proof(): void
    {
        $this->assertSame(['number' => 'PDR/2026/0009', 'status' => 'Open'], $this->send(['note' => ' Married in May ', 'employee_no' => 'E9', 'family' => [
            ['id' => 7, 'relation' => 'Spouse', 'name' => 'Person Two', 'dependant' => 'Yes'],
            ['relation' => 'Child', 'name' => 'Person Three', 'gender' => 'Male', 'birth_date' => '2026-05-01', 'birth_place' => ''],
            ['id' => 7, 'name' => 'Person Two'],
        ]]));
        Http::assertSent(fn (Request $r) => ! str_ends_with($r->url(), '/personal-data-changes') || $r->data() === ['employee_no' => 'E1', 'requested_by' => 'E1', 'note' => 'Married in May', 'changes' => [
            ['section' => 'ptkp', 'action' => 'add', 'row' => ['code' => 'K/1']],
            ['section' => 'family', 'action' => 'edit', 'row_id' => 7, 'row' => ['tanggungan' => 'Yes']],
            ['section' => 'family', 'action' => 'add', 'row' => ['rel' => 'Child', 'nama' => 'Person Three', 'jk' => 'Male', 'tgl' => '2026-05-01', 'hidup' => 'Yes']],
        ], 'attachments' => [['name' => 'kk.png', 'content' => self::PNG]]]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/personal-data-changes') && $r->method() === 'POST');
    }

    public function test_what_is_missing_is_refused_before_hris_is_asked(): void
    {
        $this->assertSame([422, 'Choose the new PTKP status'], $this->refusal(['ptkp_code' => 'K/9']));
        $this->assertSame(422, $this->refusal(['ptkp_code' => 'TK/0'])[0]);
        foreach ([[], null, 'x'] as $none) {
            $this->assertStringStartsWith('Attach the proof', $this->refusal(['attachments' => $none])[1]);
        }
        $this->assertSame('Attach at most 3 files', $this->refusal(['attachments' => array_fill(0, 4, ['name' => 'a', 'content' => self::PNG])])[1]);
        $this->assertSame('The attachment must be a JPG, PNG or PDF file', $this->refusal(['attachments' => [['name' => 'a.pdf', 'content' => base64_encode('text')]]])[1]);
        $big = base64_encode(base64_decode(self::PNG) . str_repeat('0', 2 * 1024 * 1024));
        $this->assertSame('Each attachment can be at most 2 MB', $this->refusal(['attachments' => [['name' => 'a.png', 'content' => $big]]])[1]);
        $this->assertStringStartsWith('Fill in the relation', $this->refusal(['family' => [['relation' => 'Child', 'name' => 'Person Three']]])[1]);
        $this->assertStringStartsWith('This family member is no longer', $this->refusal(['family' => [['id' => 99, 'name' => 'X']]])[1]);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/personal-data-changes'));
    }

    public function test_a_refusal_of_hris_is_told_to_the_employee(): void
    {
        $error = fn (int $status, string $code, string $message, array $fields = []) => $this->answer = Http::response(['error' => ['code' => $code, 'message' => $message, 'fields' => (object) $fields]], $status);
        $error(409, 'PENDING', 'Personal Data Change PDR/2026/0004 already changes this. Wait until it is posted, or cancel it first.');
        $this->assertSame([409, 'Your data change PDR/2026/0004 is still being processed by HR. You can send a new one after it is finished.'], $this->refusal([]));
        $error(422, 'INVALID', 'Check the fields.', ['changes.0.effective_from' => ['A PTKP can change only once a year. This employee already has a PTKP from 2027-01-01.']]);
        $this->assertSame([409, 'PTKP can change only once a year, and a change for 2027 already exists. Contact HR if it must be corrected.'], $this->refusal([]));
        $error(422, 'INVALID', 'Check the fields.', ['changes.1.nama' => ['This family member is already registered.']]);
        $this->assertSame([422, 'This family member is already registered.'], $this->refusal([]));
        $this->answer = Http::response('down', 500);
        $this->assertThrows(fn () => $this->send([]), RuntimeException::class, 'HRIS answered 500');
    }

    public function test_the_overview_shows_the_requests_from_ess_and_what_is_waiting(): void
    {
        $ptkp = ['field' => '__row', 'menu' => 'ESS', 'kind' => 'PTKP', 'op' => 'add', 'from' => '-', 'to' => 'K/1 from 2027-01-01'];
        $this->requests = [
            ['number' => 'PDR/2026/0003', 'status' => 'Open', 'request_date' => '2026-12-16', 'effective_date' => '2026-12-16', 'reason' => 'Changed in ESS by E1 (app api-ess): Married', 'documents' => ['kk.png'],
                'changes' => [$ptkp, ['field' => '__detail', 'menu' => 'ESS', 'section' => 'family', 'op' => 'add', 'from' => '', 'to' => 'x']]],
            ['number' => 'PDR/2025/0002', 'status' => 'Posted', 'request_date' => '2025-12-01', 'effective_date' => '2025-12-01', 'reason' => 'By HR', 'documents' => [], 'changes' => [['menu' => 'PTKP'] + $ptkp]],
            ['number' => 'PDR/2025/0001', 'status' => 'Posted', 'request_date' => '2025-12-01', 'effective_date' => '2025-12-01', 'reason' => 'x', 'changes' => [['field' => '__employee', 'from' => '', 'to' => '1']]],
        ];
        $o = (new PtkpChangeService('E1'))->overview();
        $this->assertSame(['TK/0', '2027-01-01', ['Spouse'], ['number' => 'PDR/2026/0003', 'status' => 'Open', 'is_ptkp' => true]], [$o['current_ptkp'], $o['effective_date'], $o['relations'], $o['pending']]);
        $this->assertSame([['number' => 'PDR/2026/0003', 'status' => 'Open', 'request_date' => '2026-12-16', 'from' => null, 'to' => 'K/1', 'effective_date' => '2027-01-01',
            'family_added' => 1, 'family_changed' => 0, 'documents' => ['kk.png'], 'note' => 'Married']], $o['history']);
        $this->assertSame([['id' => 7, 'relation' => 'Spouse', 'name' => 'Person Two', 'gender' => 'Female', 'birth_place' => null, 'birth_date' => '1990-01-02', 'marital_status' => 'Nikah', 'dependant' => null]], $o['family']);

        // an approved request of anything stops a new one in HRIS; an open one without a PTKP does not
        $this->requests = [['number' => 'PDR/2026/0005', 'status' => 'Approved', 'request_date' => '2026-12-16', 'changes' => []], ['number' => 'PDR/2026/0004', 'status' => 'Open', 'request_date' => '2026-12-16', 'changes' => []]];
        $this->assertSame('PDR/2026/0005', (new PtkpChangeService('E1'))->overview()['pending']['number']);
        $this->requests = [$this->requests[1]];
        $this->assertNull((new PtkpChangeService('E1'))->overview()['pending']);

        // once a year: a posted change of next year, from ESS or made by HR, closes the form
        $this->assertNull((new PtkpChangeService('E1'))->overview()['changed_for_year']);
        $this->requests = [['number' => 'PDR/2026/0006', 'status' => 'Posted', 'request_date' => '2026-12-16', 'changes' => [['menu' => 'PTKP'] + $ptkp]]];
        $o = (new PtkpChangeService('E1'))->overview();
        $this->assertSame(['2027', []], [$o['changed_for_year'], $o['history']]);
    }
}
