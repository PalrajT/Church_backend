<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\System\Church;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class ChurchController extends Controller
{
    public function formData(Request $request)
    {
        try {
            $user = $request->user();
            $id = $request->input('id');
            $church = $id ? Church::findConfig($id) : null;

            if ($church && ! $user->isSuperUser() && $user->churches_id && (int) $user->churches_id !== (int) $church->id) {
                return ApiResponse::send(403, null, 'Unauthorized.', true);
            }

            return ApiResponse::send(200, [
                'data' => $church,
                'statuses' => ['active', 'inactive'],
                'churches' => Church::allFromConfig()->map(fn (Church $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'slug' => $c->slug,
                    'status' => $c->status,
                ])->values(),
            ], 'Form data retrieved successfully.');
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    public function index(Request $request)
    {
        try {
            if ($error = $this->validateIndexRequest($request)) {
                return $error;
            }

            $user = $request->user();
            $churches = Church::allFromConfig();

            if (! $user->isSuperUser() && $user->churches_id) {
                $churches = $churches->filter(fn (Church $c) => (int) $c->id === (int) $user->churches_id);
            }

            if ($search = $request->input('search.text')) {
                $field = $request->input('search.field', 'name');
                $needle = strtolower((string) $search);
                $churches = $churches->filter(function (Church $c) use ($field, $needle) {
                    if ($field === 'contact_email') {
                        return str_contains(strtolower((string) $c->contact_email), $needle);
                    }
                    if ($field === 'contact_phone') {
                        return str_contains(strtolower((string) $c->contact_phone), $needle);
                    }

                    return str_contains(strtolower((string) $c->name), $needle)
                        || str_contains(strtolower((string) $c->slug), $needle);
                });
            }

            $allowedSorts = ['id', 'name', 'slug', 'status', 'contact_email', 'contact_phone'];
            $sortBy = $request->input('sort.field', 'id');
            $sortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'id';
            $desc = strtolower((string) $request->input('sort.order', 'desc')) !== 'asc';
            $churches = $desc ? $churches->sortByDesc($sortBy)->values() : $churches->sortBy($sortBy)->values();

            $perPage = max(1, min(100, (int) $request->input('per_page', $request->input('limit', 15))));
            $page = max(1, (int) $request->input('page', 1));
            $total = $churches->count();
            $items = $churches->forPage($page, $perPage)->values();

            $paginator = new LengthAwarePaginator(
                $items,
                $total,
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );

            return ApiResponse::send(200, $paginator, 'Churches retrieved successfully.');
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    public function show(Request $request)
    {
        try {
            $user = $request->user();
            $church = Church::findConfig($request->id);

            if (! $church) {
                return ApiResponse::send(203, null, 'Church not found.', true);
            }

            if (! $user->isSuperUser() && $user->churches_id && (int) $user->churches_id !== (int) $church->id) {
                return ApiResponse::send(403, null, 'Unauthorized.', true);
            }

            return ApiResponse::send(200, $church, 'Church retrieved successfully.');
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    public function store(Request $request)
    {
        return ApiResponse::send(203, null, 'Churches are statically configured in backend config.', true);
    }

    public function update(Request $request)
    {
        return ApiResponse::send(203, null, 'Churches are statically configured in backend config.', true);
    }

    public function delete(Request $request)
    {
        return ApiResponse::send(203, null, 'Churches are statically configured in backend config.', true);
    }
}
