<?php

namespace App\Models\Settings;

use App\Helpers\Common;
use App\Models\User\User;
use App\Traits\BelongsToChurch;
use App\Traits\GodModelTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use OwenIt\Auditing\Contracts\Auditable;

class PracticeConfiguration extends Model implements Auditable
{
    use BelongsToChurch, GodModelTrait, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected $fillable = [
        'color', 'logo', 'logo_name', 'copyright_name', 'contact_no',
        'mail_from_name', 'mail_from_email',
        'created_user_id', 'updated_user_id', 'deleted_user_id',
    ];

    public static $fields = [
        'practice_configurations.id',
        'practice_configurations.color',
        'practice_configurations.logo',
        'practice_configurations.logo_name',
        'practice_configurations.copyright_name',
        'practice_configurations.contact_no',
        'practice_configurations.mail_from_name',
        'practice_configurations.mail_from_email',
        'practice_configurations.created_at',
    ];

    public static $search_fields = [
        'copyright_name' => 'practice_configurations.copyright_name',
    ];

    public static $orderable_columns = [
        'id', 'color', 'copyright_name', 'contact_no', 'created_at',
    ];

    public function configurations()
    {
        return $this->hasMany(Configuration::class, 'parent_id')->withoutGlobalScope('church');
    }

    public static function index(object $request)
    {
        $response = null;
        try {
            $qry = static::select(self::$fields)->with('configurations');
            $response = $qry->first();
            if (! $response) {
                $response = new PracticeConfiguration;
                $response->color = '';
                $response->logo = '';
                $response->logo_name = '';
                $response->copyright_name = '';
                $response->contact_no = '';
                $response->mail_from_name = '';
                $response->mail_from_email = '';
                $response->churches_id = $request->attributes?->get('churches_id') ?? $request->user()?->churches_id ?? null;
                $response->created_user_id = $request->user?->id ?? null;
                $response->save();

                Configuration::withoutGlobalScope('church')
                    ->when(
                        $response->churches_id,
                        fn ($q) => $q->where('churches_id', $response->churches_id),
                        fn ($q) => $q->whereNull('churches_id')
                    )
                    ->whereNull('parent_id')
                    ->update(['parent_id' => $response->id]);

                $response->load('configurations');
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function first(object $request)
    {
        $response = null;
        try {
            $id = ($request instanceof \Illuminate\Database\Eloquent\Model)
                ? $request->id
                : ($request->id ?? null);

            $qry = PracticeConfiguration::select(self::$fields)->with('configurations');
            if ($id) {
                $qry->where('practice_configurations.id', '=', $id);
            }

            return $qry->first();
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function store($request)
    {
        $response = null;
        try {
            DB::beginTransaction();

            $churchId = $request->attributes?->get('churches_id') ?? $request->user()?->churches_id ?? null;
            $model = $churchId
                ? PracticeConfiguration::where('churches_id', $churchId)->first()
                : PracticeConfiguration::query()->first();
            if ($model) {
                $model->updated_at = now()->format('Y-m-d H:i:s');
                $model->updated_user_id = $request->user?->id ?? null;
            } else {
                $model = new PracticeConfiguration;
                $model->churches_id = $churchId;
                $model->created_user_id = $request->user?->id ?? null;
            }

            foreach ($model->getFillable() as $field) {
                if (in_array($field, ['created_user_id', 'updated_user_id', 'deleted_user_id', 'created_at', 'updated_at', 'deleted_at'], true)) {
                    continue;
                }
                if ($field === 'logo') {
                    if ($request instanceof \Illuminate\Http\Request && $request->boolean('remove_logo')) {
                        self::deleteStoredLogo($model->logo);
                        $model->logo = null;
                        $model->logo_name = null;
                    }
                    continue;
                }
                if ($field === 'logo_name') {
                    continue;
                }
                if (($request instanceof \Illuminate\Http\Request && $request->has($field)) || property_exists($request, $field) || isset($request->{$field})) {
                    $model->{$field} = $request->{$field};
                } elseif ($field === 'color' && (($request instanceof \Illuminate\Http\Request && $request->has('colour')) || property_exists($request, 'colour') || isset($request->colour))) {
                    $model->color = $request->colour;
                }
            }

            if ($request instanceof \Illuminate\Http\Request && $request->hasFile('logo')) {
                self::deleteStoredLogo($model->logo);
                $file = $request->file('logo');
                $folder = $model->churches_id ?? $churchId ?? 'default';
                $path = $file->store("logos/{$folder}", 'public');
                $model->logo = '/storage/'.$path;
                $model->logo_name = $file->getClientOriginalName();
            }

            $model->save();

            if (isset($request->configurations) && is_array($request->configurations)) {
                foreach ($request->configurations as $config) {
                    $configId = is_array($config) ? ($config['id'] ?? null) : ($config->id ?? null);
                    $configType = is_array($config) ? ($config['type'] ?? null) : ($config->type ?? null);
                    $configPercentageAmount = is_array($config) ? ($config['percentage_amount'] ?? null) : ($config->percentage_amount ?? null);
                    $configValue = is_array($config) ? ($config['value'] ?? null) : ($config->value ?? null);

                    if (! $configType || trim($configType) === '') {
                        continue;
                    }

                    if ($configId) {
                        $existing = Configuration::find($configId);
                        if ($existing) {
                            $existing->type = $configType;
                            $existing->percentage_amount = $configPercentageAmount ?: 'percentage';
                            $existing->value = $configValue !== null && $configValue !== '' ? $configValue : 0;
                            $existing->parent_id = $model->id;
                            $existing->updated_at = now()->format('Y-m-d H:i:s');
                            $existing->updated_user_id = $request->user?->id ?? null;
                            $existing->save();
                        }
                    } else {
                        $newConfig = new Configuration;
                        $newConfig->type = $configType;
                        $newConfig->percentage_amount = $configPercentageAmount ?: 'percentage';
                        $newConfig->value = $configValue !== null && $configValue !== '' ? $configValue : 0;
                        $newConfig->parent_id = $model->id;
                        $newConfig->churches_id = $model->churches_id ?? null;
                        $newConfig->created_user_id = $request->user?->id ?? null;
                        $newConfig->save();
                    }
                }
            }

            DB::commit();

            return self::first($model);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error($e);

            return $response;
        }
    }

    private static function deleteStoredLogo(?string $logoUrl): void
    {
        if (! $logoUrl) {
            return;
        }
        $oldPath = ltrim(preg_replace('#^/storage/#', '', (string) parse_url($logoUrl, PHP_URL_PATH)), '/');
        if ($oldPath !== '') {
            Storage::disk('public')->delete($oldPath);
        }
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
}
