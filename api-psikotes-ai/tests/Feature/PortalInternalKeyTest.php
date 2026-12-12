<?php

namespace Tests\Feature;

use Tests\TestCase;

/** full-api (12-12-2026): api/internal/portal/* answers only the portal server (X-Internal-Key = INTERNAL_API_KEY). */
class PortalInternalKeyTest extends TestCase
{
    public function test_the_portal_routes_refuse_a_call_without_the_right_key(): void
    {
        config(['internal.portal_key' => 'test-key']);
        $this->getJson('/api/internal/portal/batches')->assertStatus(404);
        $this->getJson('/api/internal/portal/batches', ['X-Internal-Key' => 'wrong'])->assertStatus(404);
    }

    public function test_no_key_set_refuses_every_call(): void
    {
        config(['internal.portal_key' => '']);
        $this->getJson('/api/internal/portal/account?email=a@b.test', ['X-Internal-Key' => ''])->assertStatus(404);
    }

    public function test_the_portal_routes_are_there(): void
    {
        $paths = collect(app('router')->getRoutes()->getRoutes())->map->uri()->filter(fn ($u) => str_starts_with($u, 'api/internal/portal/'))->values()->all();
        $this->assertCount(20, $paths);
    }
}
