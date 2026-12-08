<?php

namespace Tests\Unit;

use App\Services\UserLanguageService;
use App\Support\ApiLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Tests\TestCase;

/**
 * No database: the service's store() is replaced by a recorder, so nothing is written anywhere.
 */
class UserLanguageServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function service(bool $fails = false): object
    {
        return new class(app(ApiLocale::class), $fails) extends UserLanguageService {
            /** @var array<int, array{string, string}> */
            public array $saved = [];

            public function __construct(ApiLocale $locale, private bool $fails)
            {
                parent::__construct($locale);
            }

            protected function store(string $nik, string $locale): void
            {
                if ($this->fails) throw new RuntimeException('database down');
                $this->saved[] = [$nik, $locale];
            }
        };
    }

    private function request(?string $language): Request
    {
        $request = Request::create('/api/get_trn_approval', 'GET');
        // Request::create() adds a default Accept-Language (en-us), so "no header" has to be removed explicitly.
        if ($language === null) $request->headers->remove('Accept-Language');
        else $request->headers->set('Accept-Language', $language);
        return $request;
    }

    public function test_saves_the_language_the_client_asked_for(): void
    {
        $service = $this->service();
        $service->remember('1001', $this->request('en-US,en;q=0.9'));
        $this->assertSame([['1001', 'en']], $service->saved);
    }

    public function test_writes_once_until_the_language_changes(): void
    {
        $service = $this->service();
        $service->remember('1001', $this->request('en'));
        $service->remember('1001', $this->request('en'));
        $service->remember('1001', $this->request('id'));
        $this->assertSame([['1001', 'en'], ['1001', 'id']], $service->saved);
    }

    public function test_missing_or_unsupported_header_never_overwrites(): void
    {
        $service = $this->service();
        foreach ([null, '', 'fr', 'fr-FR,de;q=0.5', 'garbage;;;'] as $header) {
            $service->remember('1001', $this->request($header));
        }
        $this->assertSame([], $service->saved);
    }

    public function test_picks_the_first_supported_language_in_the_list(): void
    {
        $service = $this->service();
        $service->remember('1001', $this->request('fr, en;q=0.5'));
        $this->assertSame([['1001', 'en']], $service->saved);
    }

    public function test_empty_nik_is_ignored(): void
    {
        $service = $this->service();
        $service->remember('', $this->request('en'));
        $this->assertSame([], $service->saved);
    }

    public function test_a_failing_save_never_throws_and_is_retried_next_time(): void
    {
        $this->service(fails: true)->remember('1001', $this->request('en'));
        $this->assertNull(Cache::get(UserLanguageService::cache_key('1001')));

        $service = $this->service();
        $service->remember('1001', $this->request('en'));
        $this->assertSame([['1001', 'en']], $service->saved);
    }
}
