<?php

namespace App\Exports\Child;

// ponytail: Dependency-free report export class compatible with streamDownload and CSV/Excel
class SchoolClassReportExport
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
            'School',
            'Teacher',
            'Sacrament Type',
            'Child Name',
            'CERT RECD',
            'Payment Status',
            'COMMENTS',
        ];
    }

    public function map($row): array
    {
        $row = (array) $row;

        return [
            $row['school'] ?? 'N/A',
            $row['teacher'] ?? 'N/A',
            $row['sacrament_type'] ?? 'N/A',
            $row['child_name'] ?? 'N/A',
            $row['cert_recd'] ?? 'No',
            $row['payment_status'] ?? 'Not Paid',
            $row['comments'] ?? '',
        ];
    }
}

