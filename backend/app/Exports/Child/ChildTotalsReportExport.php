<?php

namespace App\Exports\Child;

// ponytail: Dependency-free report export class compatible with streamDownload and CSV/Excel
class ChildTotalsReportExport
{
    protected $rows;

    public function __construct($rows)
    {
        $this->rows = $rows;
    }

    public function collection()
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return [
            'Year',
            'Sacrament Type',
            'Name of School',
            'Total Children',
        ];
    }

    public function map($row): array
    {
        return [
            $row->report_year ?? '',
            $row->sacrament_type ?? 'N/A',
            $row->school_name ?? 'N/A',
            (int) ($row->total_children ?? 0),
        ];
    }
}
