<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\SetupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SetupSeeder::class, DemoSeeder::class]);
    }

    protected function asRep(string $name = 'Harry'): User
    {
        $user = User::where('pseudo_name', $name)->firstOrFail();
        Sanctum::actingAs($user);

        return $user;
    }

    protected function asAdmin(): User
    {
        $user = User::factory()->create(['role' => 'admin', 'pseudo_name' => 'Boss']);
        Sanctum::actingAs($user);

        return $user;
    }
}
