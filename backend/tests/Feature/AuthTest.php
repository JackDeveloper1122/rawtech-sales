<?php

namespace Tests\Feature;

use App\Models\User;

class AuthTest extends ApiTestCase
{
    public function test_rep_can_log_in_and_get_a_token(): void
    {
        User::factory()->create(['email' => 'rep@example.com', 'password' => 'secret-pass-1']);

        $res = $this->postJson('/api/login', ['email' => 'rep@example.com', 'password' => 'secret-pass-1'])
            ->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'name', 'role']]);

        $this->withToken($res->json('token'))->getJson('/api/me')->assertOk()->assertJsonPath('email', 'rep@example.com');
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create(['email' => 'rep@example.com', 'password' => 'secret-pass-1']);

        $this->postJson('/api/login', ['email' => 'rep@example.com', 'password' => 'nope'])->assertStatus(422);
    }

    public function test_disabled_rep_cannot_log_in(): void
    {
        User::factory()->create(['email' => 'gone@example.com', 'password' => 'secret-pass-1', 'status' => 'disabled']);

        $this->postJson('/api/login', ['email' => 'gone@example.com', 'password' => 'secret-pass-1'])->assertStatus(422);
    }

    public function test_api_needs_a_token(): void
    {
        $this->getJson('/api/home')->assertUnauthorized();
        $this->getJson('/api/visitors')->assertUnauthorized();
    }

    public function test_login_ignores_email_capitals_and_spaces(): void
    {
        $u = \App\Models\User::where('role', 'rep')->firstOrFail();
        $u->update(['password' => 'secret-pass-1']);
        $this->postJson('/api/login', ['email' => '  '.strtoupper($u->email).' ', 'password' => 'secret-pass-1'])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_changed_admin_secret_resets_the_admin_on_deploy(): void
    {
        $admin = \App\Models\User::factory()->create(['email' => 'boss@example.com', 'role' => 'admin', 'password' => 'old-password-1']);
        putenv('ADMIN_EMAIL=Boss@Example.com'); putenv('ADMIN_PASSWORD=new-password-9');
        $_ENV['ADMIN_EMAIL'] = 'Boss@Example.com'; $_ENV['ADMIN_PASSWORD'] = 'new-password-9';
        $this->seed(\Database\Seeders\SetupSeeder::class);
        $this->postJson('/api/login', ['email' => 'boss@example.com', 'password' => 'new-password-9'])->assertOk();
        putenv('ADMIN_EMAIL'); putenv('ADMIN_PASSWORD'); unset($_ENV['ADMIN_EMAIL'], $_ENV['ADMIN_PASSWORD']);
    }
}
