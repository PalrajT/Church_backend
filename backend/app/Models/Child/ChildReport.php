<?php

namespace App\Models\Child;

use App\Enums\SacramentType;
use App\Helpers\Common;
use App\Helpers\EmailHelper;
use App\Jobs\Email\SendMailJob;
use App\Models\Child\Child;
use App\Models\Settings\PracticeConfiguration;
use App\Models\Settings\SchoolList;
use App\Models\Settings\TeacherList;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ChildReport extends Model
{
    protected $table = 'children';

    protected static function applyApplicationStatusFilter($qry, object $request): void
    {
        if (($request->application_status_id ?? null) !== null && $request->application_status_id !== '' && ! in_array(strtolower((string) $request->application_status_id), ['all', 'select'], true)) {
            $qry->where('children.application_status_id', (int) $request->application_status_id);
        }

        if (($request->status ?? null) && $request->status !== '' && ! in_array(strtolower($request->status), ['all', 'select'], true)) {
            $qry->where('children.status', strtoupper(trim($request->status)));
        }
    }

    protected static function buildChildExportQuery($request)
    {
        $qry = Child::select([
            'children.id',
            'children.uuid',
            'children.child_data',
            'children.status',
            'children.application_status_id',
            'children.email_type',
            'children.created_at',
        ])->where('children.is_archived', false)
        ->with([
            'receipts' => function ($q) {
                $q->select('id', 'child_id', 'amount', 'base_amount', 'service_charge', 'payment_gateway');
            },
            'applicationStatus:application_status_id,application_status_name',
        ]);

        if (($request->sacrament_type ?? null) && !in_array(strtolower(trim($request->sacrament_type)), ['', 'all', 'select'])) {
            $rawSacrament = trim((string) $request->sacrament_type);
            $resolvedName = SacramentType::resolveName($rawSacrament, $rawSacrament);
            $sacramentType = addcslashes($resolvedName, '%_\\');
            $qry->where(function ($q) use ($sacramentType, $rawSacrament) {
                $q->where('children.sacrament_type', 'LIKE', "%{$sacramentType}%")
                    ->orWhere('children.sacrament_type', $rawSacrament)
                    ->orWhere('children.email_type', 'LIKE', "%{$sacramentType}%")
                    ->orWhereRaw("json_extract(children.child_data, '$.sacrament_type') LIKE ?", ["%{$sacramentType}%"]);
            });
        }

        if (($request->school ?? null) && !in_array(strtolower(trim($request->school)), ['', 'all', 'select'])) {
            $school = addcslashes(trim($request->school), '%_\\');
            $rawSchool = trim($request->school);
            $qry->where(function ($q) use ($school, $rawSchool) {
                $q->where('children.school_name', 'LIKE', "%{$school}%");
                if (is_numeric($rawSchool)) {
                    $q->orWhere('children.school_id', (int) $rawSchool);
                }
                $q->orWhereRaw("json_extract(children.child_data, '$.child_school') LIKE ?", ["%{$school}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.school_name') LIKE ?", ["%{$school}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.school') LIKE ?", ["%{$school}%"]);
            });
        }

        if (($request->teacher ?? null) && !in_array(strtolower(trim($request->teacher)), ['', 'all', 'select'])) {
            $teacher = trim($request->teacher);
            $qry->where(function ($q) use ($teacher) {
                if (is_numeric($teacher)) {
                    $q->where('children.teacher_id', (int) $teacher)
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher_id') = ?", [(int) $teacher])
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher_list_id') = ?", [(int) $teacher]);
                }
                $cleanTeacher = addcslashes(trim(preg_replace('/\s*\(.*?\)\s*$/', '', $teacher)), '%_\\');
                $q->orWhere('children.teacher_name', 'LIKE', "%{$cleanTeacher}%")
                    ->orWhere('children.teacher_name_other', 'LIKE', "%{$cleanTeacher}%")
                    ->orWhereRaw("json_extract(children.child_data, '$.child_teacher') LIKE ?", ["%{$cleanTeacher}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher_name') LIKE ?", ["%{$cleanTeacher}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher') LIKE ?", ["%{$cleanTeacher}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher_name_other') LIKE ?", ["%{$cleanTeacher}%"]);
            });
        }

        return $qry->orderBy('children.id', 'asc');
    }

    public static function getChildExportReportFormData($request)
    {
        try {
            $schools = SchoolList::withoutGlobalScopes()
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->orderBy('sort_order', 'asc')
                ->orderBy('name', 'asc')
                ->get(['id', 'name'])
                ->map(fn ($s) => ['id' => $s->id, 'name' => trim((string) $s->name)]);

            $teachers = TeacherList::withoutGlobalScopes()
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->whereNotNull('name')
                ->where('name', '!=', '')
                ->where('name', '!=', '&nbsp;')
                ->orderBy('sort_order', 'asc')
                ->orderBy('name', 'asc')
                ->get()
                ->map(function ($t) {
                    $cleanName = trim(html_entity_decode((string) $t->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $title = $t->title ? trim((string) $t->title).' ' : '';
                    $teacherFullName = trim($title.$cleanName);
                    $school = $t->school ? trim((string) $t->school) : '';
                    $label = $school ? "{$teacherFullName} ({$school})" : $teacherFullName;

                    return [
                        'id' => $t->id,
                        'name' => $cleanName,
                        'display_name' => $label,
                    ];
                });

            return [
                'sacraments' => ['Confirmation', 'First Holy Communion', 'Baptism'],
                'schools' => $schools,
                'teachers' => $teachers,
            ];
        } catch (\Exception $e) {
            Log::error($e);

            return [
                'sacraments' => ['Confirmation', 'First Holy Communion', 'Baptism'],
                'schools' => [],
                'teachers' => [],
            ];
        }
    }

    public static function mapChildExportRow($child, int $index): array
    {
        $childData = is_array($child->child_data) ? $child->child_data : [];

        $childName = trim(($childData['candidate_first_name'] ?? $childData['child_firstname'] ?? '').' '.($childData['candidate_surname'] ?? $childData['candidate_last_name'] ?? $childData['child_surname'] ?? ''));
        if (! $childName) {
            $childName = $child->child_name ?? '';
        }

        $fatherName = trim(($childData['father_first_name'] ?? $childData['father_firstname'] ?? '').' '.($childData['father_surname'] ?? $childData['father_last_name'] ?? ''));
        $motherName = trim(($childData['mother_first_name'] ?? $childData['mother_firstname'] ?? '').' '.($childData['mother_surname'] ?? $childData['mother_last_name'] ?? ''));

        // Sacrament type
        $rawSacrament = $childData['sacrament_type'] ?? $child->sacrament_type ?? $child->email_type ?? '';
        $sacramentType = SacramentType::resolveName($rawSacrament) ?? ucfirst($rawSacrament ?: '');

        // Baptism Place
        $baptismPlace = $childData['child_daptism_place']
            ?? $childData['baptised_parish']
            ?? $childData['church_baptised']
            ?? $childData['child_baptised_other']
            ?? $childData['baptism_place']
            ?? '';

        // School
        $school = $childData['child_school'] ?? $childData['school_name'] ?? $childData['school'] ?? $childData['school_attends'] ?? '';

        // Teacher
        $teacher = $childData['child_teacher'] ?? $childData['teacher_name'] ?? $childData['teacher'] ?? $childData['teacher_name_other'] ?? '';

        // Phone
        $phone = $childData['mobile_number'] ?? $childData['moile_no'] ?? $childData['parent_mobile'] ?? $childData['mobile'] ?? $childData['phone'] ?? $childData['telephone'] ?? '';

        // Email
        $email = $childData['email_id'] ?? $childData['email_address'] ?? $childData['parent_email'] ?? $childData['email'] ?? '';

        return [
            'no' => $index,
            'id' => $child->id,
            'uuid' => $child->uuid,
            'child_name' => $childName ?: '',
            'father_name' => $fatherName ?: '',
            'mother_name' => $motherName ?: '',
            'sacrament_type' => $sacramentType,
            'baptism_place' => $baptismPlace ?: '',
            'school' => $school ?: '',
            'teacher' => $teacher ?: '',
            'phone' => $phone ?: '',
            'email' => $email ?: '',
        ];
    }

    public static function getChildExportReportView($request)
    {
        try {
            $children = static::buildChildExportQuery($request)->get();

            $items = [];
            $index = 1;
            foreach ($children as $child) {
                $items[] = static::mapChildExportRow($child, $index++);
            }

            return [
                'items' => $items,
                'total' => count($items),
            ];
        } catch (\Exception $e) {
            Log::error($e);

            return [
                'items' => [],
                'total' => 0,
            ];
        }
    }

    public static function getChildExportReport($request)
    {
        try {
            return static::buildChildExportQuery($request)->cursor();
        } catch (\Exception $e) {
            Log::error($e);

            return collect();
        }
    }

    public static function getChildExportReportPaginated($request)
    {
        try {
            return Common::paginateWithDefaults(static::buildChildExportQuery($request), $request);
        } catch (\Exception $e) {
            Log::error($e);

            return null;
        }
    }

    protected static function buildChildNameListQuery($request)
    {
        $qry = Child::select([
            'children.id',
            'children.uuid',
            'children.child_data',
            'children.status',
            'children.application_status_id',
            'children.email_type',
            'children.baptism_cert_verify_status',
            'children.created_at',
        ])->where('children.is_archived', false)
        ->with([
            'receipts' => function ($q) {
                $q->select('id', 'child_id', 'amount', 'base_amount', 'service_charge', 'payment_gateway');
            },
            'applicationStatus:application_status_id,application_status_name',
        ]);

        if (($request->sacrament_type ?? null) && !in_array(strtolower(trim($request->sacrament_type)), ['', 'all', 'select'])) {
            $rawSacrament = trim((string) $request->sacrament_type);
            $resolvedName = SacramentType::resolveName($rawSacrament, $rawSacrament);
            $sacramentType = addcslashes($resolvedName, '%_\\');
            $qry->where(function ($q) use ($sacramentType, $rawSacrament) {
                $q->where('children.sacrament_type', 'LIKE', "%{$sacramentType}%")
                    ->orWhere('children.sacrament_type', $rawSacrament)
                    ->orWhere('children.email_type', 'LIKE', "%{$sacramentType}%")
                    ->orWhereRaw("json_extract(children.child_data, '$.sacrament_type') LIKE ?", ["%{$sacramentType}%"]);
            });
        }

        if (($request->school ?? null) && !in_array(strtolower(trim($request->school)), ['', 'all', 'select'])) {
            $school = addcslashes(trim($request->school), '%_\\');
            $rawSchool = trim($request->school);
            $qry->where(function ($q) use ($school, $rawSchool) {
                $q->where('children.school_name', 'LIKE', "%{$school}%");
                if (is_numeric($rawSchool)) {
                    $q->orWhere('children.school_id', (int) $rawSchool);
                }
                $q->orWhereRaw("json_extract(children.child_data, '$.child_school') LIKE ?", ["%{$school}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.school_name') LIKE ?", ["%{$school}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.school') LIKE ?", ["%{$school}%"]);
            });
        }

        if (($request->teacher ?? null) && !in_array(strtolower(trim($request->teacher)), ['', 'all', 'select'])) {
            $teacher = trim($request->teacher);
            $qry->where(function ($q) use ($teacher) {
                if (is_numeric($teacher)) {
                    $q->where('children.teacher_id', (int) $teacher)
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher_id') = ?", [(int) $teacher])
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher_list_id') = ?", [(int) $teacher]);
                }
                $cleanTeacher = addcslashes(trim(preg_replace('/\s*\(.*?\)\s*$/', '', $teacher)), '%_\\');
                $q->orWhere('children.teacher_name', 'LIKE', "%{$cleanTeacher}%")
                    ->orWhere('children.teacher_name_other', 'LIKE', "%{$cleanTeacher}%")
                    ->orWhereRaw("json_extract(children.child_data, '$.child_teacher') LIKE ?", ["%{$cleanTeacher}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher_name') LIKE ?", ["%{$cleanTeacher}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher') LIKE ?", ["%{$cleanTeacher}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher_name_other') LIKE ?", ["%{$cleanTeacher}%"]);
            });
        }

        if (($request->year ?? null) && $request->year !== '' && strtolower($request->year) !== 'select') {
            $year = $request->year;
            $qry->whereYear('children.created_at', $year);
        }

        static::applyApplicationStatusFilter($qry, $request);

        return $qry->orderBy('children.id', 'asc');
    }

    public static function mapChildNameListRow($child, int $index): array
    {
        $childData = is_array($child->child_data) ? $child->child_data : [];

        $firstName = trim($childData['candidate_first_name'] ?? $childData['child_firstname'] ?? '');
        $surname = trim($childData['candidate_surname'] ?? $childData['candidate_last_name'] ?? $childData['child_surname'] ?? '');
        if (! $firstName && ! $surname) {
            $firstName = $child->child_name ?? 'N/A';
        }

        $rawSacrament = $childData['sacrament_type'] ?? $child->sacrament_type ?? $child->email_type ?? '';
        $sacramentType = SacramentType::resolveName($rawSacrament) ?? ucfirst($rawSacrament ?: 'N/A');

        $school = $childData['child_school'] ?? $childData['school_name'] ?? $childData['school'] ?? $childData['school_attends'] ?? 'N/A';

        $summary = method_exists($child, 'paymentSummary') ? $child->paymentSummary() : ['status' => 'not_paid'];
        $paymentStatus = match ($summary['status'] ?? 'not_paid') {
            'paid' => 'Paid',
            'partial' => 'Partial',
            default => 'Not Paid',
        };

        $certStatus = strtolower($child->baptism_cert_verify_status ?? '');
        $childStatus = strtoupper($child->status ?? '');
        if ($certStatus === 'accepted' || $childStatus === 'APPROVED' || $childStatus === 'COMPLETED') {
            $baptismVerification = 'Accepted';
        } elseif ($certStatus === 'rejected') {
            $baptismVerification = 'Rejected';
        } elseif ($certStatus === 'pending') {
            $baptismVerification = 'Pending';
        } else {
            $baptismVerification = 'Not Verified';
        }

        return [
            'no' => $index,
            'id' => $child->id,
            'uuid' => $child->uuid,
            'first_name' => $firstName ?: 'N/A',
            'surname' => $surname ?: 'N/A',
            'sacrament_type' => $sacramentType,
            'school' => $school ?: 'N/A',
            'payment_status' => $paymentStatus,
            'baptism_verification' => $baptismVerification,
        ];
    }

    public static function getChildNameListView($request)
    {
        try {
            $children = static::buildChildNameListQuery($request)->get();

            $items = [];
            $index = 1;
            foreach ($children as $child) {
                $items[] = static::mapChildNameListRow($child, $index++);
            }

            return [
                'items' => $items,
                'total' => count($items),
            ];
        } catch (\Exception $e) {
            Log::error($e);

            return [
                'items' => [],
                'total' => 0,
            ];
        }
    }

    public static function getChildTotalsReportView($request)
    {
        try {
            $rows = static::buildChildTotalsReportQuery($request)->get();

            $items = [];
            $index = 1;
            foreach ($rows as $row) {
                $items[] = [
                    'no' => $index++,
                    'report_year' => $row->report_year ?? '',
                    'sacrament_type' => $row->sacrament_type ?? 'N/A',
                    'school_name' => $row->school_name ?? 'N/A',
                    'total_children' => (int) ($row->total_children ?? 0),
                ];
            }

            return [
                'items' => $items,
                'total' => count($items),
            ];
        } catch (\Exception $e) {
            Log::error($e);

            return [
                'items' => [],
                'total' => 0,
            ];
        }
    }

    public static function getChildNameList($request)
    {
        try {
            return static::buildChildNameListQuery($request)->cursor();
        } catch (\Exception $e) {
            Log::error($e);

            return collect();
        }
    }

    public static function getChildNameListPaginated($request)
    {
        try {
            return Common::paginateWithDefaults(static::buildChildNameListQuery($request), $request);
        } catch (\Exception $e) {
            Log::error($e);

            return null;
        }
    }

    public static function getChildReportCount($request)
    {
        try {
            $qry = Child::where('children.is_archived', false);

            if (($request->sacrament_type ?? null) && $request->sacrament_type !== '') {
                $sacramentType = $request->sacrament_type;
                $qry->where(function ($q) use ($sacramentType) {
                    $q->whereRaw("json_extract(children.child_data, '$.sacrament_type') LIKE ?", ["%{$sacramentType}%"])
                        ->orWhere('children.email_type', 'LIKE', "%{$sacramentType}%");
                });
            }

            if (($request->school ?? null) && $request->school !== '') {
                $school = $request->school;
                $qry->where(function ($q) use ($school) {
                    $q->whereRaw("json_extract(children.child_data, '$.child_school') LIKE ?", ["%{$school}%"])
                        ->orWhereRaw("json_extract(children.child_data, '$.school_name') LIKE ?", ["%{$school}%"])
                        ->orWhereRaw("json_extract(children.child_data, '$.school') LIKE ?", ["%{$school}%"]);
                });
            }

            if (($request->year ?? null) && $request->year !== '') {
                $year = $request->year;
                $qry->whereYear('children.created_at', $year);
            }

            static::applyApplicationStatusFilter($qry, $request);

            return $qry->count();
        } catch (\Exception $e) {
            Log::error($e);

            return 0;
        }
    }

    // ponytail: Report 2 - Totals by Year / Sacrament / School aggregation with subquery for MySQL ONLY_FULL_GROUP_BY compliance
    protected static function buildChildTotalsReportQuery($request)
    {
        $driver = DB::connection()->getDriverName();
        $yearExpression = $driver === 'sqlite' ? "strftime('%Y', children.created_at)" : 'YEAR(children.created_at)';
        $sacramentExpression = "CASE 
            WHEN LOWER(COALESCE(children.sacrament_type, JSON_UNQUOTE(JSON_EXTRACT(children.child_data, '$.sacrament_type')), children.email_type, '')) LIKE '%confirm%' THEN 'Confirmation'
            WHEN LOWER(COALESCE(children.sacrament_type, JSON_UNQUOTE(JSON_EXTRACT(children.child_data, '$.sacrament_type')), children.email_type, '')) LIKE '%commun%' OR LOWER(COALESCE(children.sacrament_type, JSON_UNQUOTE(JSON_EXTRACT(children.child_data, '$.sacrament_type')), children.email_type, '')) LIKE '%fhc%' THEN 'First Holy Communion'
            WHEN LOWER(COALESCE(children.sacrament_type, JSON_UNQUOTE(JSON_EXTRACT(children.child_data, '$.sacrament_type')), children.email_type, '')) LIKE '%bapt%' THEN 'Baptism'
            ELSE COALESCE(NULLIF(children.sacrament_type, ''), NULLIF(JSON_UNQUOTE(JSON_EXTRACT(children.child_data, '$.sacrament_type')), ''), children.email_type, 'N/A')
        END";
        $schoolExpression = "COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(children.child_data, '$.school_name')), ''), NULLIF(JSON_UNQUOTE(JSON_EXTRACT(children.child_data, '$.child_school')), ''), NULLIF(JSON_UNQUOTE(JSON_EXTRACT(children.child_data, '$.school')), ''), 'N/A')";

        $baseQuery = Child::select([
            'children.id',
            DB::raw("{$yearExpression} as report_year"),
            DB::raw("{$sacramentExpression} as sacrament_type"),
            DB::raw("{$schoolExpression} as school_name"),
        ])->where('children.is_archived', false);

        if (($request->sacrament_type ?? null) && !in_array(strtolower(trim($request->sacrament_type)), ['', 'all', 'select'])) {
            $sacramentType = trim($request->sacrament_type);
            $baseQuery->where(function ($q) use ($sacramentType) {
                $q->whereRaw("json_extract(children.child_data, '$.sacrament_type') LIKE ?", ["%{$sacramentType}%"])
                    ->orWhere('children.email_type', 'LIKE', "%{$sacramentType}%")
                    ->orWhere('children.sacrament_type', 'LIKE', "%{$sacramentType}%");
            });
        }

        if (($request->school ?? null) && !in_array(strtolower(trim($request->school)), ['', 'all', 'select'])) {
            $school = trim($request->school);
            $baseQuery->where(function ($q) use ($school) {
                $q->whereRaw("json_extract(children.child_data, '$.child_school') LIKE ?", ["%{$school}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.school_name') LIKE ?", ["%{$school}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.school') LIKE ?", ["%{$school}%"]);
            });
        }

        if (($request->teacher ?? null) && !in_array(strtolower(trim($request->teacher)), ['', 'all', 'select'])) {
            $teacher = trim($request->teacher);
            $baseQuery->where(function ($q) use ($teacher) {
                if (is_numeric($teacher)) {
                    $q->whereRaw("json_extract(children.child_data, '$.teacher_id') = ?", [(int) $teacher])
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher_list_id') = ?", [(int) $teacher]);
                }
                $cleanTeacher = trim(preg_replace('/\s*\(.*?\)\s*$/', '', $teacher));
                $q->orWhereRaw("json_extract(children.child_data, '$.child_teacher') LIKE ?", ["%{$cleanTeacher}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher_name') LIKE ?", ["%{$cleanTeacher}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher') LIKE ?", ["%{$cleanTeacher}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher_name_other') LIKE ?", ["%{$cleanTeacher}%"]);
            });
        }

        if (($request->year ?? null) && !in_array(strtolower(trim($request->year)), ['', 'all', 'select'])) {
            $year = trim($request->year);
            if (str_contains($year, '-')) {
                $years = explode('-', $year);
                $baseQuery->where(function ($q) use ($years) {
                    $q->whereYear('children.created_at', $years[0])
                        ->orWhereYear('children.created_at', $years[1]);
                });
            } else {
                $baseQuery->whereYear('children.created_at', $year);
            }
        }

        static::applyApplicationStatusFilter($baseQuery, $request);

        return DB::query()
            ->fromSub($baseQuery, 'sub')
            ->select([
                'report_year',
                'sacrament_type',
                'school_name',
                DB::raw('COUNT(id) as total_children'),
            ])
            ->groupBy('report_year', 'sacrament_type', 'school_name')
            ->orderByRaw('report_year DESC, sacrament_type ASC, school_name ASC');
    }

    public static function getChildTotalsReport($request)
    {
        try {
            return static::buildChildTotalsReportQuery($request)->get();
        } catch (\Exception $e) {
            Log::error($e);

            return collect();
        }
    }

    public static function getChildTotalsReportPaginated($request)
    {
        try {
            return Common::paginateWithDefaults(static::buildChildTotalsReportQuery($request), $request);
        } catch (\Exception $e) {
            Log::error($e);

            return null;
        }
    }

    // ponytail: Teacher Class Report methods
    public static function getTeacherClassReportFormData($request)
    {
        try {
            $teachers = TeacherList::withoutGlobalScopes()
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->whereNotNull('name')
                ->where('name', '!=', '')
                ->where('name', '!=', '&nbsp;')
                ->orderBy('sort_order', 'asc')
                ->orderBy('name', 'asc')
                ->get()
                ->map(function ($t) {
                    $cleanName = trim(html_entity_decode((string) $t->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $title = $t->title ? trim((string) $t->title).' ' : '';
                    $teacherFullName = trim($title.$cleanName);
                    $school = $t->school ? trim((string) $t->school) : '';
                    $label = $school ? "{$teacherFullName} ({$school})" : $teacherFullName;

                    return [
                        'id' => $t->id,
                        'title' => $t->title,
                        'name' => $t->name,
                        'school' => $t->school,
                        'email' => $t->email,
                        'display_name' => $label,
                    ];
                });

            return [
                'teachers' => $teachers,
                'sacraments' => ['All', 'Confirmation', 'First Holy Communion'],
            ];
        } catch (\Exception $e) {
            Log::error($e);

            return ['teachers' => [], 'sacraments' => ['All', 'Confirmation', 'First Holy Communion']];
        }
    }

    public static function buildTeacherClassReportQuery($request, &$selectedTeacher = null)
    {
        $qry = Child::with(['receipts'])->where('children.is_archived', false);

        $teacherId = $request->teacher_id ?? null;
        $teacherName = $request->teacher ?? null;

        if ($teacherId) {
            $selectedTeacher = TeacherList::withoutGlobalScopes()->find($teacherId);
        } elseif ($teacherName) {
            $cleanName = trim(preg_replace('/\s*\(.*?\)\s*$/', '', $teacherName));
            $selectedTeacher = TeacherList::withoutGlobalScopes()
                ->where(function ($q) use ($cleanName, $teacherName) {
                    $q->where('name', 'LIKE', "%{$cleanName}%")
                        ->orWhereRaw("CONCAT(COALESCE(title, ''), ' ', name) LIKE ?", ["%{$cleanName}%"])
                        ->orWhere('name', 'LIKE', "%{$teacherName}%");
                })->first();
        }

        if ($selectedTeacher || $teacherName || $teacherId) {
            $qry->where(function ($q) use ($selectedTeacher, $teacherName, $teacherId) {
                if ($teacherId) {
                    $q->whereRaw("json_extract(children.child_data, '$.teacher_id') = ?", [(int) $teacherId])
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher_list_id') = ?", [(int) $teacherId]);
                }

                if ($selectedTeacher) {
                    $rawName = $selectedTeacher->name;
                    $fullName = trim(($selectedTeacher->title ? $selectedTeacher->title.' ' : '').$rawName);

                    $q->orWhereRaw("json_extract(children.child_data, '$.child_teacher') LIKE ?", ["%{$rawName}%"])
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher_name') LIKE ?", ["%{$rawName}%"])
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher') LIKE ?", ["%{$rawName}%"])
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher_name_other') LIKE ?", ["%{$rawName}%"])
                        ->orWhereRaw("json_extract(children.child_data, '$.child_teacher') LIKE ?", ["%{$fullName}%"])
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher_name') LIKE ?", ["%{$fullName}%"]);
                } elseif ($teacherName) {
                    $cleanName = trim(preg_replace('/\s*\(.*?\)\s*$/', '', $teacherName));
                    $q->orWhereRaw("json_extract(children.child_data, '$.child_teacher') LIKE ?", ["%{$cleanName}%"])
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher_name') LIKE ?", ["%{$cleanName}%"])
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher') LIKE ?", ["%{$cleanName}%"])
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher_name_other') LIKE ?", ["%{$cleanName}%"]);
                }
            });
        }

        $sacrament = $request->sacrament_type ?? null;
        if ($sacrament && strtolower($sacrament) !== 'all') {
            $qry->where(function ($q) use ($sacrament) {
                $q->whereRaw("json_extract(children.child_data, '$.sacrament_type') LIKE ?", ["%{$sacrament}%"])
                    ->orWhere('children.sacrament_type', 'LIKE', "%{$sacrament}%")
                    ->orWhere('children.email_type', 'LIKE', "%{$sacrament}%");
            });
        }

        return $qry->orderBy('children.id', 'asc');
    }

    public static function mapTeacherClassRow($child, int $index, ?TeacherList $selectedTeacher = null): array
    {
        $childData = is_array($child->child_data) ? $child->child_data : [];

        $childName = trim(($childData['candidate_first_name'] ?? $childData['child_firstname'] ?? '').' '.($childData['candidate_surname'] ?? $childData['candidate_last_name'] ?? $childData['child_surname'] ?? ''));
        if (! $childName) {
            $childName = $child->child_name ?? 'N/A';
        }

        $fatherName = trim(($childData['father_first_name'] ?? $childData['father_firstname'] ?? '').' '.($childData['father_surname'] ?? $childData['father_last_name'] ?? ''));
        $motherName = trim(($childData['mother_first_name'] ?? $childData['mother_firstname'] ?? '').' '.($childData['mother_surname'] ?? $childData['mother_last_name'] ?? ''));

        // Sacrament type
        $rawSacrament = $childData['sacrament_type'] ?? $child->sacrament_type ?? $child->email_type ?? '';
        $sacramentType = SacramentType::resolveName($rawSacrament) ?? ucfirst($rawSacrament ?: 'N/A');

        // Baptism status
        $certStatus = strtolower($child->baptism_cert_verify_status ?? '');
        $childStatus = strtoupper($child->status ?? '');
        if ($certStatus === 'accepted' || $childStatus === 'APPROVED' || $childStatus === 'COMPLETED') {
            $baptismStatus = 'Completed';
        } elseif ($certStatus === 'rejected') {
            $baptismStatus = 'Rejected';
        } else {
            $baptismStatus = 'Pending';
        }

        // Payment status — shared rules with Child::paymentSummary()
        $summary = $child->paymentSummary();
        $paymentStatus = match ($summary['status']) {
            'paid' => 'Paid',
            'partial' => 'Partial',
            default => 'Not Paid',
        };

        // School
        $school = $childData['child_school'] ?? $childData['school_name'] ?? $childData['school'] ?? $childData['school_attends'] ?? ($selectedTeacher?->school ?? 'N/A');

        // Teacher
        $teacherRaw = $childData['child_teacher'] ?? $childData['teacher_name'] ?? $childData['teacher'] ?? '';
        if ($selectedTeacher) {
            $cleanName = trim(html_entity_decode((string) $selectedTeacher->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $title = $selectedTeacher->title ? trim((string) $selectedTeacher->title).' ' : '';
            $teacherFullName = trim($title.$cleanName);
            $school = $selectedTeacher->school ? trim((string) $selectedTeacher->school) : '';
            $teacherFormatted = $school ? "{$teacherFullName} ({$school})" : $teacherFullName;
        } else {
            $teacherFormatted = $teacherRaw ?: 'N/A';
        }

        // Church
        $churchName = $child->church?->name ?? $childData['parish'] ?? $childData['parish_church'] ?? $childData['church'] ?? 'Holy Redeemer';
        $churchDisplay = preg_replace('/\s+Parish$/i', '', $churchName);

        return [
            'no' => $index,
            'id' => $child->id,
            'uuid' => $child->uuid,
            'child_name' => $childName ?: 'N/A',
            'father_name' => $fatherName ?: 'N/A',
            'mother_name' => $motherName ?: 'N/A',
            'sacrament_type' => $sacramentType,
            'baptism_status' => $baptismStatus,
            'payment_status' => $paymentStatus,
            'school' => $school ?: 'N/A',
            'teacher' => $teacherFormatted,
            'church' => $churchDisplay ?: 'N/A',
        ];
    }

    public static function getTeacherClassReport($request)
    {
        try {
            $selectedTeacher = null;
            $children = static::buildTeacherClassReportQuery($request, $selectedTeacher)->get();

            $items = [];
            $index = 1;
            foreach ($children as $child) {
                $items[] = static::mapTeacherClassRow($child, $index++, $selectedTeacher);
            }

            $teacherData = null;
            if ($selectedTeacher) {
                $cleanName = trim(html_entity_decode((string) $selectedTeacher->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $title = $selectedTeacher->title ? trim((string) $selectedTeacher->title).' ' : '';
                $teacherFullName = trim($title.$cleanName);
                $school = $selectedTeacher->school ? trim((string) $selectedTeacher->school) : '';
                $label = $school ? "{$teacherFullName} ({$school})" : $teacherFullName;
                $teacherData = [
                    'id' => $selectedTeacher->id,
                    'title' => $selectedTeacher->title,
                    'name' => $selectedTeacher->name,
                    'school' => $selectedTeacher->school,
                    'email' => $selectedTeacher->email,
                    'display_name' => $label,
                ];
            } elseif ($request->teacher) {
                $teacherData = [
                    'id' => null,
                    'title' => '',
                    'name' => $request->teacher,
                    'school' => '',
                    'email' => '',
                    'display_name' => $request->teacher,
                ];
            }

            return [
                'items' => $items,
                'total' => count($items),
                'teacher' => $teacherData,
            ];
        } catch (\Exception $e) {
            Log::error($e);

            return [
                'items' => [],
                'total' => 0,
                'teacher' => null,
            ];
        }
    }

    public static function sendTeacherClassReportEmail($request)
    {
        $reportData = static::getTeacherClassReport($request);
        $teacherName = $reportData['teacher']['display_name'] ?? ($request->teacher ?? 'Teacher');
        $recipientEmail = $request->email ?: ($reportData['teacher']['email'] ?? null);

        if (! $recipientEmail) {
            throw new \InvalidArgumentException('Recipient email address is required.');
        }

        $escape = static fn ($val): string => htmlspecialchars((string) ($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $subject = $request->subject ?: "Teacher Class Report - {$teacherName}";
        $totalRecords = (int) ($reportData['total'] ?? 0);

        $rawMessage = (string) ($request->message ?? '');
        if (trim($rawMessage) !== '') {
            $emailBody = preg_match('/<[a-z][\s\S]*>/i', $rawMessage)
                ? $rawMessage
                : nl2br($escape($rawMessage));
        } else {
            $emailBody = "<p>Please find attached the Teacher Class Report for <strong>{$escape($teacherName)}</strong>.</p>";
        }

        $churchId = method_exists($request, 'attributes') ? $request->attributes->get('churches_id') : null;
        $practice = PracticeConfiguration::when($churchId, fn ($q) => $q->where('churches_id', $churchId))->first()
            ?? PracticeConfiguration::first();
        $copyrightName = $practice?->copyright_name ?: "St. Valerie's Bray Enniskerry Partnership";

        $emailBody = EmailHelper::renderTemplate($emailBody, [
            'COPY_YEAR' => date('Y'),
            'COPYRIGT_NAME' => $copyrightName,
            'COPYRIGHT_NAME' => $copyrightName,
        ], $churchId);

        $rowsHtml = '';
        foreach ($reportData['items'] as $row) {
            $rowsHtml .= "<tr>
                <td style='padding:6px;border:1px solid #ddd;'>{$escape($row['no'] ?? '')}</td>
                <td style='padding:6px;border:1px solid #ddd;'>{$escape($row['child_name'] ?? '')}</td>
                <td style='padding:6px;border:1px solid #ddd;'>{$escape($row['father_name'] ?? '')}</td>
                <td style='padding:6px;border:1px solid #ddd;'>{$escape($row['mother_name'] ?? '')}</td>
                <td style='padding:6px;border:1px solid #ddd;'>{$escape($row['sacrament_type'] ?? '')}</td>
                <td style='padding:6px;border:1px solid #ddd;'>{$escape($row['baptism_status'] ?? '')}</td>
                <td style='padding:6px;border:1px solid #ddd;'>{$escape($row['payment_status'] ?? '')}</td>
                <td style='padding:6px;border:1px solid #ddd;'>{$escape($row['school'] ?? '')}</td>
                <td style='padding:6px;border:1px solid #ddd;'>{$escape($row['teacher'] ?? '')}</td>
                <td style='padding:6px;border:1px solid #ddd;'>{$escape($row['church'] ?? '')}</td>
            </tr>";
        }

        if ($rowsHtml === '') {
            $rowsHtml = "<tr><td colspan='10' style='padding:10px;border:1px solid #ddd;text-align:center;color:#666;'>No records found.</td></tr>";
        }

        $pdfHtml = "<!DOCTYPE html>
<html>
<head>
<meta charset='utf-8'>
<style>
    body { font-family: Helvetica, Arial, sans-serif; font-size: 11px; color: #222; }
    h2 { margin: 0 0 6px 0; color: #0f4a3c; }
    p.meta { margin: 0 0 12px 0; font-size: 11px; color: #444; }
    table { width: 100%; border-collapse: collapse; font-size: 10px; }
    th { background-color: #0f4a3c; color: #ffffff; text-align: left; padding: 6px; border: 1px solid #0f4a3c; }
    td { padding: 6px; border: 1px solid #ddd; vertical-align: top; }
</style>
</head>
<body>
    <h2>Teacher Class Report</h2>
    <p class='meta'><strong>Teacher:</strong> {$escape($teacherName)} | <strong>Records:</strong> {$totalRecords}</p>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Child Name</th>
                <th>Father's Name</th>
                <th>Mother's Name</th>
                <th>Sacrament Type</th>
                <th>Baptism Status</th>
                <th>Payment Status</th>
                <th>School</th>
                <th>Teacher</th>
                <th>Church</th>
            </tr>
        </thead>
        <tbody>
            {$rowsHtml}
        </tbody>
    </table>
</body>
</html>";

        $tempDir = storage_path('app/temp');
        $safeTeacher = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $teacherName) ?: 'Teacher';
        $pdfPath = $tempDir.'/Teacher_Class_Report_'.trim($safeTeacher, '_').'_'.date('Y-m-d_His').'.pdf';

        SendMailJob::dispatchAfterResponse([
            'email' => $recipientEmail,
            'subject' => $subject,
            'content' => $emailBody,
            'pdf_html' => $pdfHtml,
            'pdf_path' => $pdfPath,
            'pdf_paper' => 'a4',
            'pdf_orientation' => 'landscape',
            'cleanup_attachments' => true,
        ]);

        return true;
    }

    // ponytail: School Class Report methods (Hierarchical Grouped Table)
    public static function getSchoolClassReportFormData($request)
    {
        try {
            $schools = SchoolList::withoutGlobalScopes()
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->orderBy('sort_order', 'asc')
                ->orderBy('name', 'asc')
                ->get(['id', 'name'])
                ->map(fn ($s) => ['id' => $s->id, 'name' => trim((string) $s->name)]);

            $teachers = TeacherList::withoutGlobalScopes()
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->whereNotNull('name')
                ->where('name', '!=', '')
                ->where('name', '!=', '&nbsp;')
                ->orderBy('sort_order', 'asc')
                ->orderBy('name', 'asc')
                ->get()
                ->map(function ($t) {
                    $cleanName = trim(html_entity_decode((string) $t->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $title = $t->title ? trim((string) $t->title).' ' : '';
                    $teacherFullName = trim($title.$cleanName);
                    $school = $t->school ? trim((string) $t->school) : '';
                    $label = $school ? "{$teacherFullName} ({$school})" : $teacherFullName;

                    return [
                        'id' => $t->id,
                        'title' => $t->title,
                        'name' => $cleanName,
                        'school' => $t->school,
                        'email' => $t->email,
                        'display_name' => $label,
                    ];
                });

            return [
                'schools' => $schools,
                'teachers' => $teachers,
                'sacraments' => ['All', 'First Holy Communion', 'Confirmation', 'Baptism'],
            ];
        } catch (\Exception $e) {
            Log::error($e);

            return [
                'schools' => [],
                'teachers' => [],
                'sacraments' => ['All', 'First Holy Communion', 'Confirmation', 'Baptism'],
            ];
        }
    }

    public static function buildSchoolClassReportQuery($request)
    {
        $qry = Child::select([
            'children.id',
            'children.uuid',
            'children.churches_id',
            'children.child_data',
            'children.status',
            'children.application_status_id',
            'children.email_type',
            'children.baptism_cert_verify_status',
            'children.baptism_cert_verified_at',
            'children.sacrament_notes',
            'children.created_at',
        ])->where('children.is_archived', false)
        ->with([
            'receipts' => function ($q) {
                $q->select('id', 'child_id', 'amount', 'base_amount', 'service_charge', 'payment_gateway', 'status');
            },
            'applicationStatus:application_status_id,application_status_name',
        ]);

        if (($request->school ?? null) && !in_array(strtolower(trim($request->school)), ['', 'all', 'select'])) {
            $school = addcslashes(trim($request->school), '%_\\');
            $qry->where(function ($q) use ($school) {
                $q->whereRaw("json_extract(children.child_data, '$.child_school') LIKE ?", ["%{$school}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.school_name') LIKE ?", ["%{$school}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.school') LIKE ?", ["%{$school}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.school_attends') LIKE ?", ["%{$school}%"]);
            });
        }

        if (($request->teacher ?? null) && !in_array(strtolower(trim($request->teacher)), ['', 'all', 'select'])) {
            $teacher = trim($request->teacher);
            $qry->where(function ($q) use ($teacher) {
                if (is_numeric($teacher)) {
                    $q->whereRaw("json_extract(children.child_data, '$.teacher_id') = ?", [(int) $teacher])
                        ->orWhereRaw("json_extract(children.child_data, '$.teacher_list_id') = ?", [(int) $teacher]);
                }
                $cleanTeacher = addcslashes(trim(preg_replace('/\s*\(.*?\)\s*$/', '', $teacher)), '%_\\');
                $q->orWhereRaw("json_extract(children.child_data, '$.child_teacher') LIKE ?", ["%{$cleanTeacher}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher_name') LIKE ?", ["%{$cleanTeacher}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher') LIKE ?", ["%{$cleanTeacher}%"])
                    ->orWhereRaw("json_extract(children.child_data, '$.teacher_name_other') LIKE ?", ["%{$cleanTeacher}%"]);
            });
        }

        if (($request->sacrament_type ?? null) && !in_array(strtolower(trim($request->sacrament_type)), ['', 'all', 'select'])) {
            $sacramentType = addcslashes(trim($request->sacrament_type), '%_\\');
            $qry->where(function ($q) use ($sacramentType) {
                $q->whereRaw("json_extract(children.child_data, '$.sacrament_type') LIKE ?", ["%{$sacramentType}%"])
                    ->orWhere('children.email_type', 'LIKE', "%{$sacramentType}%");
            });
        }

        return $qry->orderBy('children.id', 'asc');
    }

    public static function mapSchoolClassRow($child, int $index, $teachersList = null): array
    {
        $childData = is_array($child->child_data) ? $child->child_data : [];

        $childName = trim(($childData['candidate_first_name'] ?? $childData['child_firstname'] ?? '').' '.($childData['candidate_surname'] ?? $childData['candidate_last_name'] ?? $childData['child_surname'] ?? ''));
        if (!$childName) {
            $childName = $child->child_name ?? 'N/A';
        }

        // Sacrament type
        $rawSacrament = $childData['sacrament_type'] ?? $child->sacrament_type ?? $child->email_type ?? '';
        $sacramentType = SacramentType::resolveName($rawSacrament) ?? ucfirst($rawSacrament ?: 'N/A');

        // Teacher matching & formatting
        $teacherId = $childData['teacher_id'] ?? $childData['teacher_list_id'] ?? null;
        $teacherRaw = trim((string)($childData['child_teacher'] ?? $childData['teacher_name'] ?? $childData['teacher'] ?? $childData['teacher_name_other'] ?? ''));

        $matchedTeacher = null;
        if ($teachersList && $teachersList->isNotEmpty()) {
            if ($teacherId) {
                $matchedTeacher = $teachersList->firstWhere('id', (int) $teacherId);
            }
            if (!$matchedTeacher && $teacherRaw) {
                $cleanRaw = trim(preg_replace('/\s*\(.*?\)\s*$/', '', $teacherRaw));
                $matchedTeacher = $teachersList->first(function ($t) use ($cleanRaw, $teacherRaw) {
                    return stripos($t->name, $cleanRaw) !== false
                        || stripos($t->display_name ?? '', $teacherRaw) !== false
                        || stripos($teacherRaw, $t->name) !== false;
                });
            }
        }

        if ($matchedTeacher) {
            $cleanName = trim(html_entity_decode((string) $matchedTeacher->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $title = $matchedTeacher->title ? trim((string) $matchedTeacher->title).' ' : '';
            $teacherFullName = trim($title.$cleanName);
            $tSchool = $matchedTeacher->school ? trim((string) $matchedTeacher->school) : '';
            $teacherDisplay = $tSchool ? "{$teacherFullName} ({$tSchool})" : $teacherFullName;
        } else {
            $teacherDisplay = $teacherRaw ?: 'N/A';
        }

        // School
        $school = $childData['child_school']
            ?? $childData['school_name']
            ?? $childData['school']
            ?? $childData['school_attends']
            ?? ($matchedTeacher?->school ? explode(',', (string) $matchedTeacher->school)[0] : 'N/A');
        $school = trim((string) $school) ?: 'N/A';

        // CERT RECD: 'Yes' / 'No'
        $certStatus = strtolower($child->baptism_cert_verify_status ?? '');
        $childStatus = strtoupper($child->status ?? '');
        $hasCertFile = !empty($childData['baptism_certificate_file']) || !empty($childData['baptism_certificate']);
        $isCertRecd = ($certStatus === 'accepted' || $childStatus === 'APPROVED' || $childStatus === 'COMPLETED' || $hasCertFile || !empty($child->baptism_cert_verified_at) || strtolower((string)($childData['cert_recd'] ?? '')) === 'yes' || strtolower((string)($childData['is_baptism_cert_received'] ?? '')) === 'yes');
        $certRecd = $isCertRecd ? 'Yes' : 'No';

        // Payment status
        $summary = method_exists($child, 'paymentSummary') ? $child->paymentSummary() : ['status' => 'not_paid'];
        $paymentStatus = match ($summary['status'] ?? 'not_paid') {
            'paid' => 'Full Paid',
            'partial' => 'Partial',
            default => 'Not Paid',
        };

        // COMMENTS
        $comments = trim((string)(
            $childData['comments']
            ?? $childData['comment']
            ?? $childData['reject_reason']
            ?? $childData['rejection_reason']
            ?? $childData['notes']
            ?? $child->sacrament_notes
            ?? ''
        ));

        return [
            'id' => $child->id,
            'uuid' => $child->uuid,
            'child_name' => $childName,
            'school' => $school,
            'teacher' => $teacherDisplay,
            'sacrament_type' => $sacramentType,
            'cert_recd' => $certRecd,
            'payment_status' => $paymentStatus,
            'comments' => $comments,
        ];
    }

    public static function getSchoolClassReport($request)
    {
        try {
            $teachers = TeacherList::withoutGlobalScopes()
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->get();

            $children = static::buildSchoolClassReportQuery($request)->get();

            $items = [];
            $index = 1;
            foreach ($children as $child) {
                $items[] = static::mapSchoolClassRow($child, $index++, $teachers);
            }

            return [
                'items' => $items,
                'total' => count($items),
            ];
        } catch (\Exception $e) {
            Log::error($e);

            return [
                'items' => [],
                'total' => 0,
            ];
        }
    }

}
