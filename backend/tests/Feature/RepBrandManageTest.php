<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\User;

class RepBrandManageTest extends ApiTestCase
{
    public function test_admin_can_edit_suspend_and_delete_a_rep(): void
    {
        $admin = $this->asAdmin();
        $rep = User::where('role', 'rep')->firstOrFail();

        $this->putJson("/api/settings/reps/{$rep->id}", ['pseudo_name' => 'Clark Jones', 'region' => 'US', 'shift_start' => '18:00'])
            ->assertOk()->assertJsonPath('name', 'Clark Jones')->assertJsonPath('region', 'US');

        $rep->createToken('t');
        $this->putJson("/api/settings/reps/{$rep->id}", ['status' => 'disabled'])->assertOk()->assertJsonPath('status', 'disabled');
        $this->assertSame(0, $rep->tokens()->count(), 'suspending signs them out');

        $this->putJson("/api/settings/reps/{$rep->id}", ['status' => 'active'])->assertOk()->assertJsonPath('status', 'active');

        $this->deleteJson("/api/settings/reps/{$rep->id}")->assertOk();
        $this->assertNull(User::find($rep->id));

        $this->deleteJson("/api/settings/reps/{$admin->id}")->assertStatus(422);
        $this->putJson("/api/settings/reps/{$admin->id}", ['status' => 'disabled'])->assertStatus(422);
    }

    public function test_reps_cannot_manage_reps_or_brands(): void
    {
        $this->asRep('Megan');
        $other = User::where('role', 'rep')->where('name', '!=', 'Megan')->firstOrFail();
        $this->putJson("/api/settings/reps/{$other->id}", ['status' => 'disabled'])->assertForbidden();
        $this->deleteJson('/api/brands/'.Brand::first()->id)->assertForbidden();
    }

    public function test_admin_can_suspend_and_delete_a_brand(): void
    {
        $this->asAdmin();
        $brand = Brand::where('public_key', 'inkwell')->firstOrFail();

        $this->putJson("/api/brands/{$brand->id}/status", ['status' => 'paused'])->assertOk()->assertJsonPath('status', 'paused');
        $this->postJson('/w/inkwell/session', ['page' => 'x'])->assertNotFound();

        $this->putJson("/api/brands/{$brand->id}/status", ['status' => 'live'])->assertOk();
        $this->deleteJson("/api/brands/{$brand->id}")->assertOk();
        $this->assertNull(Brand::find($brand->id));
    }
}
