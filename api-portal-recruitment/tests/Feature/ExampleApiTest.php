<?php

namespace Tests\Feature;

use App\Http\Controllers\BaseController;
use App\Models\PersonalAccessTokenModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Smoke test of the template stack: middleware, token check, controller, model, migrations, response helpers. */
class ExampleApiTest extends TestCase
{
    use RefreshDatabase;

    private const NIK = '12345';

    /**
     * personal_access_token belongs to the login service (hr_master_2026), not to this project's migrations.
     * The tests run on SQLite, so build a stub with the same columns as the real table.
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('personal_access_token')) {
            Schema::create('personal_access_token', function ($table) {
                $table->bigIncrements('id');
                $table->string('nik', 10)->nullable();
                $table->string('name', 150);
                $table->string('token', 100);
                $table->dateTime('last_used_at')->nullable();
                $table->dateTime('expires_at')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }
    }

    /** Insert a token row the way the login service would, and return the matching Bearer value. */
    private function bearer(array $override = []): string
    {
        $raw = Str::random(40);
        $pat = new PersonalAccessTokenModel();
        $pat->forceFill(array_merge([
            'name' => 'ess_mobile',
            'token' => $raw,
            'nik' => self::NIK,
            'expires_at' => now()->addDay(),
        ], $override))->save();

        return $pat->id . '|' . Crypt::encryptString($override['token'] ?? $raw);
    }

    private function asPostman(?string $bearer = null)
    {
        // jsonTrue() encrypts the body unless the User-Agent contains "postman"
        $headers = ['User-Agent' => 'PostmanRuntime/7.0'];
        if ($bearer) $headers['Authorization'] = "Bearer $bearer";
        return $this->withHeaders($headers);
    }

    public function test_migrations_create_and_drop_the_tables(): void
    {
        $this->assertTrue(Schema::hasTable('examples'));

        Artisan::call('migrate:rollback');

        $this->assertFalse(Schema::hasTable('examples'));

        // MySQL commits DDL, so put the tables back for the tests that run after this one
        Artisan::call('migrate');
        $this->assertTrue(Schema::hasTable('examples'));
    }

    public function test_protected_route_without_token_is_401(): void
    {
        $this->asPostman()->getJson('/api/example')
            ->assertStatus(401)
            ->assertJson(['success' => false, 'expired_token' => true, 'message' => "Request token can't be empty"]);
    }

    public function test_malformed_and_unknown_tokens_are_401(): void
    {
        $this->asPostman('garbage')->getJson('/api/example')->assertStatus(401)->assertJson(['message' => 'Token Invalid']);
        $this->asPostman('999|' . Crypt::encryptString('x'))->getJson('/api/example')->assertStatus(401)->assertJson(['message' => 'Token Invalid']);
        $this->asPostman('1|not-encrypted')->getJson('/api/example')->assertStatus(401)->assertJson(['message' => 'Token Invalid']);
    }

    public function test_expired_wrong_name_and_mismatched_tokens_are_401(): void
    {
        $expired = $this->bearer(['expires_at' => now()->subMinute()]);
        $this->asPostman($expired)->getJson('/api/example')->assertStatus(401);

        $wrongName = $this->bearer(['name' => 'other_app']);
        $this->asPostman($wrongName)->getJson('/api/example')->assertStatus(401);

        [$id] = explode('|', $this->bearer());
        $this->asPostman($id . '|' . Crypt::encryptString('not-the-stored-token'))->getJson('/api/example')->assertStatus(401);
    }

    public function test_create_list_and_show_with_a_valid_token(): void
    {
        $bearer = $this->bearer();

        $this->asPostman($bearer)->getJson('/api/example')
            ->assertOk()->assertExactJson(['success' => true, 'data' => []]);

        $created = $this->asPostman($bearer)->postJson('/api/example', ['name' => 'First', 'description' => 'hello'])
            ->assertOk()
            ->assertJson(['success' => true, 'message' => 'Example created successfully.',
                'data' => ['id' => 1, 'name' => 'First', 'description' => 'hello', 'created_by' => self::NIK]]);

        $id = $created->json('data.id');

        $this->asPostman($bearer)->getJson('/api/example')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'First');

        $this->asPostman($bearer)->getJson("/api/example/$id")
            ->assertOk()->assertJsonPath('data.id', $id);
    }

    public function test_missing_record_and_invalid_input(): void
    {
        $bearer = $this->bearer();

        $this->asPostman($bearer)->getJson('/api/example/999')
            ->assertStatus(404)->assertJson(['success' => false, 'message' => 'Example not found.']);

        $this->asPostman($bearer)->postJson('/api/example', ['description' => 'no name'])
            ->assertStatus(400)->assertJsonPath('success', false)->assertJsonStructure(['data' => ['name']]);
    }

    public function test_unknown_route_returns_the_handler_json_404(): void
    {
        $this->asPostman()->getJson('/api/does-not-exist')
            ->assertStatus(404)->assertExactJson(['success' => false, 'message' => 'Ops.. Not Found', 'code' => 404]);
    }

    public function test_response_is_encrypted_for_non_postman_clients_and_decodes_back(): void
    {
        $bearer = $this->bearer();

        $response = $this->withHeaders(['User-Agent' => 'Dart/3.0', 'Authorization' => "Bearer $bearer"])->get('/api/example');

        $response->assertOk();
        $body = $response->getContent();
        $this->assertNull(json_decode($body), 'body should be ciphertext, not JSON');
        $this->assertSame(['success' => true, 'data' => []], json_decode((new BaseController())->udecode($body), true));
    }
}
