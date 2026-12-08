<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\LoginAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_client_gets_a_bearer_token_with_roles_and_permissions(): void
    {
        $user = $this->makeUser(RoleName::Teacher, ['email' => 'docente.prueba@sige.test']);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'DOCENTE.prueba@sige.test',
            'password' => 'Password1234',
            'device_name' => 'Android de prueba',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'docente.prueba@sige.test')
            ->assertJsonPath('data.user.roles.0.name', RoleName::Teacher->value)
            ->assertJsonFragment(['attendance.create']);

        $token = $response->json('data.token');
        $this->assertNotEmpty($token);
        $this->assertNotNull($user->tokens()->first()->expires_at);

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->assertDatabaseHas('login_attempts', ['user_id' => $user->id, 'successful' => true, 'client' => 'mobile']);
        $this->assertTrue(AuditLog::where('event', 'auth.login')->where('user_id', $user->id)->exists());
    }

    public function test_spa_login_uses_session_cookie_and_returns_no_token(): void
    {
        $user = $this->makeUser(RoleName::InstitutionAdmin);
        $spa = ['Referer' => 'http://localhost:5173/login', 'Origin' => 'http://localhost:5173'];

        $this->withHeaders($spa)->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Password1234'])
            ->assertOk()
            ->assertJsonPath('data.token', null);

        $this->assertAuthenticatedAs($user, 'web');
        $this->withHeaders($spa)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', $user->email);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_client_without_session_must_send_device_name(): void
    {
        $user = $this->makeUser(RoleName::Teacher);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Password1234'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation_error')
            ->assertJsonValidationErrors('device_name');
    }

    public function test_invalid_credentials_use_generic_message_and_are_recorded(): void
    {
        $user = $this->makeUser(RoleName::Teacher);

        $wrongPassword = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'incorrecta', 'device_name' => 'x']);
        $unknownEmail = $this->postJson('/api/v1/auth/login', ['email' => 'nadie@sige.test', 'password' => 'incorrecta', 'device_name' => 'x']);

        $wrongPassword->assertStatus(422)->assertJsonPath('code', 'validation_error');
        $this->assertSame($wrongPassword->json('errors.email'), $unknownEmail->json('errors.email'));
        $this->assertSame(2, LoginAttempt::where('successful', false)->where('failure_reason', 'invalid_credentials')->count());
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = $this->makeUser(RoleName::Teacher, ['is_active' => false]);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Password1234', 'device_name' => 'x'])
            ->assertStatus(422);

        $this->assertDatabaseHas('login_attempts', ['user_id' => $user->id, 'failure_reason' => 'inactive']);
    }

    public function test_login_is_throttled_after_five_failed_attempts_and_block_is_logged(): void
    {
        $user = $this->makeUser(RoleName::Teacher);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'mala', 'device_name' => 'x'])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Password1234', 'device_name' => 'x'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'too_many_requests');

        $this->assertDatabaseHas('login_attempts', ['email' => $user->email, 'failure_reason' => 'throttled']);
    }

    public function test_successful_logins_do_not_consume_the_failed_attempt_budget(): void
    {
        $user = $this->makeUser(RoleName::Teacher);

        for ($i = 0; $i < 7; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Password1234', 'device_name' => "d{$i}"])->assertOk();
        }
    }

    public function test_unauthenticated_requests_get_standard_401(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertExactJson(['message' => 'No autenticado.', 'code' => 'unauthenticated']);
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $user = $this->makeUser(RoleName::Teacher);
        $token = $user->createToken('móvil')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_deactivated_user_loses_access_immediately_even_with_valid_token(): void
    {
        $user = $this->makeUser(RoleName::Teacher);
        $token = $user->createToken('móvil')->plainTextToken;
        $user->forceFill(['is_active' => false])->save();

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('code', 'account_inactive');
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_user_can_list_and_revoke_own_devices_only(): void
    {
        $user = $this->makeUser(RoleName::Teacher);
        $other = $this->makeUser(RoleName::Teacher);
        $token = $user->createToken('teléfono')->plainTextToken;
        $user->createToken('tableta');
        $foreign = $other->createToken('ajeno')->accessToken;

        $this->withToken($token)->getJson('/api/v1/auth/tokens')->assertOk()->assertJsonCount(2, 'data');
        $this->withToken($token)->deleteJson("/api/v1/auth/tokens/{$foreign->id}")->assertStatus(404);
        $this->assertSame(1, $other->tokens()->count());
    }
}
