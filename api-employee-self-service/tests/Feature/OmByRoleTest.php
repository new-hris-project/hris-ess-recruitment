<?php

namespace Tests\Feature;

use App\Services\DinasBookingService;
use App\Services\DinasNotificationService;
use App\Services\TransactionNotificationService;
use Illuminate\Support\Facades\Cache;
use ReflectionMethod;
use Tests\TestCase;

/** OM is decided by HRIS web keys, never by an OM seat in the organization structure. */
class OmByRoleTest extends TestCase
{
    public function test_om_is_any_working_action_of_accommodation_and_transport(): void
    {
        Cache::put('access_keys:VIEWER', ['hris_web.om.ess_transport_accommodation.view'], 60);
        Cache::put('access_keys:ISSUER', ['hris_web.om.ess_transport_accommodation.issue'], 60);
        $booking = new DinasBookingService();
        $this->assertFalse($booking->is_om('VIEWER'));
        $this->assertTrue($booking->is_om('ISSUER'));
        $this->assertFalse($booking->is_om('NOBODY'));
    }

    public function test_om_emails_go_to_the_send_email_holders_of_each_feature(): void
    {
        Cache::put('access_holders:hris_web.om.ess_transport_accommodation.send_email', ['TICKETS'], 60);
        Cache::put('access_holders:hris_web.ess.ess_medical_claim.send_email', ['MEDICAL'], 60);

        $dinas = new ReflectionMethod(DinasNotificationService::class, 'om_niks');
        $this->assertSame(['TICKETS'], $dinas->invoke(new DinasNotificationService()));
        $medical = new ReflectionMethod(TransactionNotificationService::class, 'om_niks');
        $this->assertSame(['MEDICAL'], $medical->invoke(app(TransactionNotificationService::class)));
    }

    public function test_with_hris_the_om_email_readers_come_from_hris_user_group(): void
    {
        // the user, 10-12-2026: api-users-new has no /api/access/holders, so the OM emails reached nobody; HRIS answers now
        config(['services.hris_api_v1.url' => '', 'services.hris_ess.url' => 'https://hris.test/hris-ess', 'services.hris_ess.service_key' => 'svc-secret',
            'services.users_api.url' => 'https://users.test', 'services.users_api.service_token' => 'tok']);
        \Illuminate\Support\Facades\Http::fake(['hris.test/*' => \Illuminate\Support\Facades\Http::response(['success' => true, 'data' => ['niks' => ['9969863458']]])]);
        $key = 'hris_web.om.ess_transport_accommodation.send_email';
        Cache::forget('access_holders:' . $key);

        $this->assertSame(['9969863458'], app(\App\Services\AccessKeyService::class)->holders($key));
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://hris.test/hris-ess/role-holders?key=')
            && $r->hasHeader('X-Service-Key', 'svc-secret'));
        \Illuminate\Support\Facades\Http::assertNotSent(fn ($r) => str_contains($r->url(), 'users.test'));
    }

    public function test_with_the_hris_api_v1_the_readers_come_from_org_role_holders(): void
    {
        // full-api (12-12-2026): HRIS API v1 org/role-holders answers data.employee_no, the same list as hris-ess/role-holders
        config(['services.hris_api_v1.url' => 'https://hris.test/hris-api/v1', 'services.hris_api_v1.key' => 'v1-key',
            'services.hris_ess.url' => 'https://hris.test/hris-ess', 'services.hris_ess.service_key' => 'svc-secret']);
        \Illuminate\Support\Facades\Http::fake(['hris.test/*' => \Illuminate\Support\Facades\Http::response(['data' => ['key' => 'x', 'employee_no' => ['9969863458']]])]);
        $key = 'hris_web.om.ess_transport_accommodation.send_email';
        Cache::forget('access_holders:' . $key);

        $this->assertSame(['9969863458'], app(\App\Services\AccessKeyService::class)->holders($key));
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://hris.test/hris-api/v1/org/role-holders?key=')
            && $r->hasHeader('X-Service-Key', 'v1-key'));
        \Illuminate\Support\Facades\Http::assertNotSent(fn ($r) => str_contains($r->url(), '/hris-ess/'));
    }

    public function test_with_hris_but_no_service_key_nobody_is_asked(): void
    {
        config(['services.hris_api_v1.url' => '', 'services.hris_ess.url' => 'https://hris.test/hris-ess', 'services.hris_ess.service_key' => '']);
        \Illuminate\Support\Facades\Http::fake();
        Cache::forget('access_holders:hris_web.ess.ess_medical_claim.send_email');

        $this->assertSame([], app(\App\Services\AccessKeyService::class)->holders('hris_web.ess.ess_medical_claim.send_email'));
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_a_failed_users_api_is_not_asked_again_for_a_while(): void
    {
        // without HRIS (HRIS_ESS_URL empty) the holders still come from api-users-new
        config(['services.hris_api_v1.url' => '', 'services.hris_ess.url' => '', 'services.users_api.url' => 'https://users.test', 'services.users_api.service_token' => 'svc']);
        \Illuminate\Support\Facades\Http::fake(['users.test/*' => \Illuminate\Support\Facades\Http::response([], 500)]);
        $this->app['request']->headers->set('Authorization', 'Bearer user-token');
        $access = app(\App\Services\AccessKeyService::class);

        $this->assertFalse($access->holds_any('SLOW', DinasBookingService::OM_KEYS));
        $this->assertFalse($access->holds_any('SLOW', DinasBookingService::OM_KEYS));
        $this->assertSame([], $access->holders('hris_web.ess.ess_medical_claim.send_email'));
        $this->assertSame([], $access->holders('hris_web.ess.ess_medical_claim.send_email'));
        \Illuminate\Support\Facades\Http::assertSentCount(2); // one /access/me and one /access/holders, no retries
    }

    public function test_a_trip_detail_on_mobile_never_asks_for_the_role(): void
    {
        $source = file_get_contents(app_path('Services/DinasTripFormatter.php'));
        $this->assertStringContainsString('$this->actor_is_om = false;', $source);
        $this->assertStringNotContainsString('->is_om(', $source);
    }
}
