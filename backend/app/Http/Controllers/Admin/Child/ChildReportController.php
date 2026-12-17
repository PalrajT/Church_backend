<?php

namespace App\Http\Controllers\Admin\Child;

use App\Exports\Child\ChildExportReport;
use App\Exports\Child\ChildNameListExport;
use App\Exports\Child\ChildTotalsReportExport;
use App\Exports\Child\SchoolClassReportExport;
use App\Exports\Child\TeacherClassReportExport;
use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Child\ChildReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ChildReportController extends Controller
{
    // ponytail: Stream CSV export with UTF-8 BOM so Excel & spreadsheet apps open it directly without broken PHPExcel dependency
    private function downloadExport($export, string $fileName)
    {
        $csvFileName = preg_replace('/\.xlsx?$/i', '.csv', $fileName);
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$csvFileName}\"",
        ];

        return response()->streamDownload(function () use ($export) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $export->headings());
            foreach ($export->collection() as $item) {
                fputcsv($out, $export->map($item));
            }
            fclose($out);
        }, $csvFileName, $headers);
    }

    public function childExportReport(Request $request)
    {
        try {
            if (!$request->filled('sacrament_type') || in_array(strtolower(trim($request->sacrament_type)), ['', 'all', 'select'])) {
                return ApiResponse::send(203, null, 'Filter must be applied to view report.');
            }

            $children = ChildReport::getChildExportReport($request);

            $fileName = 'child_export_report_'.now()->format('Y-m-d_H-i-s').'.csv';

            return $this->downloadExport(new ChildExportReport($children), $fileName);
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to export report.');
        }
    }

    public function childExportReportFormData(Request $request)
    {
        try {
            $data = ChildReport::getChildExportReportFormData($request);

            return ApiResponse::send(200, $data, 'Form data retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to retrieve form data.');
        }
    }

    public function childExportReportView(Request $request)
    {
        try {
            if (!$request->filled('sacrament_type') || in_array(strtolower(trim($request->sacrament_type)), ['', 'all', 'select'])) {
                return ApiResponse::send(203, null, 'Filter must be applied to view report.');
            }

            $data = ChildReport::getChildExportReportView($request);

            return ApiResponse::send(200, $data, 'Child report retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to get child report.');
        }
    }

    public function childNameList(Request $request)
    {
        try {
            $children = ChildReport::getChildNameList($request);

            $fileName = 'child_name_list_'.now()->format('Y-m-d_H-i-s').'.csv';

            return $this->downloadExport(new ChildNameListExport($children), $fileName);
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to export report.');
        }
    }

    public function childNameListView(Request $request)
    {
        try {
            $data = ChildReport::getChildNameListView($request);

            return ApiResponse::send(200, $data, 'Child name list report retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to get child name list report.');
        }
    }

    public function childTotalsReport(Request $request)
    {
        try {
            $rows = ChildReport::getChildTotalsReport($request);

            $fileName = 'child_totals_report_'.now()->format('Y-m-d_H-i-s').'.csv';

            return $this->downloadExport(new ChildTotalsReportExport($rows), $fileName);
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to export report.');
        }
    }

    public function childTotalsReportView(Request $request)
    {
        try {
            $data = ChildReport::getChildTotalsReportView($request);

            return ApiResponse::send(200, $data, 'Child totals report retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to get child totals report.');
        }
    }

    public function childExportReportCount(Request $request)
    {
        try {
            if ($request->has('page') || $request->has('limit')) {
                $response = ChildReport::getChildExportReportPaginated($request);

                return ApiResponse::send(200, $response, 'Report data retrieved successfully.');
            }

            $count = ChildReport::getChildReportCount($request);

            return ApiResponse::send(200, ['count' => $count], 'Report count retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to get report count.');
        }
    }

    public function childNameListCount(Request $request)
    {
        try {
            if ($request->has('page') || $request->has('limit')) {
                $response = ChildReport::getChildNameListPaginated($request);

                return ApiResponse::send(200, $response, 'Report data retrieved successfully.');
            }

            $count = ChildReport::getChildReportCount($request);

            return ApiResponse::send(200, ['count' => $count], 'Report count retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to get report count.');
        }
    }

    public function teacherClassReportFormData(Request $request)
    {
        try {
            $data = ChildReport::getTeacherClassReportFormData($request);

            return ApiResponse::send(200, $data, 'Form data retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to retrieve form data.');
        }
    }

    public function teacherClassReport(Request $request)
    {
        try {
            $report = ChildReport::getTeacherClassReport($request);

            return ApiResponse::send(200, $report, 'Teacher class report retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to get teacher class report.');
        }
    }

    public function teacherClassReportExport(Request $request)
    {
        try {
            $report = ChildReport::getTeacherClassReport($request);
            $teacherSlug = preg_replace('/[^a-zA-Z0-9_-]/', '_', $report['teacher']['name'] ?? 'teacher');
            $fileName = "teacher_class_report_{$teacherSlug}_".now()->format('Y-m-d_H-i-s').'.csv';

            return $this->downloadExport(new TeacherClassReportExport($report['items']), $fileName);
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to export report.');
        }
    }

    public function teacherClassReportEmail(Request $request)
    {
        try {
            ChildReport::sendTeacherClassReportEmail($request);

            return ApiResponse::send(200, null, 'Report sent via email successfully.');
        } catch (\InvalidArgumentException $e) {
            return ApiResponse::send(203, null, $e->getMessage());
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to send report email.');
        }
    }

    // ponytail: School Class Report endpoints
    public function schoolClassReportFormData(Request $request)
    {
        try {
            $data = ChildReport::getSchoolClassReportFormData($request);

            return ApiResponse::send(200, $data, 'Form data retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to retrieve form data.');
        }
    }

    public function schoolClassReport(Request $request)
    {
        try {
            $report = ChildReport::getSchoolClassReport($request);

            return ApiResponse::send(200, $report, 'School class report retrieved successfully.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to get school class report.');
        }
    }

    public function schoolClassReportExport(Request $request)
    {
        try {
            $report = ChildReport::getSchoolClassReport($request);
            $fileName = 'school_class_report_'.now()->format('Y-m-d_H-i-s').'.csv';

            return $this->downloadExport(new SchoolClassReportExport($report['items']), $fileName);
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(203, null, 'Failed to export report.');
        }
    }
}
