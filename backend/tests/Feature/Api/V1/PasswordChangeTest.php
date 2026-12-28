<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private function login(string $email, string $device): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'Password1234', 'device_name' => $device])->assertOk()->json('data.token');
    }

    public function test_temporary_password_blocks_everything_until_it_is_changed(): void
    {
        $this->makeUser(RoleName::Guardian, ['email' => 'familia@sige.test', 'must_change_password' => true]);
        $token = $this->login('familia@sige.test', 'Celular');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.must_change_password', true);
        $this->withToken($token)->getJson('/api/v1/dashboard/summary')->assertForbidden()->assertJsonPath('code', 'password_change_required');
        $this->withToken($token)->getJson('/api/v1/admissions/family')->assertForbidden()->assertJsonPath('code', 'password_change_required');

        $this->withToken($token)->putJson('/api/v1/auth/password', ['current_password' => 'Password1234', 'password' => 'NuevaClave2027', 'password_confirmation' => 'NuevaClave2027'])
            ->assertOk()->assertJsonPath('data.must_change_password', false);
        $this->withToken($token)->getJson('/api/v1/dashboard/summary')->assertOk();
    }

    public function test_change_validates_current_password_strength_and_confirmation(): void
    {
        $this->makeUser(RoleName::Teacher, ['email' => 'docente@sige.test']);
        $token = $this->login('docente@sige.test', 'Celular');
        $put = fn (array $data) => $this->withToken($token)->putJson('/api/v1/auth/password', $data);

        $put(['current_password' => 'Incorrecta123', 'password' => 'NuevaClave2027', 'password_confirmation' => 'NuevaClave2027'])
            ->assertUnprocessable()->assertJsonPath('errors.current_password.0', 'La contraseña actual no es correcta.');
        $put(['current_password' => 'Password1234', 'password' => 'corta', 'password_confirmation' => 'corta'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $put(['current_password' => 'Password1234', 'password' => 'NuevaClave2027', 'password_confirmation' => 'OtraClave2027'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $put(['current_password' => 'Password1234', 'password' => 'Password1234', 'password_confirmation' => 'Password1234'])
            ->assertUnprocessable()->assertJsonPath('errors.password.0', 'La nueva contraseña debe ser distinta de la actual.');
    }

    public function test_change_closes_other_devices_keeps_current_and_is_audited(): void
    {
        $user = $this->makeUser(RoleName::Teacher, ['email' => 'docente@sige.test']);
        $phone = $this->login('docente@sige.test', 'Celular');
        $tablet = $this->login('docente@sige.test', 'Tableta');
        $this->assertSame(2, $user->tokens()->count());

        $this->withToken($phone)->putJson('/api/v1/auth/password', ['current_password' => 'Password1234', 'password' => 'NuevaClave2027', 'password_confirmation' => 'NuevaClave2027'])->assertOk();

        $this->assertSame(['Celular'], $user->tokens()->pluck('name')->all());
        $this->assertTrue(Hash::check('NuevaClave2027', $user->fresh()->password));
        $this->assertTrue(AuditLog::where('event', 'auth.password_changed')->where('user_id', $user->id)->exists());
        $this->assertStringNotContainsString('NuevaClave2027', AuditLog::where('event', 'auth.password_changed')->first()->toJson());
        $this->app['auth']->forgetGuards();
        $this->withToken($tablet)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['email' => 'docente@sige.test', 'password' => 'Password1234', 'device_name' => 'X'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['email' => 'docente@sige.test', 'password' => 'NuevaClave2027', 'device_name' => 'X'])->assertOk();
    }

    public function test_spa_session_change_keeps_the_current_session(): void
    {
        $this->makeUser(RoleName::Teacher, ['email' => 'docente@sige.test', 'must_change_password' => true]);
        $spa = ['Referer' => 'http://localhost:5173', 'Origin' => 'http://localhost:5173'];
        $this->withHeaders($spa)->postJson('/api/v1/auth/login', ['email' => 'docente@sige.test', 'password' => 'Password1234'])->assertOk();
        $this->withHeaders($spa)->putJson('/api/v1/auth/password', ['current_password' => 'Password1234', 'password' => 'NuevaClave2027', 'password_confirmation' => 'NuevaClave2027'])->assertOk();
        $this->withHeaders($spa)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.must_change_password', false);
    }
}
