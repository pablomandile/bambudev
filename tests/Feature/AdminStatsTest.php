<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\StatsController;
use App\Models\AppOpen;
use App\Models\MicroApp;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminStatsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create(['name' => 'Admin']);
        $user->forceFill(['is_admin' => true])->save();

        return $user;
    }

    private function open(MicroApp $app, ?User $user, string $when): void
    {
        AppOpen::create([
            'micro_app_id' => $app->id,
            'user_id' => $user?->id,
            'opened_at' => CarbonImmutable::parse($when, 'America/Argentina/Buenos_Aires')->utc(),
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_guests_are_sent_to_login_and_non_admins_are_forbidden()
    {
        $this->get(route('admin.stats.index'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get(route('admin.stats.index'))
            ->assertForbidden();
    }

    public function test_opening_an_app_records_it_in_both_ways()
    {
        $user = User::factory()->create();
        $app = MicroApp::factory()->create(['target' => 'https://agendaflex.example']);

        $this->actingAs($user)->post(route('apps.open', $app));
        $this->actingAs($user)->post(route('apps.remember', $app));

        $this->assertSame(2, AppOpen::where('micro_app_id', $app->id)->where('user_id', $user->id)->count());
    }

    public function test_guest_opens_are_recorded_without_a_user()
    {
        $app = MicroApp::factory()->create(['target' => 'https://agendaflex.example']);

        $this->post(route('apps.open', $app));

        $this->assertDatabaseHas('app_opens', ['micro_app_id' => $app->id, 'user_id' => null]);
    }

    public function test_an_app_without_target_is_not_counted_as_opened()
    {
        $user = User::factory()->create();
        $app = MicroApp::factory()->create(['target' => null]);

        $this->actingAs($user)->post(route('apps.open', $app));
        $this->actingAs($user)->post(route('apps.remember', $app));

        $this->assertDatabaseCount('app_opens', 0);
    }

    public function test_admins_see_totals_daily_series_app_ranking_and_users()
    {
        // 15/12 a las 12:00 en Buenos Aires.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 12:00', 'America/Argentina/Buenos_Aires'));

        $admin = $this->admin();
        $ana = User::factory()->create(['name' => 'Ana', 'created_at' => now()->subDays(2)]);
        $beto = User::factory()->create(['name' => 'Beto', 'created_at' => now()->subDays(60)]);

        $billetera = MicroApp::factory()->create(['name' => 'Billetera']);
        $agenda = MicroApp::factory()->create(['name' => 'Agenda']);
        $huella = MicroApp::factory()->create(['name' => 'Huella']);

        // 14/12 a las 23:30 en Argentina ya es 15/12 en UTC: tiene que contar el 14.
        $this->open($billetera, $ana, '2026-12-14 23:30');
        $this->open($billetera, $ana, '2026-12-15 09:00');
        $this->open($billetera, $beto, '2026-12-15 10:00');
        $this->open($agenda, $ana, '2026-12-13 08:00');
        $this->open($agenda, null, '2026-12-15 11:00');
        // Fuera del período de 7 días, dentro del de 30.
        $this->open($huella, $beto, '2026-11-30 10:00');

        $this->actingAs($admin)
            ->get(route('admin.stats.index', ['dias' => 7]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/Stats')
                ->where('days', 7)
                ->where('totals', [
                    'users' => 3,
                    'newUsers' => 2, // Ana y el admin
                    'activeUsers' => 2,
                    'opens' => 5,
                    'guestOpens' => 1,
                ])
                ->has('daily', 7)
                ->where('daily.0.date', '2026-12-09')
                ->where('daily.4', ['date' => '2026-12-13', 'opens' => 1, 'activeUsers' => 1, 'newUsers' => 1])
                ->where('daily.5.opens', 1)
                ->where('daily.6', ['date' => '2026-12-15', 'opens' => 3, 'activeUsers' => 2, 'newUsers' => 1])
                ->has('apps', 3)
                ->where('apps.0.name', 'Billetera')
                ->where('apps.0.opens', 3)
                ->where('apps.0.users', 2)
                ->where('apps.1.name', 'Agenda')
                ->where('apps.1.guestOpens', 1)
                // Sin aperturas en el período, pero con la última de siempre.
                ->where('apps.2.name', 'Huella')
                ->where('apps.2.opens', 0)
                ->whereNot('apps.2.lastOpenedAt', null)
                ->has('users.data', 3)
                ->where('users.data.0.name', 'Beto') // la apertura más reciente
                ->where('users.data.0.opens', 1)
                ->where('users.data.1.name', 'Ana')
                ->where('users.data.1.opens', 3)
                ->where('users.data.1.apps', 2)
                ->where('users.data.2.name', 'Admin')
                ->where('users.data.2.lastOpenedAt', null)
                ->missing('users.data.0.password')
            );

        // Con 30 días entra la apertura de Huella.
        $this->actingAs($admin)
            ->get(route('admin.stats.index', ['dias' => 30]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('totals.opens', 6)
                ->has('daily', 30)
                ->where('apps.2.name', 'Huella')
                ->where('apps.2.opens', 1)
            );
    }

    public function test_the_period_defaults_to_30_days_and_rejects_other_values()
    {
        $this->actingAs($this->admin())
            ->get(route('admin.stats.index'))
            ->assertInertia(fn (Assert $page) => $page->where('days', 30)->has('daily', 30));

        $this->actingAs($this->admin())
            ->get(route('admin.stats.index', ['dias' => 365]))
            ->assertSessionHasErrors('dias');
    }

    public function test_the_offset_matches_the_timezone()
    {
        foreach (['2026-01-15', '2026-07-15', now()->toDateString()] as $day) {
            $this->assertSame(
                (int) StatsController::UTC_OFFSET_MINUTES,
                (int) CarbonImmutable::parse($day, 'America/Argentina/Buenos_Aires')->utcOffset(),
                "El corrimiento de Argentina ya no es el de StatsController ({$day}).",
            );
        }
    }

    public function test_deleting_a_user_keeps_their_opens_as_anonymous()
    {
        $user = User::factory()->create();
        $app = MicroApp::factory()->create();
        $this->open($app, $user, 'now');

        $user->delete();

        $this->assertDatabaseHas('app_opens', ['micro_app_id' => $app->id, 'user_id' => null]);
    }
}
