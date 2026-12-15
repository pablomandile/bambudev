<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una apertura de una app. Se anota con MicroApp::recordOpen().
 *
 * @property int $id
 * @property int $micro_app_id
 * @property int|null $user_id
 * @property CarbonImmutable $opened_at
 */
#[Fillable(['micro_app_id', 'user_id', 'opened_at'])]
class AppOpen extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['opened_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<MicroApp, $this>
     */
    public function microApp(): BelongsTo
    {
        return $this->belongsTo(MicroApp::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
