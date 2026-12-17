<?php

namespace App\Http\Controllers\Public;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Settings\BaptismChurchList;
use App\Models\Settings\ChurchFormConfig;
use App\Models\Settings\Configuration;
use App\Models\Settings\FormOptionMaster;
use App\Models\Settings\SchoolList;
use App\Models\Settings\TeacherList;
use App\Models\System\Church;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LookupController extends Controller
{
    public function schools(Request $request)
    {
        try {
            $query = SchoolList::withoutGlobalScopes()
                ->where('status', 'active');

            if ($request->churches_id) {
                $query->where(function ($q) use ($request) {
                    $q->where('churches_id', $request->churches_id)
                        ->orWhereNull('churches_id');
                });
            }

            $schools = $query->orderBy('sort_order', 'asc')
                ->orderBy('name', 'asc')
                ->get(['id', 'name', 'status', 'registration_fees', 'churches_id']);

            return ApiResponse::send(200, $schools, 'Active schools retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    public function serviceCharge(Request $request)
    {
        try {
            $query = Configuration::withoutGlobalScopes();
            $config = null;

            if ($request->churches_id) {
                $config = (clone $query)->where('churches_id', $request->churches_id)
                    ->where(function ($q) {
                        $q->where('type', 'Service Charges')
                            ->orWhere('type', 'like', '%service%')
                            ->orWhere('type', 'like', '%charge%');
                    })
                    ->first();

                if (! $config) {
                    $config = (clone $query)->where('churches_id', $request->churches_id)->first();
                }
            }

            if (! $config) {
                $config = (clone $query)
                    ->where(function ($q) {
                        $q->where('type', 'Service Charges')
                            ->orWhere('type', 'like', '%service%')
                            ->orWhere('type', 'like', '%charge%');
                    })
                    ->first();
            }

            if (! $config) {
                $config = Configuration::withoutGlobalScopes()->first();
            }

            $value = $config ? (float) ($config->value ?? 0) : 5.0;
            $type = $config ? ($config->percentage_amount ?? 'amount') : 'amount';

            $result = [
                'enabled' => $value > 0,
                'type' => $type,
                'value' => $value,
            ];

            return ApiResponse::send(200, $result, 'Service charge configuration retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    public function baptismChurches(Request $request)
    {
        try {
            $churches = $this->getBaptismChurchesForParish(
                $request->churches_id ? (int) $request->churches_id : null,
                $request->parish_name,
                $request->church_name,
                $request->parish
            );

            return ApiResponse::send(200, $churches, 'Active baptism churches retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    /**
     * Get active baptism churches mapped to a specific parish / church.
     */
    public function getBaptismChurchesForParish(?int $churchId = null, ?string $parishName = null, ?string $churchName = null, ?string $parish = null)
    {
        $searchTerms = array_values(array_filter([
            $parishName,
            $parish,
            $churchName,
        ]));

        if ($churchId) {
            $churchModel = Church::findConfig($churchId);
            if ($churchModel) {
                $searchTerms[] = $churchModel->name;
                $searchTerms[] = $churchModel->slug;
            }
        }

        // Detect target church from terms or churchId
        $target = null;
        foreach ($searchTerms as $term) {
            $lower = strtolower($term);
            if (str_contains($lower, 'enniskerry')) {
                $target = 'enniskerry';
                break;
            }
            if (str_contains($lower, 'peter')) {
                $target = 'peter';
                break;
            }
            if (str_contains($lower, 'fergal')) {
                $target = 'fergal';
                break;
            }
            if (str_contains($lower, 'redeemer')) {
                $target = 'redeemer';
                break;
            }
        }

        if (! $target && $churchId) {
            if ($churchId === 1) $target = 'enniskerry';
            elseif ($churchId === 2) $target = 'peter';
            elseif ($churchId === 3) $target = 'fergal';
            elseif ($churchId === 4) $target = 'redeemer';
        }

        $query = BaptismChurchList::withoutGlobalScopes()->where('status', 'active');

        if ($target === 'enniskerry') {
            $query->where(function ($q) {
                $q->where('church_name', 'like', '%Enniskerry%')
                  ->orWhereRaw("FIND_IN_SET('1', REPLACE(COALESCE(churches_id, ''), ' ', '')) > 0")
                  ->orWhere('church_name', 'Other');
            });
        } elseif ($target === 'peter') {
            $query->where(function ($q) {
                $q->where('church_name', 'like', '%Peter%')
                  ->orWhere('church_name', 'like', "%St. Peter's%")
                  ->orWhereRaw("FIND_IN_SET('2', REPLACE(COALESCE(churches_id, ''), ' ', '')) > 0")
                  ->orWhere('church_name', 'Other');
            });
        } elseif ($target === 'fergal') {
            $query->where(function ($q) {
                $q->where('church_name', 'like', '%Fergal%')
                  ->orWhereRaw("FIND_IN_SET('3', REPLACE(COALESCE(churches_id, ''), ' ', '')) > 0")
                  ->orWhere('church_name', 'Other');
            });
        } elseif ($target === 'redeemer') {
            $query->where(function ($q) {
                $q->where('church_name', 'like', '%Redeemer%')
                  ->orWhereRaw("FIND_IN_SET('4', REPLACE(COALESCE(churches_id, ''), ' ', '')) > 0")
                  ->orWhere('church_name', 'Other');
            });
        } elseif (count($searchTerms) > 0) {
            $query->where(function ($q) use ($searchTerms, $churchId) {
                foreach ($searchTerms as $term) {
                    $q->orWhere('church_name', 'like', "%{$term}%");
                }
                if ($churchId) {
                    $q->orWhereRaw("FIND_IN_SET(?, REPLACE(COALESCE(churches_id, ''), ' ', '')) > 0", [(string) $churchId]);
                }
            });
        } elseif ($churchId) {
            $query->where(function ($q) use ($churchId) {
                $q->whereRaw("FIND_IN_SET(?, REPLACE(COALESCE(churches_id, ''), ' ', '')) > 0", [(string) $churchId])
                  ->orWhereNull('churches_id');
            });
        }

        // Always put "Other" last, and sort by sort_order ASC, church_name ASC
        return $query->orderByRaw("CASE WHEN LOWER(TRIM(church_name)) = 'other' THEN 1 ELSE 0 END ASC, sort_order ASC, church_name ASC")
            ->get(['id', 'church_name as name', 'church_name', 'status', 'sort_order', 'churches_id']);
    }

    /**
     * POST /api/v1/public/lookup/form-data
     *
     * Batch endpoint: returns all form options (School, Teacher, Church) + form config
     * in a single response. Reduces 4 HTTP requests to 1 on registration form mount.
     */
    public function formData(Request $request)
    {
        try {
            $request->validate([
                'churches_id' => 'nullable|integer',
                'school_list_id' => 'nullable|integer',
                'school_name' => 'nullable|string',
                'church_name' => 'nullable|string',
                'parish_name' => 'nullable|string',
                'parish' => 'nullable|string',
                'sacrament' => 'required',
            ]);

            $sharedParams = [
                'churches_id' => $request->churches_id,
                'school_list_id' => $request->school_list_id,
                'school_name' => $request->school_name,
                'church_name' => $request->church_name,
                'parish_name' => $request->parish_name,
                'parish' => $request->parish,
                'sacrament' => $request->sacrament,
            ];

            $questionTypes = ['School', 'Teacher', 'Church'];
            $results = [];

            foreach ($questionTypes as $type) {
                if ($type === 'Church') {
                    $baptismChurches = $this->getBaptismChurchesForParish(
                        $request->churches_id ? (int) $request->churches_id : null,
                        $request->parish_name,
                        $request->church_name,
                        $request->parish
                    );
                    $results['church'] = $baptismChurches->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'name' => $item->name,
                            'custom_name' => $item->name,
                            'status' => $item->status,
                            'sort_order' => $item->sort_order,
                            'other_option' => strtolower(trim($item->name)) === 'other',
                        ];
                    })->values()->all();
                } else {
                    $fakeRequest = new Request(array_merge($sharedParams, [
                        'question_type' => $type,
                    ]));
                    $response = $this->formOptions($fakeRequest);
                    $results[strtolower($type)] = $response->getData()->data ?? [];
                }
            }

            $resolvedSacramentEnum = \App\Enums\SacramentType::resolve($request->sacrament);
            $configSacrament = $resolvedSacramentEnum?->code()
                ?? (strtolower($request->sacrament) === 'baptism' ? 'Baptism' : ($request->sacrament === 'confirmation' ? 'confirmation' : 'fhc'));
            $configRequest = new Request([
                'church_name' => $request->parish_name ?? $request->church_name ?? '',
                'sacrament' => $configSacrament,
            ]);
            $configResponse = $this->formConfig($configRequest);
            $results['form_config'] = $configResponse->getData()->data ?? null;
            $results['sacrament_types'] = \App\Enums\SacramentType::options();

            return ApiResponse::send(200, $results, 'Form data retrieved successfully.');
        } catch (ValidationException $e) {
            return ApiResponse::send(422, $e->errors(), 'Validation failed.', true);
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    /**
     * POST /api/v1/public/lookup/form-options
     *
     * Return linked schools/teachers/churches for a given church via FormOptionMaster.
     * Accepts churches_id, church_name, parish_name, sacrament, and question_type.
     */
    public function formOptions(Request $request)
    {
        try {
            $request->validate([
                'churches_id' => 'nullable|integer',
                'school_list_id' => 'nullable|integer',
                'school_name' => 'nullable|string',
                'church_name' => 'nullable|string',
                'parish_name' => 'nullable|string',
                'parish' => 'nullable|string',
                'sacrament' => 'required',
                'question_type' => 'required|string|in:School,Teacher,Church',
            ]);

            if ($request->question_type === 'Church') {
                $baptismChurches = $this->getBaptismChurchesForParish(
                    $request->churches_id ? (int) $request->churches_id : null,
                    $request->parish_name,
                    $request->church_name,
                    $request->parish
                );
                $churchResults = $baptismChurches->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'name' => $item->name,
                        'custom_name' => $item->name,
                        'status' => $item->status,
                        'sort_order' => $item->sort_order,
                        'other_option' => strtolower(trim($item->name)) === 'other',
                    ];
                })->values()->all();

                return ApiResponse::send(200, $churchResults, 'Baptism church options retrieved successfully.');
            }

            $churchId = $request->churches_id ? (int) $request->churches_id : null;

            // Collect search candidates from parish_name, parish, and church_name
            $searchCandidates = array_values(array_filter([
                $request->parish_name,
                $request->parish,
                $request->church_name,
            ]));

            // Step 1: Resolve churches_id from static Church config
            if (! $churchId && count($searchCandidates) > 0) {
                $church = Church::resolveChurch($searchCandidates);
                if ($church) {
                    $churchId = $church->id;
                }
            }

            // Step 2: Resolve school_list_id (explicit ID, or by school_name / church_name)
            $schoolListId = $request->school_list_id ? (int) $request->school_list_id : null;
            if (! $schoolListId) {
                $schoolCandidate = $request->school_name ?: $request->church_name;
                if ($schoolCandidate) {
                    $resolvedSchool = SchoolList::resolveSchool($schoolCandidate, $churchId);
                    if ($resolvedSchool) {
                        $schoolListId = (int) $resolvedSchool->id;
                        if (! $churchId && $resolvedSchool->churches_id) {
                            $churchId = (int) $resolvedSchool->churches_id;
                        }
                    }
                }
            }

            $sacramentTypeEnum = \App\Enums\SacramentType::resolve($request->sacrament);
            $sacramentVals = array_values(array_unique(array_filter([
                $sacramentTypeEnum?->id(),
                $sacramentTypeEnum?->value,
                $request->sacrament,
                is_numeric($request->sacrament) ? (int) $request->sacrament : null,
            ])));

            // If requesting mapped schools for this church & sacrament
            if ($request->question_type === 'School') {
                $mappedSchoolIds = FormOptionMaster::withoutGlobalScopes()
                    ->where('status', 'active')
                    ->whereIn('sacrament', $sacramentVals)
                    ->whereNotNull('school_list_id')
                    ->when($churchId, function ($q) use ($churchId) {
                        $q->where(function ($sub) use ($churchId) {
                            $sub->where('churches_id', $churchId)
                                ->orWhereNull('churches_id');
                        });
                    })
                    ->orderBy('sort_order', 'asc')
                    ->pluck('school_list_id')
                    ->unique()
                    ->values()
                    ->all();

                $schoolQuery = SchoolList::withoutGlobalScopes()->where('status', 'active');
                if (! empty($mappedSchoolIds)) {
                    $schoolQuery->whereIn('id', $mappedSchoolIds);
                } elseif ($churchId) {
                    $schoolQuery->where(function ($q) use ($churchId) {
                        $q->where('churches_id', $churchId)->orWhereNull('churches_id');
                    });
                }

                $schools = $schoolQuery->orderBy('sort_order', 'asc')
                    ->orderBy('name', 'asc')
                    ->get(['id', 'name', 'status', 'registration_fees', 'sort_order', 'churches_id']);

                $schoolResults = $schools->map(function ($school) {
                    return [
                        'id' => $school->id,
                        'school_list_id' => $school->id,
                        'name' => $school->name,
                        'custom_name' => $school->name,
                        'registration_fees' => $school->registration_fees,
                        'status' => $school->status,
                        'sort_order' => $school->sort_order ?? 0,
                        'other_option' => false,
                        'home_schooled' => false,
                    ];
                })->values();

                return ApiResponse::send(200, $schoolResults, 'School options retrieved successfully.');
            }

            // Step 3: Find FormOptionMaster for Teacher mapping
            $master = null;

            // 3a. Exact church + school match
            if ($churchId && $schoolListId) {
                $master = FormOptionMaster::withoutGlobalScopes()
                    ->where('churches_id', $churchId)
                    ->where('school_list_id', $schoolListId)
                    ->whereIn('sacrament', $sacramentVals)
                    ->where('status', 'active')
                    ->first();
            }

            // 3b. School match with global church (churches_id IS NULL) or any church
            if (! $master && $schoolListId) {
                $master = FormOptionMaster::withoutGlobalScopes()
                    ->whereNull('churches_id')
                    ->where('school_list_id', $schoolListId)
                    ->whereIn('sacrament', $sacramentVals)
                    ->where('status', 'active')
                    ->first()
                    ?? FormOptionMaster::withoutGlobalScopes()
                        ->where('school_list_id', $schoolListId)
                        ->whereIn('sacrament', $sacramentVals)
                        ->where('status', 'active')
                        ->first();
            }

            // 3c. Church-wide default (school_list_id IS NULL)
            if (! $master && $churchId) {
                $master = FormOptionMaster::withoutGlobalScopes()
                    ->where('churches_id', $churchId)
                    ->whereNull('school_list_id')
                    ->whereIn('sacrament', $sacramentVals)
                    ->where('status', 'active')
                    ->first();
            }

            // 3d. Global default (churches_id IS NULL, school_list_id IS NULL)
            if (! $master) {
                $master = FormOptionMaster::withoutGlobalScopes()
                    ->whereNull('churches_id')
                    ->whereNull('school_list_id')
                    ->whereIn('sacrament', $sacramentVals)
                    ->where('status', 'active')
                    ->first();
            }

            // 3e. Legacy fallback when no school was specified: first active mapping for the church
            if (! $master && $churchId && ! $schoolListId) {
                $master = FormOptionMaster::withoutGlobalScopes()
                    ->where('churches_id', $churchId)
                    ->whereIn('sacrament', $sacramentVals)
                    ->where('status', 'active')
                    ->first();
            }

            // If master found, return its active mapped teachers
            if ($master) {
                $teacherIds = array_values(array_filter(array_map('intval', (array) ($master->teacher_list_id ?? []))));
                $teachers = empty($teacherIds)
                    ? collect()
                    : TeacherList::withoutGlobalScope('church')
                        ->whereIn('id', $teacherIds)
                        ->where('status', 'active')
                        ->orderBy('sort_order', 'asc')
                        ->get();

                $results = $teachers->map(function ($teacher) {
                    $title = $teacher->title ? trim((string) $teacher->title) : '';
                    $rawName = $teacher->name ?? '';
                    $teacherFullName = $rawName;
                    if ($title && ! str_starts_with(strtolower($rawName), strtolower($title))) {
                        $teacherFullName = "{$title} {$rawName}";
                    }

                    return [
                        'id' => $teacher->id,
                        'teacher_list_id' => $teacher->id,
                        'name' => $teacherFullName ?: $rawName,
                        'title' => $title,
                        'custom_name' => $teacherFullName ?: $rawName,
                        'other_option' => false,
                        'home_schooled' => false,
                        'sort_order' => $teacher->sort_order ?? 0,
                    ];
                })->values();

                return ApiResponse::send(200, $results, 'Form options retrieved successfully.');
            }

            // No FormOptionMaster configured for this church/sacrament — return empty
            return ApiResponse::send(200, [], 'No form options configured for this church/sacrament.');
        } catch (ValidationException $e) {
            return ApiResponse::send(422, $e->errors(), 'Validation failed.', true);
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    /**
     * POST /api/v1/public/lookup/form-config
     *
     * Return form configuration for a given church and sacrament type.
     * Falls back to defaults if no config exists.
     */
    public function formConfig(Request $request)
    {
        try {
            if ($request->has('sacrament')) {
                $resolvedCode = \App\Enums\SacramentType::resolve($request->sacrament)?->code() ?? strtolower((string) $request->sacrament);
                $request->merge(['sacrament' => $resolvedCode]);
            }

            $request->validate([
                'church_name' => 'required|string',
                'sacrament' => 'required|string|in:fhc,confirmation,baptism,Baptism',
            ]);

            // Resolve parish name to churches_id
            $churchId = null;
            $churchName = $request->church_name;
            if ($churchName) {
                $church = Church::resolveChurch($churchName);
                if ($church) {
                    $churchId = $church->id;
                }
            }

            $config = ChurchFormConfig::findBySacrament($request->sacrament, $churchId);

            if (! $config) {
                $defaults = ChurchFormConfig::defaults($request->sacrament);

                return ApiResponse::send(200, $defaults, 'Default form config returned.');
            }

            return ApiResponse::send(200, $config->toArray(), 'Form config retrieved successfully.');
        } catch (ValidationException $e) {
            return ApiResponse::send(422, $e->errors(), 'Validation failed.', true);
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    public function sacramentTypes(Request $request)
    {
        return ApiResponse::send(200, \App\Enums\SacramentType::options(), 'Sacrament types retrieved successfully.');
    }
}