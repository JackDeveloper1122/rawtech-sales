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
}
