<?php

namespace App\Models\User;

use App\Helpers\Common;
use App\Models\System\Church;
use App\Models\System\MenuAction;
use App\Models\System\MenuPage;
use App\Traits\GodModelTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Auditable;

class User extends Authenticatable implements Auditable
{
    use GodModelTrait, HasFactory, \OwenIt\Auditing\Auditable, SoftDeletes;

    protected $table = 'users_list';

    protected $appends = ['church_id'];

    public function getChurchIdAttribute()
    {
        return $this->churches_id;
    }

    public static $fields = [
        'users_list.id', 'users_list.uuid', 'users_list.username',
        'users_list.display_name', 'users_list.email', 'users_list.role_id',
        'users_list.type_id', 'users_list.status', 'users_list.churches_id',
        'users_list.created_at',
    ];

    public static $search_fields = [
        'username' => 'users_list.username',
        'display_name' => 'users_list.display_name',
        'email' => 'users_list.email',
    ];

    public static $orderable_columns = [
        'id', 'uuid', 'username', 'display_name', 'email', 'status', 'created_at',
    ];

    public static function index(object $request)
    {
        $response = null;
        try {
            $qry = static::select(self::$fields)->with('role');
            $user = method_exists($request, 'user') ? $request->user() : ($request->user ?? null);
            if ($user && ! $user->isSuperUser() && $user->churches_id) {
                $qry->where('users_list.churches_id', $user->churches_id);
            }
            $qry = Common::searchIndex($qry, $request, self::$search_fields);
            $qry = Common::orderIndex($request, $qry, self::$orderable_columns);
            $response = Common::paginateWithDefaults($qry, $request);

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

            if ($id) {
                $response = static::select(self::$fields)
                    ->with('role', 'type')
                    ->where('users_list.id', '=', $id)
                    ->first();
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function formData(object $request)
    {
        $response = null;
        try {
            $id = is_object($request)
                ? ($request->id ?? (method_exists($request, 'input') ? $request->input('id') : null))
                : ($request['id'] ?? null);

            $record = $id ? static::first($request) : null;

            $rolesQuery = Role::where('active_status', true)->select('id', 'name', 'super_user_role');
            $authUser = method_exists($request, 'user') ? $request->user() : null;
            if ($authUser && ! $authUser->isSuperUser()) {
                $rolesQuery->where('name', '!=', 'Super User');
            }

            $response = [
                'data' => $record,
                'roles' => $rolesQuery->orderBy('name')->get(),
                'types' => Type::where('name', 'Administrator')->select('id', 'name')->get(),
                'statuses' => ['active', 'inactive'],
            ];

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function store($request)
    {
        $response = null;
        try {
            $user = $request->user();
            if ($user && ! $user->isAdminOrSuperUser() && ! $user->hasMenuAccess('menu_pages_user_login_setting', 'save')) {
                return null;
            }

            $targetRole = Role::where('active_status', true)->find($request->role_id);
            if (! $targetRole) {
                return null;
            }
            if ($user && ! $user->isSuperUser() && $targetRole->isProtectedSystemRole()) {
                return null;
            }

            // Enforce Administrator user type
            $adminType = Type::where('name', 'Administrator')->first();
            $targetTypeId = $request->type_id
                ? (Type::where('id', $request->type_id)->where('name', 'Administrator')->value('id') ?? $adminType?->id)
                : $adminType?->id;

            DB::beginTransaction();

            try {
                if ($request->id ?? null) {
                    $targetUser = static::find($request->id);
                    if (! $targetUser) {
                        return null;
                    }
                    if ($user && ! $user->isSuperUser() && $targetUser->churches_id !== $user->churches_id) {
                        return null;
                    }
                    $targetUser->updated_at = now()->format('Y-m-d H:i:s');
                    $targetUser->updated_user_id = $user?->id;
                } else {
                    $targetUser = new static;
                    $targetUser->created_user_id = $user?->id;
                }

                $targetUser->uuid = $request->uuid ?? ($targetUser->uuid ?: Str::uuid()->toString());
                $targetUser->username = $request->username ?? $targetUser->username;
                $targetUser->display_name = $request->display_name ?? $targetUser->display_name;
                $targetUser->email = $request->email ?? $targetUser->email;
                $targetUser->role_id = $targetRole->id;
                $targetUser->type_id = $targetTypeId;
                $targetUser->status = $request->status ?? $targetUser->status;
                if ($request->has('mobile')) {
                    $targetUser->mobile = $request->mobile;
                }
                if ($user && ! $user->isSuperUser()) {
                    $targetUser->churches_id = $user->churches_id;
                } elseif ($request->has('churches_id') || $request->has('church_id')) {
                    $targetUser->churches_id = $request->churches_id ?? $request->church_id;
                }

                if ($request->password ?? null) {
                    $targetUser->rotatePassword($request->password);
                } else {
                    $targetUser->save();
                }

                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                throw $e;
            }

            $response = static::first($targetUser);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function deleteRecord($request)
    {
        $response = null;
        try {
            $user = $request->user();
            if ($user && ! $user->isAdminOrSuperUser()) {
                return null;
            }

            $targetUser = static::find($request->id);
            if (! $targetUser || ($user && $targetUser->id === $user->id)) {
                return null;
            }

            if ($user && ! $user->isSuperUser() && $targetUser->churches_id !== $user->churches_id) {
                return null;
            }

            $targetUser->deleted_user_id = $user?->id;
            $targetUser->save();
            $response = $targetUser->delete();

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function toggleStatus($request)
    {
        $response = null;
        try {
            $user = $request->user();
            if ($user && ! $user->isAdminOrSuperUser()) {
                return null;
            }

            $targetUser = static::find($request->id);
            if (! $targetUser || ($user && $targetUser->id === $user->id)) {
                return null;
            }

            if ($user && ! $user->isSuperUser() && $targetUser->churches_id !== $user->churches_id) {
                return null;
            }

            $targetUser->status = $targetUser->status === 'active' ? 'inactive' : 'active';
            $targetUser->save();
            $response = static::first($targetUser);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    public static function changePassword($request)
    {
        $response = null;
        try {
            $user = $request->user();
            if ($user && ! $user->isAdminOrSuperUser()) {
                return null;
            }

            $targetUser = static::find($request->id);
            if (! $targetUser) {
                return null;
            }

            if ($user && ! $user->isSuperUser() && $targetUser->churches_id !== $user->churches_id) {
                return null;
            }

            $targetUser->rotatePassword($request->password);
            $response = static::first($targetUser);

            return $response;
        } catch (\Throwable $e) {
            Log::error($e);

            return $response;
        }
    }

    protected $fillable = [
        'uuid', 'username', 'display_name', 'email', 'password', 'password_changed_at',
        'role_id', 'type_id', 'status', 'churches_id',
        'mobile',
        'created_user_id', 'updated_user_id', 'deleted_user_id',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'password_changed_at' => 'datetime',
    ];

    protected $auditExclude = ['password', 'remember_token'];

    /**
     * Update password and stamp rotation time so pre-existing JWTs are invalidated.
     */
    public function rotatePassword(string $plainPassword): void
    {
        $this->password = Hash::make($plainPassword);
        if (Schema::connection($this->getConnectionName())->hasColumn($this->getTable(), 'password_changed_at')) {
            $this->password_changed_at = now();
        }
        $this->save();
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function type()
    {
        return $this->belongsTo(Type::class);
    }

    public function getChurchAttribute(): ?Church
    {
        return Church::findConfig($this->churches_id);
    }

    /**
     * Get all churches this user has access to.
     * Super users: all churches. Others: just their church.
     */
    public function accessibleChurches()
    {
        $roleName = str_replace(' ', '_', strtolower($this->role->name ?? ''));

        if ($roleName === 'super_user' || ! $this->churches_id) {
            return Church::activeFromConfig();
        }

        return Church::activeFromConfig()
            ->filter(fn (Church $c) => (int) $c->id === (int) $this->churches_id)
            ->values();
    }

    /**
     * Check if the user is a super user (full system access).
     */
    public function isSuperUser(): bool
    {
        return str_replace(' ', '_', strtolower($this->role->name ?? '')) === 'super_user';
    }

    /**
     * Check if the user is a parish administrator.
     */
    public function isAdmin(): bool
    {
        $roleName = str_replace(' ', '_', strtolower($this->role->name ?? ''));

        return in_array($roleName, ['administrator', 'admin'], true);
    }

    /**
     * Check if the user is an admin or a super user.
     */
    public function isAdminOrSuperUser(): bool
    {
        $roleName = str_replace(' ', '_', strtolower($this->role->name ?? ''));

        return in_array($roleName, ['super_user', 'administrator', 'admin'], true);
    }

    /**
     * Check if the user's role has "All Menu Access" (super_user_role = true or Super User).
     */
    public function hasAllMenuAccess(): bool
    {
        return $this->isSuperUser() || (bool) ($this->role?->super_user_role ?? false);
    }

    /**
     * Check whether the user has access to a menu page (and optional action key).
     */
    public function hasMenuAccess(string $refKey, ?string $actionKey = null): bool
    {
        if ($this->hasAllMenuAccess()) {
            return true;
        }

        $role = $this->role;
        if (! $role || ! ($role->active_status ?? true)) {
            return false;
        }

        $page = MenuPage::where('ref_key', $refKey)
            ->where('active_status', true)
            ->first();

        if (! $page) {
            return false;
        }

        $allowed = $role->user_access_menu_pages;
        if (! is_array($allowed)) {
            return false;
        }

        $pageKey = array_key_exists((string) $page->id, $allowed)
            ? (string) $page->id
            : (array_key_exists($page->id, $allowed) ? $page->id : null);

        if ($pageKey === null) {
            return false;
        }

        if ($actionKey === null || $actionKey === '') {
            return true;
        }

        $action = MenuAction::where('menu_page_id', $page->id)
            ->where('action_key', $actionKey)
            ->where('active_status', true)
            ->first();

        if (! $action) {
            return false;
        }

        $allowedActionIds = array_map('strval', (array) $allowed[$pageKey]);

        return in_array((string) $action->id, $allowedActionIds, true);
    }

    /**
     * Resolve all allowed menu pages and actions for this user (userBasedMenuPagesShow equivalent).
     */
    public function getAllowedMenus(): array
    {
        $isAllAccess = $this->hasAllMenuAccess();
        $role = $this->role;
        $allowed = is_array($role?->user_access_menu_pages) ? $role->user_access_menu_pages : [];

        if (! $isAllAccess && (! $role || ! ($role->active_status ?? true))) {
            return [];
        }

        $pages = MenuPage::with('actions')
            ->where('active_status', true)
            ->orderBy('level')
            ->orderBy('display_order')
            ->get();

        $result = [];
        foreach ($pages as $page) {
            $pageKey = array_key_exists((string) $page->id, $allowed)
                ? (string) $page->id
                : (array_key_exists($page->id, $allowed) ? $page->id : null);

            if (! $isAllAccess && $pageKey === null) {
                continue;
            }

            $allowedActionIds = $pageKey !== null
                ? array_map('strval', (array) $allowed[$pageKey])
                : [];

            $actionsOut = [];
            foreach ($page->actions as $action) {
                if ($isAllAccess || in_array((string) $action->id, $allowedActionIds, true)) {
                    $actionsOut[$action->action_key] = [
                        'name' => $action->name,
                        'show' => 1,
                    ];
                }
            }

            $result[$page->ref_key] = [
                'name' => $page->name,
                'show' => 1,
                'actions' => $actionsOut,
            ];
        }

        return $result;
    }

    public static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = Str::uuid()->toString();
            }
        });
    }
}
