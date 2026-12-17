<?php

namespace Tests\Feature;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\ValidateBearerToken;
use App\Models\PersonalAccessTokenModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The login token of api-users-new and the encrypted answer, through the real middleware and BaseController. The routes are of this
 * test; the token table is a stub on SQLite with the columns of hr_access (the migrations of this project cannot run on SQLite).
 */
class TokenApiTest extends TestCase
{
    private const NIK = '12345';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'testing', 'database.connections.testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('testing');
        foreach (['db_prefix', 'db_access'] as $binding) {
            app()->instance($binding, '');
        }
        Schema::create('personal_access_token', function ($table) {
            $table->bigIncrements('id');
            $table->string('nik', 10)->nullable();
            $table->string('name', 150);
            $table->string('token', 100);
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
        });
        Route::middleware(ValidateBearerToken::class)->prefix('api/token-test')->group(function () {
            Route::get('me', fn (Request $request) => response()->json(['nik' => $request->attributes->get('nik'), 'via_hris' => $request->attributes->get('via_hris', false), 'keys' => $request->attributes->get('hris_keys')]));
        });
    }

    /** Insert a token row the way the login service does, and return the matching Bearer value. */
    private function bearer(array $override = []): string
    {
        $raw = Str::random(40);
        $pat = new PersonalAccessTokenModel();
        $pat->forceFill(array_merge(['name' => config('app.token_app_name'), 'token' => $raw, 'nik' => self::NIK, 'expires_at' => now()->addDay()], $override))->save();

        return $pat->id . '|' . Crypt::encryptString($raw);
    }

    private function me(?string $bearer, array $headers = [])
    {
        return $this->withHeaders($headers + ($bearer === null ? [] : ['Authorization' => "Bearer $bearer"]))->getJson('/api/token-test/me');
    }

    public function test_a_route_without_a_token_is_401(): void
    {
        $this->me(null)->assertStatus(401)->assertJson(['success' => false, 'expired_token' => true, 'message' => "Request token can't be empty"]);
    }

    public function test_malformed_and_unknown_tokens_are_401(): void
    {
        foreach (['garbage', '999|' . Crypt::encryptString('x'), '1|not-encrypted'] as $token) {
            $this->me($token)->assertStatus(401)->assertJson(['message' => 'Token Invalid']);
        }
    }

    public function test_expired_wrong_name_and_mismatched_tokens_are_401(): void
    {
        $this->me($this->bearer(['expires_at' => now()->subMinute()]))->assertStatus(401);
        $this->me($this->bearer(['name' => 'other_app']))->assertStatus(401);
        [$id] = explode('|', $this->bearer());
        $this->me($id . '|' . Crypt::encryptString('not-the-stored-token'))->assertStatus(401);
    }

    public function test_a_valid_token_gives_the_nik_of_its_owner(): void
    {
        $this->me($this->bearer())->assertOk()->assertExactJson(['nik' => self::NIK, 'via_hris' => false, 'keys' => null]);
    }

    public function test_hris_calls_with_the_internal_key_and_the_nik_of_its_user(): void
    {
        config(['recruitment.internal_api_key' => 'test-internal-key']);
        $this->me(null, ['X-Internal-Key' => 'test-internal-key', 'X-Nik' => '777', 'X-Hris-Keys' => 'recruitment_process.view, not a key'])
            ->assertOk()->assertExactJson(['nik' => '777', 'via_hris' => true, 'keys' => ['recruitment_process.view']]);
        $this->me(null, ['X-Internal-Key' => 'wrong', 'X-Nik' => '777'])->assertStatus(401);
        $this->me(null, ['X-Internal-Key' => 'test-internal-key', 'X-Nik' => ''])->assertStatus(401);
    }

    public function test_an_unknown_route_returns_the_handler_json_404(): void
    {
        $this->getJson('/api/does-not-exist')->assertStatus(404)->assertJson(['success' => false, 'code' => 404]);
    }

    public function test_an_encoded_text_is_not_readable_and_decodes_back(): void
    {
        $base = new BaseController();
        $text = json_encode(['success' => true, 'data' => ['nama' => 'Uji é 中']]);
        $coded = $base->uencode($text);
        $this->assertNull(json_decode($coded), 'the body should be ciphertext, not JSON');
        $this->assertSame($text, $base->udecode($coded));
    }
}
