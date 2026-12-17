<?php

namespace App\Enums;

use App\Models\Settings\ChurchFormConfig;
use App\Models\Settings\SchoolList;
use App\Models\System\Church;

enum ChildStatus: string
{
    case NotSent = 'NOT_SENT';
    case Sent = 'SENT';
    case Resent = 'RESENT';
    case Completed = 'COMPLETED';
    case Approved = 'APPROVED';
    case Rejected = 'REJECTED';

    /**
     * Selector school -> parish, mirroring PARISHES in
     * church-frontend/src/components/registration/registration-type-selector.tsx
     * (case-insensitive exact match on the school string).
     */
    private const SCHOOL_PARISHES = [
        'st. peters school' => 'St. Peter\'s Parish',
        'ravenswell school' => 'St. Peter\'s Parish',
        'st. fergal\'s' => 'St. Fergal\'s Parish',
        'bray school project' => 'St. Fergal\'s Parish',
        'st. cronans' => 'Holy Redeemer Parish',
        'st. patricks' => 'Holy Redeemer Parish',
        'st. andrews' => 'Holy Redeemer Parish',
        'new court' => 'Holy Redeemer Parish',
        'st mary\'s and gerard\'s' => 'Enniskerry-Parish',
        'st machanogue\'s' => 'Enniskerry-Parish',
        'st patrick\'s' => 'Enniskerry-Parish',
    ];

    /**
     * Map ChildStatus enum to application_status_master.application_status_id.
     */
    public function masterId(): int
    {
        return match ($this) {
            self::NotSent => 2,
            self::Sent => 21,
            self::Resent => 22,
            self::Completed => 23,
            self::Approved => 5,
            self::Rejected => 6,
        };
    }

    /**
     * Resolve application_status_master.application_status_id from a numeric ID or string status.
     */
    public static function masterIdFor(int|string|null $status): int
    {
        $raw = trim((string) $status);
        if ($raw === '' || strtoupper($raw) === 'INCOMPLETE') {
            return 1;
        }
        if (ctype_digit($raw)) {
            return (int) $raw;
        }

        return self::tryFrom(strtoupper($raw))?->masterId() ?? 1;
    }

    /**
     * Resolve ChildStatus enum from application_status_master.application_status_id.
     */
    public static function fromMasterId(int $id): ?self
    {
        return match ($id) {
            2 => self::NotSent,
            21 => self::Sent,
            22 => self::Resent,
            23 => self::Completed,
            5 => self::Approved,
            6 => self::Rejected,
            default => null,
        };
    }

    /**
     * Lifecycle order — lower = earlier.
     * Used to enforce or query sequential transitions.
     */
    public function order(): int
    {
        return match ($this) {
            self::NotSent => 0,
            self::Sent => 1,
            self::Resent => 1, // same step as Sent (re-send)
            self::Completed => 2,
            self::Approved => 3,
            self::Rejected => 4,
        };
    }

    /**
     * Template ref_no mapped to each status.
     * Returns null for statuses that don't trigger an email.
     *
     * Per legends:
     *   - SENT + admin cert reject  -> ETMPL 172 (certificate first time reject)
     *   - RESENT + admin cert reject -> ETMPL 173 (certificate second time reject)
     *   - COMPLETED -> ETMPL 185 (cert re-submit) or ETMPL 006/009/184 by parish/school
     *
     * @param  array|null  $childData  Child data (rejection flags, parish, school)
     * @param  int|null  $churchId  Child church id, used to resolve the parish
     */
    public function templateRef(?array $childData = null, ?int $churchId = null): ?EmailTemplateRef
    {
        $childData = $childData ?? [];
        $certRejected = ! empty($childData['baptism_cert_rejected_at']);

        return match ($this) {
            self::Sent => $certRejected
                ? EmailTemplateRef::SacramentalRegistration21
                : null,
            self::Resent => $certRejected
                ? EmailTemplateRef::SacramentalRegistration22
                : null,
            self::Completed => $this->resolveCompletedTemplate($childData, $churchId),
            self::Approved => null,
            self::NotSent => null,
            self::Rejected => null,
        };
    }

    /**
     * Submission / completion template:
     * - Baptism certificate re-submitted after reject -> ETMPL 185 (BaptCertRecieved)
     * - Initial submission confirmation by parish:
     *     Holy Redeemer Parish                  -> ETMPL 006 (DataConfirmationFHC)
     *     Enniskerry Parish                     -> ETMPL 184 (DataConfEnniskerry)
     *     St. Peter's / St. Fergal's            -> ETMPL 009 (DataConfirmationConf)
     */
    private function resolveCompletedTemplate(?array $childData, ?int $churchId = null): ?EmailTemplateRef
    {
        $childData = $childData ?? [];

        // Baptism certificate re-submitted after an admin rejection:
        // either the re-entry submit timestamp was written, or the record
        // still carries the rejection that triggered the re-upload.
        if (! empty($childData['baptism_cert_reentry_submitted_at'])
            || ! empty($childData['baptism_cert_rejected_at'])) {
            return EmailTemplateRef::BaptCertRecieved;
        }

        return $this->resolveDataConfirmation($childData, $churchId);
    }

