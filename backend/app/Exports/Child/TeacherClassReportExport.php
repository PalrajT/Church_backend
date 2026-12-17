<?php

namespace App\Exports\Child;

// ponytail: Dependency-free report export class compatible with streamDownload and CSV/Excel
class TeacherClassReportExport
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
            'No',
            'Child Name',
            "Father's Name",
            "Mother's Name",
            'Sacrament Type',
            'Baptism Status',
            'Payment Status',
            'School',
            'Teacher',
            'Church',
        ];
    }

    public function map($row): array
    {
        $row = (array) $row;

        return [
            $row['no'] ?? '',
            $row['child_name'] ?? 'N/A',
            $row['father_name'] ?? 'N/A',
            $row['mother_name'] ?? 'N/A',
            $row['sacrament_type'] ?? 'N/A',
            $row['baptism_status'] ?? 'N/A',
            $row['payment_status'] ?? 'N/A',
            $row['school'] ?? 'N/A',
            $row['teacher'] ?? 'N/A',
            $row['church'] ?? 'N/A',
        ];
    }
}
