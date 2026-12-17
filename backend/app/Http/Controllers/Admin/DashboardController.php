<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Child\Child;
use App\Models\Settings\ApplicationStatusMaster;
use App\Models\System\Audit;
use App\Models\User\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DashboardController extends Controller
{
    public function stats(Request $request)
    {
        try {
            $user = $request->user();
            $isSuperUser = $user && $user->isSuperUser();
            $scopedChurchId = $isSuperUser ? null : ($user?->churches_id ?: $request->attributes->get('churches_id'));

            $computeStats = function () use ($request, $isSuperUser, $scopedChurchId) {
                // Single GROUP BY status query replaces separate Child::count() + statusCounts
                $statusCounts = Child::where('is_archived', false)
                    ->selectRaw('status, COUNT(*) as count')
                    ->groupBy('status')
                    ->pluck('count', 'status')
                    ->toArray();

                $totalChildren = array_sum(array_map('intval', $statusCounts));

                $applicationStatusCounts = Child::where('is_archived', false)
                    ->selectRaw('application_status_id, COUNT(*) as count')
                    ->whereNotNull('application_status_id')
                    ->groupBy('application_status_id')
                    ->pluck('count', 'application_status_id')
                    ->toArray();

                // Sacrament type distribution (subquery ensures MySQL ONLY_FULL_GROUP_BY compatibility)
                $subQuery = Child::where('is_archived', false)
                    ->selectRaw("COALESCE(NULLIF(sacrament_type, ''), JSON_UNQUOTE(JSON_EXTRACT(child_data, '$.sacrament_type'))) as sacrament");

                $sacramentCounts = DB::table($subQuery, 'sub')
                    ->selectRaw('sacrament, COUNT(*) as count')
                    ->whereNotNull('sacrament')
                    ->where('sacrament', '!=', '')
                    ->where('sacrament', '!=', 'null')
                    ->groupBy('sacrament')
                    ->pluck('count', 'sacrament')
                    ->toArray();

                return [
                    'totalChildren' => $totalChildren,
                    'totalUsers' => $isSuperUser
                        ? User::count()
                        : ($scopedChurchId ? User::where('churches_id', $scopedChurchId)->count() : 0),
                    'statusCounts' => [
                        'not_sent' => $statusCounts['NOT_SENT'] ?? 0,
                        'sent' => $statusCounts['SENT'] ?? ($statusCounts['RESENT'] ?? 0),
                        'completed' => $statusCounts['COMPLETED'] ?? 0,
                        'approved' => $statusCounts['APPROVED'] ?? 0,
                        'rejected' => $statusCounts['REJECTED'] ?? 0,
                    ],
                    'applicationStatuses' => ApplicationStatusMaster::dropdown(),
                    'applicationStatusCounts' => (object) $applicationStatusCounts,
                    'sacramentCounts' => (object) $sacramentCounts,
                    // ponytail: keep legacy keys for backward compat
                    'pendingChildren' => ($statusCounts['NOT_SENT'] ?? 0) + ($statusCounts['SENT'] ?? 0) + ($statusCounts['RESENT'] ?? 0),
                    'approvedChildren' => $statusCounts['APPROVED'] ?? 0,
                    'recentActivity' => Audit::scopeToTenant(Audit::with('user'), $request)
                        ->orderBy('id', 'desc')
                        ->limit(10)
                        ->get()
                        ->map(function ($audit) {
                            return [
                                'id' => $audit->id,
                                'auditable_type' => class_basename($audit->auditable_type ?? ''),
                                'auditable_id' => $audit->auditable_id,
                                'event' => $audit->event,
                                'old_values' => $audit->old_values,
                                'new_values' => $audit->new_values,
                                'user_id' => $audit->user_id,
                                'user_name' => $audit->user->display_name ?? 'System',
                                'created_at' => $audit->created_at,
                            ];
                        }),
                ];
            };

            $cacheKey = 'dashboard_stats:'.($isSuperUser ? 'all' : ($scopedChurchId ?? 'none'));
            $response = app()->environment('testing')
                ? $computeStats()
                : Cache::remember($cacheKey, 60, $computeStats);

            return ApiResponse::send(200, $response, 'Dashboard stats retrieved successfully.');
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }
}