    /**
     * Submission-confirmation template, chosen as specified in email template legends:
     *   Enniskerry Parish Church              -> ETMPL 184 (Registration Confirmation mail with pdf for Enniskerry Parish Church)
     *   Non-Catholic School                   -> ETMPL 006 (Registration Confirmation mail with pdf for Non-Catholic school)
     *   Catholic School                       -> ETMPL 009 (Registration Confirmation mail with pdf for Catholic school)
     *
     * Applies to both FHC and Confirmation. Returns null when the parish
     * cannot be resolved — the confirmation mail is then skipped.
     */
    private function resolveDataConfirmation(?array $childData, ?int $churchId = null): ?EmailTemplateRef
    {
        $parish = $this->resolveParish($childData, $churchId);
        if ($parish === null) {
            return null;
        }

        // 1. Enniskerry Parish Church -> ETMPL 184
        if (stripos($parish, 'enniskerry') !== false) {
            return EmailTemplateRef::DataConfEnniskerry;
        }

        // 2. Non-Catholic School -> ETMPL 006
        if ($this->isNonCatholicSchool($childData)) {
            return EmailTemplateRef::DataConfirmationFHC;
        }

        // 3. Catholic School -> ETMPL 009
        if ($this->isCatholicSchool($childData)
            || stripos($parish, 'peter') !== false
            || stripos($parish, 'fergal') !== false) {
            return EmailTemplateRef::DataConfirmationConf;
        }

        // 4. Holy Redeemer fallback without explicit school
        if (stripos($parish, 'holy redeemer') !== false) {
            return EmailTemplateRef::DataConfirmationFHC;
        }

        return null;
    }

    /**
     * Determine if a school is a Non-Catholic school.
     * St. Andrew's School is the non-Catholic school in the parish group.
     */
    private function isNonCatholicSchool(?array $childData): bool
    {
        if (empty($childData)) {
            return false;
        }

        $schoolType = strtolower(trim((string) ($childData['school_type'] ?? '')));
        if ($schoolType === 'non-catholic school' || $schoolType === 'non-catholic') {
            return true;
        }

        // Registration forms post the selected school as `church`.
        $schoolName = strtolower(trim((string) (
            $childData['school_name']
            ?? $childData['child_school']
            ?? $childData['school']
            ?? $childData['church']
            ?? ''
        )));

        if ($schoolName !== '') {
            if (str_contains($schoolName, 'andrew') || str_contains($schoolName, 'non-catholic')) {
                return true;
            }

            try {
                $schoolRow = SchoolList::whereRaw('LOWER(name) = ?', [$schoolName])
                    ->orWhere('name', 'LIKE', '%'.$schoolName.'%')
                    ->first();

                if ($schoolRow && stripos($schoolRow->type, 'non-catholic') !== false) {
                    return true;
                }
            } catch (\Throwable) {
                // Ignore DB error if not connected in unit test
            }
        }

        return false;
    }

    /**
     * Determine if a school is a Catholic school.
     */
    private function isCatholicSchool(?array $childData): bool
    {
        if (empty($childData)) {
            return false;
        }

        $schoolType = strtolower(trim((string) ($childData['school_type'] ?? '')));
        if ($schoolType === 'catholic school' || $schoolType === 'catholic') {
            return true;
        }

        // Registration forms post the selected school as `church`.
        $schoolName = strtolower(trim((string) (
            $childData['school_name']
            ?? $childData['child_school']
            ?? $childData['school']
            ?? $childData['church']
            ?? ''
        )));

        if ($schoolName !== '') {
            $catholicKeywords = ['cronan', 'patrick', 'court', 'peter', 'ravenswell', 'fergal', 'bray school', 'machanogue', 'mary'];
            foreach ($catholicKeywords as $kw) {
                if (str_contains($schoolName, $kw)) {
                    return true;
                }
            }

            try {
                $schoolRow = SchoolList::whereRaw('LOWER(name) = ?', [$schoolName])
                    ->orWhere('name', 'LIKE', '%'.$schoolName.'%')
                    ->first();

                if ($schoolRow && stripos($schoolRow->type, 'non-catholic') === false) {
                    return true;
                }
            } catch (\Throwable) {
                // Ignore DB error if not connected in unit test
            }
        }

        return false;
    }

    /**
     * Resolve the registration parish from child_data, the child's church
     * row, or the school picked in the registration selector.
     */
    private function resolveParish(?array $childData, ?int $churchId): ?string
    {
        $childData = $childData ?? [];

        $parish = trim((string) ($childData['parish'] ?? ''));
        if ($parish !== '') {
            return $parish;
        }

        // Some rows only carry the parish in `church`.
        $church = trim((string) ($childData['church'] ?? ''));
        if ($church !== '' && stripos($church, 'parish') !== false) {
            return $church;
        }

        if ($churchId) {
            $churchRow = Church::findConfig($churchId);
            if ($churchRow?->name) {
                return $churchRow->name;
            }
        }

        // Selector school -> parish (mirrors PARISHES in registration-type-selector.tsx)
        foreach ([$church, $childData['child_school'] ?? '', $childData['school_name'] ?? ''] as $school) {
            $key = strtolower(trim((string) $school));
            if ($key !== '' && isset(self::SCHOOL_PARISHES[$key])) {
                return self::SCHOOL_PARISHES[$key];
            }
        }

        return null;
    }

    /**
     * Resolve submission status for a child registration.
     * Registrations without a baptism certificate requirement/question
     * are automatically set to APPROVED status on submit; registrations
     * awaiting a first baptism certificate check start as NOT_SENT (Entire)
     * and become COMPLETED once they are re-checked after a cert query.
     */
    public static function resolveSubmissionStatus(array $childData, ?int $churchId = null, ?string $sacramentType = null): string
    {
        // Outer-source registrations land in Pending (NOT_SENT) initially,
        // and move to Completed (COMPLETED) when re-submitted after a query/rejection.
        $wasQueried = ! empty($childData['baptism_cert_rejected_at'])
            || ! empty($childData['baptism_cert_reentry_submitted_at']);

        return $wasQueried ? self::Completed->value : self::NotSent->value;
    }
}
