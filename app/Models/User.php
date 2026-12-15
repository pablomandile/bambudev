<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string|null $password
 * @property string|null $google_id
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property bool $is_admin
 * @property array{wallpaper?: string, generic_icons?: bool, home_hidden?: list<string>, app_open?: string}|null $preferences
 */
#[Fillable(['name', 'email', 'password', 'preferences'])]
#[Hidden(['password', 'google_id', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_admin' => 'boolean',
            'preferences' => 'array',
        ];
    }

    /**
     * Apps abiertas hace poco, la más reciente primero.
     *
     * @return BelongsToMany<MicroApp, $this>
     */
    public function recentApps(): BelongsToMany
    {
        return $this->belongsToMany(MicroApp::class, 'app_user_recents')
            ->withPivot('opened_at')
            ->orderByPivot('opened_at', 'desc');
    }

    /**
     * Cada vez que abrió una app (para las estadísticas de Admin).
     *
     * @return HasMany<AppOpen, $this>
     */
    public function opens(): HasMany
    {
        return $this->hasMany(AppOpen::class);
    }

    public function touchRecentApp(MicroApp $app): void
    {
        $this->recentApps()->syncWithoutDetaching([
            $app->id => ['opened_at' => now()],
        ]);
    }
}
