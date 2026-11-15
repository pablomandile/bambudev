<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminApiKeysTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create(['name' => 'Pablo']);
        $user->forceFill(['is_admin' => true])->save();

        return $user;
    }

    public function test_guests_are_sent_to_login()
    {
        $this->get(route('admin.api-keys.index'))->assertRedirect(route('login'));
    }

    public function test_non_admins_cannot_see_generate_or_revoke_keys()
    {
        $key = ApiKey::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.api-keys.index'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.api-keys.store'), ['name' => 'intrusa'])->assertForbidden();
        $this->actingAs($user)->patch(route('admin.api-keys.revoke', $key))->assertForbidden();

        $this->assertDatabaseCount('api_keys', 1);
        $this->assertNull($key->fresh()->revoked_at);
    }

    public function test_admins_see_the_keys_without_the_secret()
    {
        ApiKey::factory()->revoked()->create(['name' => 'vieja']);
        [$active] = ApiKey::generate('mibilletera', $this->admin());

        $this->actingAs($this->admin())
            ->get(route('admin.api-keys.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/ApiKeys')
                ->has('keys', 2)
                // Las vigentes primero.
                ->where('keys.0.name', 'mibilletera')
                ->where('keys.0.lastFour', $active->last_four)
                ->where('keys.0.createdBy', 'Pablo')
                ->where('keys.0.revokedAt', null)
                ->where('keys.1.name', 'vieja')
                ->missing('keys.0.key_hash')
                ->missing('keys.0.key')
                ->where('endpoint', url('/api/v1'))
            );
    }

    public function test_generating_a_key_shows_it_once_and_it_works_against_the_api()
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from(route('admin.api-keys.index'))
            ->post(route('admin.api-keys.store'), ['name' => 'mibilletera'])
            ->assertRedirect(route('admin.api-keys.index'));

        // La visita que sigue al redirect trae la clave en el flash…
        $flash = $this->flashFromFollowUp($admin);
        $key = ApiKey::sole();

        $this->assertSame('mibilletera', $flash['name']);
        $this->assertSame($key->id, $flash['id']);
        $this->assertSame(hash('sha256', $flash['key']), $key->key_hash);
        $this->assertSame($admin->id, $key->created_by);

        // …y ninguna otra vuelve a mostrarla.
        $this->actingAs($admin)->get(route('admin.api-keys.index'))
            ->assertDontSee($flash['key'], escape: false);

        // Y la API la acepta.
        $this->getJson('/api/v1/dolares/blue/2026-01-01', ['X-Api-Key' => $flash['key']])
            ->assertNotFound(); // autenticada: 404 porque no hay registro, no 401
    }

    public function test_the_name_is_required_and_kept_simple()
    {
        $this->actingAs($this->admin())
            ->post(route('admin.api-keys.store'), ['name' => ''])
            ->assertSessionHasErrors('name');

        $this->actingAs($this->admin())
            ->post(route('admin.api-keys.store'), ['name' => '<script>'])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseCount('api_keys', 0);
    }

    public function test_revoking_a_key_cuts_off_the_api_at_once()
    {
        [$key, $plain] = ApiKey::generate('mibilletera');

        $this->actingAs($this->admin())
            ->patch(route('admin.api-keys.revoke', $key))
            ->assertRedirect();

        $this->assertNotNull($key->fresh()->revoked_at);
        $this->getJson('/api/v1/dolares', ['X-Api-Key' => $plain])->assertUnauthorized();
    }

    public function test_revoking_twice_keeps_the_first_date()
    {
        $key = ApiKey::factory()->revoked()->create();
        $revokedAt = $key->revoked_at;

        $this->actingAs($this->admin())->patch(route('admin.api-keys.revoke', $key));

        $this->assertEquals($revokedAt, $key->fresh()->revoked_at);
    }

    /**
     * El flash de Inertia llega en la visita que sigue al redirect.
     *
     * @return array{id: int, name: string, key: string}
     */
    private function flashFromFollowUp(User $admin): array
    {
        $flash = null;

        $this->actingAs($admin)->get(route('admin.api-keys.index'))
            ->assertInertia(function (Assert $page) use (&$flash) {
                $flash = $page->toArray()['flash']['apiKey'] ?? null;
            });

        $this->assertNotNull($flash, 'No llegó la clave nueva en el flash.');

        return $flash;
    }
}
