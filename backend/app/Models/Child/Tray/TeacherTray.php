<?php

namespace App\Models\Child\Tray;

use App\Helpers\Common;
use App\Jobs\Email\SendMailJob;
use App\Models\Teacher\TeacherEmailLog;
use App\Services\Email\EmailLogRouter;
use App\Models\Settings\SchoolList;
use App\Models\Settings\TeacherList;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TeacherTray extends Model
{
    protected $table = 'teacher_lists';

    /**
     * Infer sacrament type(s) for a teacher based on mappings, class, name or school.
     */
    public static function resolveSacramentType(?string $name, ?string $class, ?string $school, array $mappedSacraments = []): string
    {
        $list = self::resolveSacramentsList($name, $class, $school, $mappedSacraments);

        return implode(', ', $list);
    }

    /**
     * Resolve individual sacrament types as an array (FHC, Confirmation, etc.).
     */
    public static function resolveSacramentsList(?string $name, ?string $class, ?string $school, array $mappedSacraments = []): array
    {
        $sacraments = [];
        if (! empty($mappedSacraments)) {
            foreach (array_unique($mappedSacraments) as $s) {
                $sTrim = trim((string) $s);
                if (stripos($sTrim, 'communion') !== false || strcasecmp($sTrim, 'fhc') === 0) {
                    $sacraments[] = 'First Holy Communion';
                } elseif (stripos($sTrim, 'confirmation') !== false || strcasecmp($sTrim, 'conf') === 0 || strcasecmp($sTrim, 'conf.') === 0) {
                    $sacraments[] = 'Confirmation';
                } elseif (! empty($sTrim)) {
                    $sacraments[] = $sTrim;
                }
            }
        }

        if (empty($sacraments)) {
            $combined = strtolower(($name ?? '').' '.($class ?? '').' '.($school ?? ''));

            $hasFhc = str_contains($combined, '2nd')
                || str_contains($combined, 'communion')
                || str_contains($combined, 'aoife duignan')
                || str_contains($combined, 'b. sch project')
                || str_contains($combined, 'new court')
                || str_contains($combined, "st. andrew's");

            $hasConfirmation = str_contains($combined, '6th')
                || str_contains($combined, 'confirmation')
                || str_contains($combined, 'b. sch project')
                || str_contains($combined, 'new court')
                || str_contains($combined, "st. andrew's");

            if ($hasFhc) {
                $sacraments[] = 'First Holy Communion';
            }
            if ($hasConfirmation) {
                $sacraments[] = 'Confirmation';
            }
        }

        return array_values(array_unique($sacraments));
    }

    /**
     * Retrieve filter options for Teacher Tray (Sacrament types and Schools).
     */
    public static function formData($request): array
    {
        try {
            $sacraments = [
                'First Holy Communion',
                'Confirmation',
            ];

            // Fetch distinct schools from teacher_lists and school_lists
            $teacherSchools = TeacherList::whereNotNull('school')
                ->where('school', '!=', '')
                ->distinct()
                ->pluck('school')
                ->flatMap(function ($s) {
                    return array_map('trim', explode(',', $s));
                })
                ->filter()
                ->unique()
                ->values();

            $masterSchools = SchoolList::where('status', 'active')
                ->pluck('name')
                ->filter()
                ->unique()
                ->values();

            $allSchools = $teacherSchools->merge($masterSchools)->unique()->sort()->values()->all();

            $total = TeacherList::count();

            return [
                'sacraments' => $sacraments,
                'schools' => $allSchools,
                'total' => $total,
            ];
        } catch (\Throwable $e) {
            Log::error('TeacherTrayService::formData error', ['error' => $e->getMessage()]);

            return [
                'sacraments' => ['First Holy Communion', 'Confirmation'],
                'schools' => [],
                'total' => 0,
            ];
        }
    }

    /**
     * Retrieve paginated teacher records with Sacrament Type, Class, and School.
     */
    public static function index($request)
    {
        try {
            $qry = TeacherList::select([
                'teacher_lists.id',
                'teacher_lists.churches_id',
                'teacher_lists.title',
                'teacher_lists.name',
                'teacher_lists.class',
                'teacher_lists.school',
                'teacher_lists.email',
                'teacher_lists.status',
                'teacher_lists.sort_order',
                'teacher_lists.created_at',
            ]);

            // Filter by School
            $schoolFilter = trim((string) ($request->input('school') ?? ''));
            if ($schoolFilter !== '' && ! in_array(strtolower($schoolFilter), ['all', 'select school', 'all schools'], true)) {
                $escaped = addcslashes($schoolFilter, '%_\\');
                $qry->where('teacher_lists.school', 'LIKE', '%'.$escaped.'%');
            }

            // Search filter
            $search = $request->input('search');
            if (is_array($search) && ! empty($search['text'])) {
                $field = $search['field'] ?? 'name';
                $text = trim($search['text']);
                $escaped = addcslashes($text, '%_\\');

                if ($field === 'name' || $field === 'teacher_name') {
                    $qry->where(function ($q) use ($escaped) {
                        $q->where('teacher_lists.name', 'LIKE', '%'.$escaped.'%')
                            ->orWhereRaw("CONCAT(COALESCE(teacher_lists.title, ''), ' ', teacher_lists.name) LIKE ?", ['%'.$escaped.'%']);
                    });
                } elseif ($field === 'school') {
                    $qry->where('teacher_lists.school', 'LIKE', '%'.$escaped.'%');
                } elseif ($field === 'email') {
                    $qry->where('teacher_lists.email', 'LIKE', '%'.$escaped.'%');
                } elseif ($field === 'class') {
                    $qry->where('teacher_lists.class', 'LIKE', '%'.$escaped.'%');
                } else {
                    $qry->where(function ($q) use ($escaped) {
                        $q->where('teacher_lists.name', 'LIKE', '%'.$escaped.'%')
                            ->orWhere('teacher_lists.school', 'LIKE', '%'.$escaped.'%')
                            ->orWhere('teacher_lists.email', 'LIKE', '%'.$escaped.'%');
                    });
                }
            }

            // Order
            $sortField = $request->input('sort.field', 'sort_order');
            $sortOrder = strtolower($request->input('sort.order', 'asc')) === 'desc' ? 'desc' : 'asc';
            if (in_array($sortField, ['id', 'name', 'class', 'school', 'email', 'status', 'sort_order'])) {
                $qry->orderBy('teacher_lists.'.$sortField, $sortOrder);
            } else {
                $qry->orderBy('teacher_lists.sort_order', 'asc')->orderBy('teacher_lists.id', 'asc');
            }

            // Apply sacrament filter if requested
            $sacramentFilter = trim((string) ($request->input('sacrament_type') ?? ''));
            $filterSacrament = $sacramentFilter !== '' && ! in_array(strtolower($sacramentFilter), ['all', 'select sacrament type'], true);

            $limit = (int) ($request->input('limit') ?: 10);
            if ($limit <= 0) {
                $limit = 10;
            }
            $limit = min($limit, 100);
            $page = (int) ($request->input('page') ?: 1);
            if ($page <= 0) {
                $page = 1;
            }

            if (! $filterSacrament) {
                $paginated = $qry->paginate($limit, ['*'], 'page', $page);
                $pageTeachers = $paginated->getCollection();
                $mappings = self::loadTeacherMappings($pageTeachers->pluck('id')->all());

                $pageTeachers->transform(function ($teacher) use ($mappings) {
                    $title = $teacher->title ? trim((string) $teacher->title).' ' : '';
                    $teacherFullName = trim($title.(string) $teacher->name);
                    $mapped = $mappings[$teacher->id] ?? [];
                    $sacList = self::resolveSacramentsList($teacher->name, $teacher->class, $teacher->school, $mapped);

                    $teacher->teacher_name = $teacherFullName ?: $teacher->name;
                    $teacher->sacrament_type = ! empty($sacList) ? implode(', ', $sacList) : '';

                    return $teacher;
                });

                return $paginated;
            }

            $allTeachers = $qry->get();
            $mappings = self::loadTeacherMappings($allTeachers->pluck('id')->all());

            // One record per teacher, resolving their sacrament type(s)
            $records = collect();
            foreach ($allTeachers as $teacher) {
                $title = $teacher->title ? trim((string) $teacher->title).' ' : '';
                $teacherFullName = trim($title.(string) $teacher->name);
                $mapped = $mappings[$teacher->id] ?? [];
                $sacList = self::resolveSacramentsList($teacher->name, $teacher->class, $teacher->school, $mapped);

                $teacher->teacher_name = $teacherFullName ?: $teacher->name;
                $teacher->sacrament_type = ! empty($sacList) ? implode(', ', $sacList) : '';
                $records->push($teacher);
            }

            $records = $records->filter(function ($item) use ($sacramentFilter) {
                $filterLower = strtolower($sacramentFilter);
                $itemLower = strtolower((string) $item->sacrament_type);
                if ($filterLower === 'first holy communion' || $filterLower === 'fhc') {
                    return str_contains($itemLower, 'communion') || str_contains($itemLower, 'fhc');
                }
                if ($filterLower === 'confirmation' || $filterLower === 'conf' || $filterLower === 'conf.') {
                    return str_contains($itemLower, 'confirmation') || str_contains($itemLower, 'conf');
                }

                return str_contains($itemLower, $filterLower);
            })->values();

            $total = $records->count();
            $slice = $records->forPage($page, $limit)->values();

            return new \Illuminate\Pagination\LengthAwarePaginator(
                $slice,
                $total,
                $limit,
                $page,
                ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath()]
            );
        } catch (\Throwable $e) {
            Log::error('TeacherTrayService::index error', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Load sacrament mappings for the given teacher IDs in a single query.
     */
    protected static function loadTeacherMappings(array $teacherIds): array
    {
        if (empty($teacherIds)) {
            return [];
        }

        $mappings = [];
        try {
            $sacramentMap = [
                1 => 'First Holy Communion',
                2 => 'Confirmation',
            ];
            $mappingRows = DB::connection('mysql_main')
                ->table('teacher_school_mapping')
                ->whereNull('deleted_at')
                ->where('status', 'active')
                ->select('teacher_list_id', 'sacrament')
                ->get();

            foreach ($mappingRows as $row) {
                $mappedIds = json_decode((string) $row->teacher_list_id, true);
                if (! is_array($mappedIds)) {
                    continue;
                }
                $sacramentLabel = is_numeric($row->sacrament)
                    ? ($sacramentMap[(int) $row->sacrament] ?? (string) $row->sacrament)
                    : (string) $row->sacrament;
                foreach ($mappedIds as $tId) {
                    if (in_array((int) $tId, $teacherIds, true)) {
                        $mappings[(int) $tId][] = $sacramentLabel;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Ignore mapping lookup error if table is not yet migrated
        }

        return $mappings;
    }

    /**
     * Dispatch bulk email to selected teachers and log in email_logs.
     */
    public static function bulkEmail($request): array
    {
        $teacherIds = $request->input('teacher_ids', []);
        $subject = trim((string) $request->input('subject'));
        $message = trim((string) $request->input('message'));

        $teachers = TeacherList::whereIn('id', $teacherIds)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->get();

        $sentCount = 0;
        $failedCount = 0;

        foreach ($teachers as $teacher) {
            try {
                $refNo = 'TCH-BULK-'.strtoupper(Str::random(6));
                $htmlContent = '
                    <div style="font-family: Arial, sans-serif; font-size: 14px; line-height: 1.6; color: #333;">
                        <h3 style="color: #0f4a3c; margin-bottom: 12px;">Parish Notice: '.e($subject).'</h3>
                        <p>Dear '.e($teacher->title ? $teacher->title.' ' : '').e($teacher->name).',</p>
                        <div style="margin: 16px 0; padding: 12px; background: #f9f9f9; border-left: 4px solid #0f4a3c;">
                            '.nl2br(e($message)).'
                        </div>
                        <p style="font-size: 12px; color: #777; margin-top: 24px;">This email was sent from your Parish Administration Portal regarding your class at '.e($teacher->school ?? 'Parish School').'.</p>
                    </div>
                ';

                SendMailJob::dispatch([
                    'email' => $teacher->email,
                    'subject' => $subject,
                    'content' => $htmlContent,
                    'teacher_id' => $teacher->id,
                    'ref_no' => $refNo,
                    'mail_type' => 'teacher_bulk_email',
                    'email_log_channel' => EmailLogRouter::CHANNEL_TEACHER,
                ]);

                $sentCount++;
            } catch (\Throwable $e) {
                Log::error('Failed to send bulk email to teacher', ['teacher_id' => $teacher->id, 'email' => $teacher->email, 'error' => $e->getMessage()]);
                $failedCount++;
            }
        }

        return [
            'total_selected' => count($teacherIds),
            'sent_count' => $sentCount,
            'failed_count' => $failedCount,
        ];
    }

    /**
     * Get email logs for a specific teacher.
     */
    public static function emailLogs($request)
    {
        $email = $request->input('email');
        $teacherId = $request->input('teacher_id');

        if (! $email && $teacherId) {
            $teacher = TeacherList::find($teacherId);
            $email = $teacher?->email;
        }

        if (! $email) {
            return [
                'data' => [],
                'total' => 0,
                'current_page' => 1,
                'last_page' => 1,
            ];
        }

        $qry = TeacherEmailLog::query()
            ->when($teacherId && $email, fn ($q) => $q->where(fn ($sub) => $sub->where('teacher_id', $teacherId)->orWhere('to_email', $email)))
            ->when($teacherId && ! $email, fn ($q) => $q->where('teacher_id', $teacherId))
            ->when(! $teacherId && $email, fn ($q) => $q->where('to_email', $email))
            ->orderBy('created_at', 'desc');

        return Common::paginateWithDefaults($qry, $request);
    }

}
