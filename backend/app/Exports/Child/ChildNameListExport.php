<?php

namespace App\Exports\Child;

// ponytail: Dependency-free report export class compatible with streamDownload and CSV/Excel
class ChildNameListExport
{
    protected $children;

    protected int $index = 0;

    public function __construct($children)
    {
        $this->children = $children;
    }

    public function collection()
    {
        return $this->children;
    }

    public function headings(): array
    {
        return [
            'No',
            'First Name',
            'Surname',
            'Sacrament Type',
            'Name of School',
            'Payment Status',
            'Baptism Verification',
        ];
    }

    public function map($child): array
    {
        $this->index++;
        $childData = is_array($child->child_data) ? $child->child_data : [];

        $firstName = trim(($childData['candidate_first_name'] ?? $childData['child_firstname'] ?? ''));
        $surname = trim(($childData['candidate_surname'] ?? $childData['candidate_last_name'] ?? $childData['child_surname'] ?? ''));
        if (! $firstName && ! $surname) {
            $firstName = $child->child_name ?? 'N/A';
        }

        $rawSacrament = $childData['sacrament_type'] ?? $child->sacrament_type ?? $child->email_type ?? '';
        $sacramentType = \App\Enums\SacramentType::resolveName($rawSacrament, ucfirst($rawSacrament ?: 'N/A'));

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
            $this->index,
            $firstName ?: 'N/A',
            $surname ?: 'N/A',
            $sacramentType,
            $school ?: 'N/A',
            $paymentStatus,
            $baptismVerification,
        ];
    }
}
