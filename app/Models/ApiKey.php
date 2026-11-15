<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ApiKeyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Una clave de la API propia. La clave en sí no se guarda: solo su SHA-256, que
 * alcanza para buscarla porque son 40 caracteres al azar (no es una contraseña
 * elegida por alguien, no hay diccionario contra el cual probar).
 *
 * @property int $id
 * @property string $name
 * @property string $key_hash
 * @property string $last_four
 * @property int|null $created_by
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable $created_at
 * @property-read User|null $creator
 */
class ApiKey extends Model
{
    /** @use HasFactory<ApiKeyFactory> */
    use HasFactory;

    /** Así empiezan las claves: ayuda a reconocerlas en un .env o en un log. */
    public const PREFIX = 'bd_';

    /** Cada cuánto, como mucho, se anota el último uso (no una escritura por consulta). */
    public const TOUCH_EVERY_SECONDS = 60;

    protected $fillable = ['name', 'key_hash', 'last_four', 'created_by'];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Genera una clave nueva. Devuelve el modelo y la clave en claro, que no se
     * vuelve a poder ver.
     *
     * @return array{0: ApiKey, 1: string}
     */
    public static function generate(string $name, ?User $creator = null): array
    {
        $plain = self::PREFIX.Str::random(40);

        $key = self::create([
            'name' => $name,
            'key_hash' => self::hash($plain),
            'last_four' => substr($plain, -4),
            'created_by' => $creator?->id,
        ]);

        return [$key, $plain];
    }

    /**
     * La clave vigente que corresponde a este texto, o null.
     */
    public static function findActive(string $plain): ?self
    {
        if ($plain === '') {
            return null;
        }

        // Se busca por el hash: la comparación la hace la base sobre un índice
        // único, y lo que viaja en la consulta nunca es la clave.
        return self::query()->active()->where('key_hash', self::hash($plain))->first();
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /**
     * @param  Builder<ApiKey>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('revoked_at');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function revoke(): void
    {
        if (! $this->isRevoked()) {
            $this->forceFill(['revoked_at' => now()])->save();
        }
    }

    /**
     * Anota el último uso, sin escribir en la base en cada consulta.
     */
    public function touchLastUsed(): void
    {
        if ($this->last_used_at === null || $this->last_used_at->diffInSeconds(now()) >= self::TOUCH_EVERY_SECONDS) {
            $this->forceFill(['last_used_at' => now()])->saveQuietly();
        }
    }
}
