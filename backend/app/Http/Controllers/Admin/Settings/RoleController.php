<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\System\MenuPage;
use App\Models\User\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    private function canAccessRoles($user, ?string $actionKey = null): bool
    {
        if (! $user) {
            return false;
        }

        return $user->isAdminOrSuperUser() || $user->hasMenuAccess('menu_pages_user_roles_setting', $actionKey);
    }

    public function index(Request $request)
    {
        try {
            $user = $request->user();
            if (! $this->canAccessRoles($user, 'view')) {
                return ApiResponse::send(403, null, 'Unauthorized. Role management access required.', true);
            }

            $validator = Common::validator($request, [
                'page' => ['integer', 'nullable'],
                'limit' => ['integer', 'nullable'],
                'search' => ['string', 'nullable'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $page = max(1, (int) ($request->page ?? 1));
            $limit = max(1, min(100, (int) ($request->limit ?? 25)));
            $search = trim((string) ($request->search ?? ''));

            $query = Role::query()->where('name', '!=', 'Super User');
            if ($search !== '') {
                $query->where('name', 'like', '%'.$search.'%');
            }

            $total = $query->count();
            $rows = $query->orderBy('name')
                ->offset(($page - 1) * $limit)
                ->limit($limit)
                ->get(['id', 'name', 'description', 'super_user_role', 'active_status', 'created_at', 'updated_at']);

            return ApiResponse::send(200, [
                'data' => $rows,
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
            ], 'Roles retrieved successfully.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function formData(Request $request)
    {
        try {
            $user = $request->user();
            if (! $this->canAccessRoles($user, 'view')) {
                return ApiResponse::send(403, null, 'Unauthorized. Role management access required.', true);
            }

            $validator = Common::validator($request, [
                'id' => ['integer', 'nullable'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $record = $request->id
                ? Role::where('name', '!=', 'Super User')->find($request->id)
                : null;

            $pages = MenuPage::with('actions')
                ->where('active_status', true)
                ->orderBy('level')
                ->orderBy('display_order')
                ->get();

            $menuTree = $this->buildMenuTree($pages);

            return ApiResponse::send(200, [
                'data' => $record,
                'menu_tree' => $menuTree,
            ], 'Role form data retrieved successfully.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function store(Request $request)
    {
        try {
            $user = $request->user();
            if (! $this->canAccessRoles($user, 'save')) {
                return ApiResponse::send(403, null, 'Unauthorized. Role management access required.', true);
            }

            $id = $request->id ? (int) $request->id : null;

            $validator = Common::validator($request, [
                'id' => ['integer', 'nullable'],
                'name' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('users_roles', 'name')->ignore($id),
                ],
                'description' => ['nullable', 'string', 'max:255'],
                'super_user_role' => ['nullable', 'boolean'],
                'active_status' => ['nullable', 'boolean'],
                'user_access_menu_pages' => ['nullable', 'array'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            if ($id) {
                $role = Role::find($id);
                if (! $role) {
                    return ApiResponse::send(203, null, 'Role not found.');
                }
                if ($role->isProtectedSystemRole()) {
                    return ApiResponse::send(403, null, 'Protected system role cannot be modified.', true);
                }
                $role->updated_user_id = $user?->id;
            } else {
                if (str_replace(' ', '_', strtolower(trim($request->name))) === 'super_user') {
                    return ApiResponse::send(403, null, 'Cannot create protected system role.', true);
                }
                $role = new Role;
                $role->created_user_id = $user?->id;
            }

            $isAllAccess = (bool) ($request->super_user_role ?? false);
            $menuPages = $isAllAccess ? null : ($request->user_access_menu_pages ?? []);

            $role->name = trim($request->name);
            $role->description = $request->description;
            $role->super_user_role = $isAllAccess;
            $role->user_access_menu_pages = $menuPages;
            $role->active_status = $request->has('active_status') ? (bool) $request->active_status : true;
            $role->save();

            return ApiResponse::send(200, $role, 'Role saved successfully.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function toggleStatus(Request $request)
    {
        try {
            $user = $request->user();
            if (! $this->canAccessRoles($user, 'edit')) {
                return ApiResponse::send(403, null, 'Unauthorized. Role management access required.', true);
            }

            $validator = Common::validator($request, [
                'id' => ['required', 'integer'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $role = Role::find($request->id);
            if (! $role) {
                return ApiResponse::send(203, null, 'Role not found.');
            }
            if ($role->isProtectedSystemRole()) {
                return ApiResponse::send(403, null, 'Protected system role cannot be modified.', true);
            }

            $role->active_status = ! $role->active_status;
            $role->updated_user_id = $user?->id;
            $role->save();

            return ApiResponse::send(200, $role, 'Role status updated successfully.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function delete(Request $request)
    {
        try {
            $user = $request->user();
            if (! $this->canAccessRoles($user, 'delete')) {
                return ApiResponse::send(403, null, 'Unauthorized. Role management access required.', true);
            }

            $validator = Common::validator($request, [
                'id' => ['required', 'integer'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $role = Role::find($request->id);
            if (! $role) {
                return ApiResponse::send(203, null, 'Role not found.');
            }
            if ($role->isProtectedSystemRole()) {
                return ApiResponse::send(403, null, 'Protected system role cannot be deleted.', true);
            }

            if ($role->users()->exists()) {
                return ApiResponse::send(203, null, 'Cannot delete role assigned to existing users.');
            }

            $role->deleted_user_id = $user?->id;
            $role->save();
            $role->delete();

            return ApiResponse::send(200, null, 'Role deleted successfully.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    private function buildMenuTree($pages, ?int $parentId = null): array
    {
        $branch = [];
        foreach ($pages as $page) {
            if ((int) ($page->parent_id ?? 0) !== (int) ($parentId ?? 0)) {
                continue;
            }
            $branch[] = [
                'id' => $page->id,
                'name' => $page->name,
                'ref_key' => $page->ref_key,
                'level' => $page->level,
                'actions' => $page->actions->map(fn ($a) => [
                    'id' => $a->id,
                    'name' => $a->name,
                    'action_key' => $a->action_key,
                ])->values()->all(),
                'children' => $this->buildMenuTree($pages, $page->id),
            ];
        }

        return $branch;
    }
}
