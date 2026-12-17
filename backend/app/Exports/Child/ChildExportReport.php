<?php

namespace App\Exports\Child;

// ponytail: Dependency-free report export class compatible with streamDownload and CSV/Excel
class ChildExportReport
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
            'Child Name',
            "Father's Name",
            "Mother's Name",
            'Sacrament Type',
            'Baptism Place',
            'School',
            'Teacher',
            'Phone',
            'Email',
        ];
    }

    public function map($child): array
    {
        $this->index++;
        $childData = is_array($child->child_data) ? $child->child_data : [];

        $childName = trim(($childData['candidate_first_name'] ?? $childData['child_firstname'] ?? '').' '.($childData['candidate_surname'] ?? $childData['candidate_last_name'] ?? $childData['child_surname'] ?? ''));
        if (! $childName) {
            $childName = $child->child_name ?? 'N/A';
        }

        $fatherName = trim(($childData['father_first_name'] ?? $childData['father_firstname'] ?? '').' '.($childData['father_surname'] ?? $childData['father_last_name'] ?? ''));
        $motherName = trim(($childData['mother_first_name'] ?? $childData['mother_firstname'] ?? '').' '.($childData['mother_surname'] ?? $childData['mother_last_name'] ?? ''));

        $rawSacrament = $childData['sacrament_type'] ?? $child->sacrament_type ?? $child->email_type ?? '';
        $sacramentType = \App\Enums\SacramentType::resolveName($rawSacrament, ucfirst($rawSacrament ?: 'N/A'));

        $baptismPlace = $childData['child_daptism_place']
            ?? $childData['baptised_parish']
            ?? $childData['church_baptised']
            ?? $childData['child_baptised_other']
            ?? $childData['baptism_place']
            ?? 'N/A';

        $school = $childData['child_school'] ?? $childData['school_name'] ?? $childData['school'] ?? $childData['school_attends'] ?? 'N/A';
        $teacher = $childData['child_teacher'] ?? $childData['teacher_name'] ?? $childData['teacher'] ?? $childData['teacher_name_other'] ?? 'N/A';
        $phone = $childData['mobile_number'] ?? $childData['moile_no'] ?? $childData['parent_mobile'] ?? $childData['mobile'] ?? $childData['phone'] ?? $childData['telephone'] ?? 'N/A';
        $email = $childData['email_id'] ?? $childData['email_address'] ?? $childData['parent_email'] ?? $childData['email'] ?? 'N/A';

        return [
            $this->index,
            $childName ?: 'N/A',
            $fatherName ?: 'N/A',
            $motherName ?: 'N/A',
            $sacramentType,
            $baptismPlace ?: 'N/A',
            $school ?: 'N/A',
            $teacher ?: 'N/A',
            $phone ?: 'N/A',
            $email ?: 'N/A',
        ];
    }
}
