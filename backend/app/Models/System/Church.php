<?php

namespace App\Models\System;

use App\Models\Child\Child;
use App\Models\Settings\PracticeConfiguration;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Auditable;

class Church extends Model implements Auditable
{
    use HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected $fillable = [
        'id', 'uuid', 'name', 'short_name', 'slug', 'link_token', 'status',
        'contact_email', 'contact_phone', 'address',
        'db_host', 'db_port', 'db_name', 'db_external_name', 'db_username', 'db_password',
        'db_charset', 'db_collation',
        'created_user_id', 'updated_user_id', 'deleted_user_id',
    ];

    protected $hidden = [
        'db_host',
        'db_port',
        'db_name',
        'db_external_name',
        'db_username',
        'db_password',
    ];

    /**
     * Return all static parish/church models defined in config/churches.php.
     *
     * @return Collection<int, self>
     */
    public static function allFromConfig(): Collection
    {
        $parishes = config('churches.parishes', []);

        return collect($parishes)->map(function (array $row) {
            $model = new static();
            $model->forceFill([
                'id' => $row['id'],
                'uuid' => $row['uuid'] ?? null,
                'name' => $row['name'],
                'short_name' => $row['short_name'] ?? $row['name'],
                'slug' => $row['slug'],
                'link_token' => $row['link_token'] ?? null,
                'status' => $row['status'] ?? 'active',
                'db_host' => $row['db_host'] ?? config('database.connections.mysql.host'),
                'db_port' => $row['db_port'] ?? config('database.connections.mysql.port'),
                'db_name' => $row['db_name'] ?? null,
                'db_external_name' => $row['db_external_name'] ?? null,
                'db_username' => $row['db_username'] ?? config('database.connections.mysql.username'),
                'db_password' => $row['db_password'] ?? config('database.connections.mysql.password'),
                'db_charset' => $row['db_charset'] ?? config('database.connections.mysql.charset', 'utf8mb4'),
                'db_collation' => $row['db_collation'] ?? config('database.connections.mysql.collation', 'utf8mb4_unicode_ci'),
                'contact_email' => $row['contact_email'] ?? null,
                'contact_phone' => $row['contact_phone'] ?? null,
                'address' => $row['address'] ?? null,
            ]);
            $model->exists = true;

            return $model;
        })->values();
    }

    /**
     * Return active static parish/church models defined in config/churches.php.
     *
     * @return Collection<int, self>
     */
    public static function activeFromConfig(): Collection
    {
        return static::allFromConfig()->filter(fn (self $c) => $c->status === 'active')->values();
    }

    /**
     * Find a static church by numeric ID from config/churches.php.
     */
    public static function findConfig(int|string|null $id): ?self
    {
        if ($id === null || $id === '' || ! is_numeric($id)) {
            return null;
        }

        $targetId = (int) $id;

        return static::allFromConfig()->first(fn (self $c) => (int) $c->id === $targetId);
    }

    /**
     * Find a static church by slug or alias (including Church_michael slugs).
     */
    public static function findBySlugOrAlias(?string $term): ?self
    {
        if (empty($term)) {
            return null;
        }

        $slug = Str::slug(trim($term));
        $parishes = config('churches.parishes', []);

        foreach ($parishes as $row) {
            if (Str::slug($row['slug']) === $slug || Str::slug($row['name']) === $slug) {
                return static::findConfig($row['id']);
            }
            foreach ($row['aliases'] ?? [] as $alias) {
                if (Str::slug($alias) === $slug) {
                    return static::findConfig($row['id']);
                }
            }
        }

        return null;
    }

    /**
     * Find a static church by its registration link token.
     */
    public static function findByLinkToken(?string $token): ?self
    {
        if (empty($token)) {
            return null;
        }

        return static::allFromConfig()->first(
            fn (self $c) => is_string($c->link_token) && hash_equals($c->link_token, $token)
        );
    }

    public function users()
    {
        return $this->hasMany(User::class, 'churches_id');
    }

    public function children()
    {
        return $this->hasMany(Child::class, 'churches_id');
    }

    public function practiceConfiguration()
    {
        return $this->hasOne(PracticeConfiguration::class, 'churches_id');
    }

    public static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = Str::uuid()->toString();
            }
            if (empty($model->slug)) {
                $model->slug = Str::slug($model->name);
            }
        });
    }

    public function transformAudit(array $data): array
    {
        $user = null;
        if ($this->created_user_id ?? null) {
            $user = User::find($this->created_user_id);
        }
        if ($this->updated_user_id ?? null) {
            $user = User::find($this->updated_user_id);
        }
        if ($this->deleted_user_id ?? null) {
            $user = User::find($this->deleted_user_id);
        }
        if ($user ?? null) {
            Arr::set($data, 'user_type', User::class);
            Arr::set($data, 'user_id', $user->id);
        }

        return $data;
    }

    /**
     * Resolve a Church model instance from arbitrary candidates (ID, parish name, church name, school, etc.).
     */
    public static function resolveChurch(mixed ...$candidates): ?self
    {
        $churches = static::allFromConfig();

        foreach (Arr::flatten($candidates) as $term) {
            if (empty($term)) {
                continue;
            }

            if (is_numeric($term)) {
                $church = static::findConfig((int) $term);
                if ($church) {
                    return $church;
                }
            }

            if (! is_string($term)) {
                continue;
            }

            $term = trim($term);
            if ($term === '') {
                continue;
            }

            $termClean = trim(preg_replace('/[-_]/', ' ', $term));

            // 1. Exact match on name, slug, or alias
            $church = $churches->first(fn (self $c) => strcasecmp($c->name, $term) === 0 || strcasecmp($c->name, $termClean) === 0)
                ?? static::findBySlugOrAlias($term);

            if ($church) {
                return $church;
            }

            // 2. Keyword match
            $words = preg_split('/[\s\',]+/', strtolower($termClean));
            $stopWords = ['parish', 'school', 'church', 'saint', 'and', 'the', 'national', 'st'];
            $keywords = array_filter($words, fn ($w) => strlen($w) >= 4 && ! in_array($w, $stopWords));
            foreach ($keywords as $kw) {
                $church = $churches->first(fn (self $c) => str_contains(strtolower($c->name), $kw));
                if ($church) {
                    return $church;
                }
            }
        }

        // 3. Known school / sub-building to parish mapping
        $schoolMap = [
            'st mary' => 1, 'gerard' => 1, 'machanogue' => 1, 'curtlestown' => 1, 'enniskerry' => 1,
            'peters' => 2, 'peter' => 2, 'ravenswell' => 2,
            'fergal' => 3, 'bray school project' => 3,
            'cronan' => 4, 'redeemer' => 4, 'andrews' => 4, 'new court' => 4,
        ];
        foreach (Arr::flatten($candidates) as $term) {
            if (! is_string($term)) {
                continue;
            }
            $lower = strtolower($term);
            foreach ($schoolMap as $pattern => $churchId) {
                if (str_contains($lower, $pattern)) {
                    $church = static::findConfig($churchId);
                    if ($church) {
                        return $church;
                    }
                }
            }
        }

        // 4. Safe fallback to default active church
        return static::activeFromConfig()->first() ?? $churches->first();
    }
}
