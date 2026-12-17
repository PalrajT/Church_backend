<?php

namespace App\Models\System;

use App\Helpers\Common;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class Audit extends Model
{
    protected $fillable = [
        'user_type', 'user_id', 'event', 'auditable_type', 'auditable_id',
        'old_values', 'new_values', 'url', 'ip_address', 'user_agent', 'tags',
    ];

    protected $casts = ['old_values' => 'array', 'new_values' => 'array'];

    public function auditable()
    {
        return $this->morphTo();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function scopeToTenant(Builder $query, $request): Builder
    {
        $user = method_exists($request, 'user') ? $request->user() : ($request->user ?? null);
        if ($user && $user->isSuperUser()) {
            return $query;
        }

        $scopedChurchId = $user?->churches_id ?: (method_exists($request, 'attributes') ? $request->attributes->get('churches_id') : null);
        if ($scopedChurchId) {
            return $query->whereHas('user', fn ($uq) => $uq->where('churches_id', $scopedChurchId));
        }

        return $query->whereRaw('1 = 0');
    }

    public static function index(object $request)
    {
        $response = null;
        try {
            $qry = self::scopeToTenant(static::with('user'), $request)->orderBy('id', 'desc');
            if ($request->auditable_type ?? null) {
                $qry->where('auditable_type', $request->auditable_type);
            }
            if ($request->auditable_id ?? null) {
                $qry->where('auditable_id', $request->auditable_id);
            }
            if ($request->search ?? null) {
                $text = is_array($request->search) ? ($request->search['text'] ?? null) : $request->search;
                $field = is_array($request->search) ? ($request->search['field'] ?? 'event') : 'event';
                if ($text) {
                    $escaped = addcslashes((string) $text, '%_\\');
                    if ($field === 'user') {
                        $qry->whereHas('user', function ($uq) use ($escaped) {
                            $uq->where('display_name', 'like', "%{$escaped}%")
                               ->orWhere('username', 'like', "%{$escaped}%");
                        });
                    } elseif ($field === 'auditable_type') {
                        $qry->where('auditable_type', 'like', "%{$escaped}%");
                    } else {
                        $qry->where('event', 'like', "%{$escaped}%");
                    }
                }
            }
            $response = Common::paginateWithDefaults($qry, $request);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }
}
