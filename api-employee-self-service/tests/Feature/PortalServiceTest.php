<?php

namespace Tests\Feature;

use App\Http\Middleware\PortalService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * full-api (12-12-2026): the recruitment portal reads ESS data through portal/* (medical templates, leave quota, shift days) with
 * the key of the MSS notifications (X-Internal-Key = INTERNAL_API_KEY), never through the ESS databases. Reads only.
 */
class PortalServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');
        config(['services.portal_recruitment.internal_key' => 'k-test-portal']);
        Route::middleware([PortalService::class])->get('/api/portal/test_service', fn () => response()->json([
            'service' => request()->attributes->get(PortalService::SERVICE),
        ]));
    }

    public function test_without_the_key_the_routes_do_not_exist(): void
    {
        $this->getJson('/api/portal/test_service')->assertNotFound();
        $this->getJson('/api/portal/test_service', ['X-Internal-Key' => 'wrong'])->assertNotFound();
        $this->getJson('/api/portal/medical_templates?year=2026', ['X-Internal-Key' => 'wrong'])->assertNotFound();
        config(['services.portal_recruitment.internal_key' => '']);
        $this->getJson('/api/portal/test_service', ['X-Internal-Key' => ''])->assertNotFound();
    }

    public function test_with_the_key_the_portal_is_a_service_call(): void
    {
        $this->getJson('/api/portal/test_service', ['X-Internal-Key' => 'k-test-portal'])->assertOk()->assertJsonPath('service', true);
    }

    public function test_the_portal_routes_take_the_key_and_no_employee_token(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/portal/') && $r->uri() !== 'api/portal/test_service');
        $this->assertSame(['api/portal/leave_quota', 'api/portal/medical_templates', 'api/portal/shift_days'], $routes->map->uri()->sort()->values()->all());
        foreach ($routes as $r) {
            $this->assertContains('portalService', $r->gatherMiddleware());
            $this->assertNotContains('validateBearerToken', $r->gatherMiddleware());
        }
    }
}
