<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\User\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            if ($user && ! $user->isAdminOrSuperUser() && ! $user->hasMenuAccess('menu_pages_user_login_setting', 'view')) {
                return ApiResponse::send(403, null, 'Unauthorized. Admin access required.', true);
            }

            $validator = Common::validator($request, [
                'page' => ['integer', 'nullable'],
                'limit' => ['integer', 'nullable'],
                'sort' => ['array', 'nullable'],
                'search' => ['array', 'nullable'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = User::index($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Users retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve users.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function formData(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'id' => ['integer', 'nullable'],
            ]);
            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = User::formData($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Form data retrieved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to retrieve form data.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function store(Request $request)
    {
        try {
            $user = $request->user();
            if ($user && ! $user->isAdminOrSuperUser() && ! $user->hasMenuAccess('menu_pages_user_login_setting', 'save')) {
                return ApiResponse::send(403, null, 'Unauthorized. Admin access required.', true);
            }

            $validator = Common::validator($request, [
                'username' => ['required', 'string'],
                'email' => ['required', 'email'],
                'role_id' => [
                    'required',
                    'integer',
                    Rule::exists('users_roles', 'id')->where(function ($query) {
                        $query->where('active_status', true);
                    }),
                ],
                'type_id' => [
                    'nullable',
                    'integer',
                    Rule::exists('users_types', 'id')->where(function ($query) {
                        $query->where('name', 'Administrator');
                    }),
                ],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = User::store($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'User saved successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to save user.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function changePassword(Request $request)
    {
        try {
            $user = $request->user();
            if ($user && ! $user->isAdminOrSuperUser() && ! $user->hasMenuAccess('menu_pages_user_login_setting', 'change_password')) {
                return ApiResponse::send(403, null, 'Unauthorized. Admin access required.', true);
            }

            $validator = Common::validator($request, [
                'id' => ['required', 'integer'],
                'password' => ['required', 'string', 'min:6'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = User::changePassword($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'Password changed successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to change password.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function toggleStatus(Request $request)
    {
        try {
            $user = $request->user();
            if ($user && ! $user->isAdminOrSuperUser() && ! $user->hasMenuAccess('menu_pages_user_login_setting', 'edit')) {
                return ApiResponse::send(403, null, 'Unauthorized. Admin access required.', true);
            }

            $validator = Common::validator($request, [
                'id' => ['required', 'integer'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = User::toggleStatus($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'User status updated successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to update user status.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }

    public function delete(Request $request)
    {
        try {
            $user = $request->user();
            if ($user && ! $user->isAdminOrSuperUser() && ! $user->hasMenuAccess('menu_pages_user_login_setting', 'delete')) {
                return ApiResponse::send(403, null, 'Unauthorized. Admin access required.', true);
            }

            $validator = Common::validator($request, [
                'id' => ['required', 'integer'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = User::deleteRecord($request);
            if ($response) {
                return ApiResponse::send(200, $response, 'User deleted successfully.');
            }

            return ApiResponse::send(203, null, 'Failed to delete user.');
        } catch (\Throwable $e) {
            Log::info($e);

            return ApiResponse::send(500);
        }
    }
}
