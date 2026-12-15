<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppOpen;
use App\Models\MicroApp;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin › Estadísticas: aperturas por app, actividad por usuario, activos y altas.
 *
 * Todo sale de app_opens (una fila por apertura) y de users.created_at. Los días
 * se cortan en hora argentina, aunque la base guarde en UTC.
 */
class StatsController extends Controller
{
    /** Períodos que ofrece la página, en días. */
    public const PERIODS = [7, 30, 90];

    public const DEFAULT_PERIOD = 30;

    private const TIMEZONE = 'America/Argentina/Buenos_Aires';

    /**
     * Corrimiento de esa zona en minutos, como texto para que el SQL sea literal.
     * Argentina está en UTC-3 fijo, sin horario de verano desde 2009; si eso
     * cambia, falla AdminStatsTest::test_the_offset_matches_the_timezone.
     */
    public const UTC_OFFSET_MINUTES = '-180';

    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'dias' => ['nullable', 'integer', Rule::in(self::PERIODS)],
        ]);
        $days = (int) ($data['dias'] ?? self::DEFAULT_PERIOD);

        // Desde la medianoche argentina de hace N-1 días, pasada a UTC: Laravel
        // manda las fechas a la consulta tal cual, sin convertirlas.
        $from = CarbonImmutable::now(self::TIMEZONE)->startOfDay()->subDays($days - 1);
        $since = $from->utc();

        return Inertia::render('admin/Stats', [
            'days' => $days,
            'periods' => self::PERIODS,
            'totals' => $this->totals($since),
            'daily' => $this->daily($from, $since, $days),
            'apps' => $this->apps($since),
            'users' => $this->users($since, $days),
        ]);
    }

    /**
     * @return array{users: int, newUsers: int, activeUsers: int, opens: int, guestOpens: int}
     */
    private function totals(CarbonImmutable $since): array
    {
        $inPeriod = fn () => AppOpen::where('opened_at', '>=', $since);

        return [
            'users' => User::count(),
            'newUsers' => User::where('created_at', '>=', $since)->count(),
            'activeUsers' => $inPeriod()->distinct()->count('user_id'),
            'opens' => $inPeriod()->count(),
            'guestOpens' => $inPeriod()->whereNull('user_id')->count(),
        ];
    }

    /**
     * Un registro por día del período, también los días sin movimiento.
     *
     * @return list<array{date: string, opens: int, activeUsers: int, newUsers: int}>
     */
    private function daily(CarbonImmutable $from, CarbonImmutable $since, int $days): array
    {
        $openDay = $this->localDate('opened_at');
        $opens = AppOpen::where('opened_at', '>=', $since)
            ->selectRaw("{$openDay} as day, count(*) as opens, count(distinct user_id) as active_users")
            ->groupByRaw($openDay)
            ->get()
            ->keyBy('day');

        $signupDay = $this->localDate('created_at');
        $signups = User::where('created_at', '>=', $since)
            ->selectRaw("{$signupDay} as day, count(*) as total")
            ->groupByRaw($signupDay)
            ->pluck('total', 'day');

        $series = [];

        for ($i = 0; $i < $days; $i++) {
            $date = $from->addDays($i)->toDateString();

            $series[] = [
                'date' => $date,
                'opens' => (int) ($opens[$date]->opens ?? 0),
                'activeUsers' => (int) ($opens[$date]->active_users ?? 0),
                'newUsers' => (int) ($signups[$date] ?? 0),
            ];
        }

        return $series;
    }

    /**
     * Todas las apps, también las que nadie abrió: ver cuáles no se usan es
     * parte de la respuesta. Las más abiertas primero.
     *
     * @return list<array<string, mixed>>
     */
    private function apps(CarbonImmutable $since): array
    {
        $period = AppOpen::where('opened_at', '>=', $since)
            ->selectRaw('micro_app_id, count(*) as opens, count(distinct user_id) as users, count(*) - count(user_id) as guest_opens')
            ->groupBy('micro_app_id')
            ->get()
            ->keyBy('micro_app_id');

        // La última apertura es de siempre, no del período: así se ve hace
        // cuánto no se abre una app que en el período quedó en cero.
        $lastOpened = AppOpen::selectRaw('micro_app_id, max(opened_at) as last_opened_at')
            ->groupBy('micro_app_id')
            ->pluck('last_opened_at', 'micro_app_id');

        return array_values(MicroApp::ordered()
            ->get()
            ->map(fn (MicroApp $app) => [
                'id' => $app->slug,
                'name' => $app->name,
                'icon' => $app->icon,
                'hue' => $app->hue,
                'logo' => $app->logoUrl(),
                'visible' => (bool) $app->getAttribute('visible'),
                'adminOnly' => $app->admin_only,
                'opens' => (int) ($period[$app->id]->opens ?? 0),
                'users' => (int) ($period[$app->id]->users ?? 0),
                'guestOpens' => (int) ($period[$app->id]->guest_opens ?? 0),
                'lastOpenedAt' => $this->iso($lastOpened[$app->id] ?? null),
            ])
            ->sortBy([['opens', 'desc'], ['name', 'asc']])
            ->all());
    }

    /**
     * Los usuarios con actividad más reciente primero; los que nunca abrieron
     * una app, al final, de las altas más nuevas a las más viejas.
     *
     * @return array<string, mixed>
     */
    private function users(CarbonImmutable $since, int $days): array
    {
        $inPeriod = fn ($query) => $query->where('opened_at', '>=', $since);

        return User::query()
            ->select(['id', 'name', 'email', 'is_admin', 'created_at'])
            ->withCount(['opens as period_opens' => $inPeriod])
            ->withMax('opens as last_opened_at', 'opened_at')
            ->addSelect(['period_apps' => AppOpen::selectRaw('count(distinct micro_app_id)')
                ->whereColumn('user_id', 'users.id')
                ->where('opened_at', '>=', $since),
            ])
            ->orderByDesc('last_opened_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25, pageName: 'pagina')
            ->appends(['dias' => $days])
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'isAdmin' => $user->is_admin,
                'createdAt' => $user->created_at?->toIso8601String(),
                'lastOpenedAt' => $this->iso($user->getAttribute('last_opened_at')),
                'opens' => (int) $user->getAttribute('period_opens'),
                'apps' => (int) $user->getAttribute('period_apps'),
            ])
            ->toArray();
    }

    /**
     * Expresión SQL con la fecha argentina (Y-m-d) de una columna guardada en UTC.
     * Todo es literal (la columna y el corrimiento): nada del request llega al SQL.
     *
     * @param  'opened_at'|'created_at'  $column
     * @return literal-string
     */
    private function localDate(string $column): string
    {
        $minutes = self::UTC_OFFSET_MINUTES;

        return match (DB::connection()->getDriverName()) {
            'sqlite' => "date({$column}, '{$minutes} minutes')",
            'pgsql' => "date({$column} + interval '{$minutes} minutes')",
            default => "date(date_add({$column}, interval {$minutes} minute))",
        };
    }

    /**
     * Las fechas que vuelven de un agregado (max) llegan como texto en UTC.
     */
    private function iso(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toIso8601String();
    }
}
