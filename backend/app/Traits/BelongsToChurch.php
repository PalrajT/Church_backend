<?php

namespace App\Traits;

use App\Models\System\Church;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToChurch
{
    protected static function bootBelongsToChurch(): void
    {
        static::creating(function ($model) {
            if (is_null($model->churches_id)) {
                $model->churches_id = request()->attributes->get('jwt_church_id')
                    ?? request()->attributes->get('churches_id')
                    ?? request()->user()?->churches_id;
            }
        });

        static::addGlobalScope('church', function (Builder $query) {
            $user = request()->user();

            // Super users see everything — no filter
            if ($user && $user->isSuperUser()) {
                return;
            }

            // JWT-sourced churches_id is set on request attributes by AuthenticateApi (F-005 fix).
            // Fall back to user model column only for CLI/queue contexts where no request exists.
            $churchId = request()->attributes->get('jwt_church_id')
                ?? request()->attributes->get('churches_id')
                ?? $user?->churches_id
                ?? null;

            if ($churchId) {
                $query->where('churches_id', $churchId);
            }
        });
    }

    public function getChurchAttribute(): ?Church
    {
        return Church::findConfig($this->churches_id);
    }

    /**
     * Remove the global scope — useful for super user queries.
     */
    public static function withoutChurchScope(): Builder
    {
        return static::withoutGlobalScope('church');
    }
}
