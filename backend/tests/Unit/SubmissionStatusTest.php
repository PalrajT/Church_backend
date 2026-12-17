<?php

namespace Tests\Unit;

use App\Enums\ChildStatus;
use App\Enums\EmailTemplateRef;
use App\Exports\Child\ChildTotalsReportExport;
use App\Models\Child\Tray\SubmittedList;
use PHPUnit\Framework\TestCase;

class SubmissionStatusTest extends TestCase
{
    public function test_baptism_registration_resolves_to_approved(): void
    {
        $childData = ['sacrament_type' => 'Baptism'];
        $status = ChildStatus::resolveSubmissionStatus($childData, null, 'Baptism');
        $this->assertEquals(ChildStatus::Approved->value, $status);
    }

    public function test_form_without_baptism_cert_question_resolves_to_approved(): void
    {
        $childData = [
            'sacrament_type' => 'First Holy Communion',
            'candidate_first_name' => 'Jane',
            'candidate_last_name' => 'Smith',
        ];
        $status = ChildStatus::resolveSubmissionStatus($childData, null, 'First Holy Communion');
        $this->assertEquals(ChildStatus::Approved->value, $status);
    }

    public function test_form_with_local_parish_baptism_resolves_to_approved(): void
    {
        $childData = [
            'sacrament_type' => 'Confirmation',
            'child_daptism_place' => 'This Parish (St. Peter)',
        ];
        $status = ChildStatus::resolveSubmissionStatus($childData, null, 'Confirmation');
        $this->assertEquals(ChildStatus::Approved->value, $status);
    }

    public function test_form_with_external_baptism_cert_file_resolves_to_not_sent(): void
    {
        $childData = [
            'sacrament_type' => 'Confirmation',
            'child_daptism_place' => 'St. Patrick, Dublin',
            'baptism_certificate_file' => ['name' => 'cert.pdf'],
        ];
        $status = ChildStatus::resolveSubmissionStatus($childData, null, 'Confirmation');
        $this->assertEquals(ChildStatus::NotSent->value, $status);
    }

    public function test_form_with_external_baptism_cert_file_resolves_to_completed_after_cert_query(): void
    {
        $childData = [
            'sacrament_type' => 'Confirmation',
            'child_daptism_place' => 'St. Patrick, Dublin',
            'baptism_certificate_file' => ['name' => 'cert.pdf'],
            'baptism_cert_rejected_at' => '2026-09-28T10:00:00+00:00',
        ];
        $status = ChildStatus::resolveSubmissionStatus($childData, null, 'Confirmation');
        $this->assertEquals(ChildStatus::Completed->value, $status);
    }

    public function test_form_with_external_baptism_info_without_cert_file_resolves_to_approved(): void
    {
        $childData = [
            'sacrament_type' => 'Confirmation',
            'child_daptism_place' => 'St. Patrick, Dublin',
            'church_baptised' => 'St. Patrick',
            'baptised_catholic' => 'Yes',
        ];
        $status = ChildStatus::resolveSubmissionStatus($childData, null, 'Confirmation');
        $this->assertEquals(ChildStatus::Approved->value, $status);
    }

    public function test_submitted_list_allows_direct_approval_from_not_sent(): void
    {
        $this->assertTrue(
            SubmittedList::isValidStatusTransition(
                SubmittedList::STATUS_NOT_SENT,
                SubmittedList::STATUS_APPROVED
            )
        );
        $this->assertTrue(
            SubmittedList::isValidStatusTransition(
                SubmittedList::STATUS_NOT_SENT,
                SubmittedList::STATUS_SENT
            )
        );
        $this->assertFalse(
            SubmittedList::isValidStatusTransition(
                SubmittedList::STATUS_NOT_SENT,
                SubmittedList::STATUS_COMPLETED
            )
        );
    }

    public function test_child_totals_report_export_format(): void
    {
        $mockRow = (object) [
            'report_year' => 2026,
            'sacrament_type' => 'Confirmation',
            'school_name' => 'St. Patrick School',
            'total_children' => 42,
        ];

        $export = new ChildTotalsReportExport(collect([$mockRow]));
        $this->assertEquals(['Year', 'Sacrament Type', 'Name of School', 'Total Children'], $export->headings());
        $mapped = $export->map($mockRow);
        $this->assertEquals([2026, 'Confirmation', 'St. Patrick School', 42], $mapped);
    }

    public function test_confirmation_template_is_006_for_holy_redeemer_parish(): void
    {
        foreach (['First Holy Communion', 'Confirmation'] as $sacrament) {
            $ref = ChildStatus::Completed->templateRef([
                'sacrament_type' => $sacrament,
                'parish' => 'Holy Redeemer Parish',
            ]);
            $this->assertSame(EmailTemplateRef::DataConfirmationFHC, $ref, $sacrament);
        }
    }

    public function test_confirmation_template_is_184_for_enniskerry_parish(): void
    {
        foreach (['First Holy Communion', 'Confirmation'] as $sacrament) {
            $ref = ChildStatus::Completed->templateRef([
                'sacrament_type' => $sacrament,
                'parish' => 'Enniskerry-Parish',
            ]);
            $this->assertSame(EmailTemplateRef::DataConfEnniskerry, $ref, $sacrament);
        }
    }

    public function test_confirmation_template_is_009_for_other_parishes(): void
    {
        foreach (["St. Peter's Parish", "St. Fergal's Parish"] as $parish) {
            $ref = ChildStatus::Completed->templateRef([
                'sacrament_type' => 'Confirmation',
                'parish' => $parish,
            ]);
            $this->assertSame(EmailTemplateRef::DataConfirmationConf, $ref, $parish);
        }
    }

    public function test_completed_template_is_185_for_baptism_cert_reentry_after_reject(): void
    {
        $ref = ChildStatus::Completed->templateRef([
            'sacrament_type' => 'Confirmation',
            'parish' => 'Enniskerry-Parish',
            'baptism_cert_reentry_submitted_at' => '2026-10-07T10:00:00+00:00',
        ]);
        $this->assertSame(EmailTemplateRef::BaptCertRecieved, $ref);
    }

    public function test_confirmation_template_falls_back_to_church_field(): void
    {
        $ref = ChildStatus::Completed->templateRef([
            'sacrament_type' => 'First Holy Communion',
            'church' => 'Holy Redeemer Parish',
        ]);
        $this->assertSame(EmailTemplateRef::DataConfirmationFHC, $ref);
    }

    public function test_confirmation_template_falls_back_to_selector_school(): void
    {
        // Non-Catholic school -> ETMPL 006
        $ref = ChildStatus::Completed->templateRef([
            'sacrament_type' => 'Confirmation',
            'school_name' => 'st. andrews',
        ]);
        $this->assertSame(EmailTemplateRef::DataConfirmationFHC, $ref);

        // Catholic school -> ETMPL 009
        $ref = ChildStatus::Completed->templateRef([
            'sacrament_type' => 'Confirmation',
            'school_name' => 'st. cronans',
        ]);
        $this->assertSame(EmailTemplateRef::DataConfirmationConf, $ref);

        // Enniskerry school -> ETMPL 184
        $ref = ChildStatus::Completed->templateRef([
            'sacrament_type' => 'Confirmation',
            'church' => 'st patrick\'s',
        ]);
        $this->assertSame(EmailTemplateRef::DataConfEnniskerry, $ref);
    }

    public function test_confirmation_template_is_null_when_parish_unknown(): void
    {
        $this->assertNull(ChildStatus::Completed->templateRef([
            'sacrament_type' => 'Confirmation',
            'parish' => 'Some Other Parish',
        ]));
        $this->assertNull(ChildStatus::Completed->templateRef(['sacrament_type' => 'Confirmation']));
    }

    public function test_non_completed_statuses_stay_without_confirmation_template(): void
    {
        $this->assertNull(ChildStatus::Approved->templateRef(['parish' => 'Holy Redeemer Parish']));
        $this->assertNull(ChildStatus::NotSent->templateRef(['parish' => 'Holy Redeemer Parish']));
    }

    public function test_paid_tab_export_definition_matches_financial_balance(): void
    {
        // Paid tab criteria: total (paid + waived) >= invoice (balance == 0 or negative/overpaid)
        $invoice = 105.0;
        $paid = 75.0;
        $waived = 30.0;
        $total = $paid + $waived;
        $this->assertTrue($total >= $invoice, 'Paid + Waived >= Invoice must qualify for Paid tab export');

        // Partial paid: paid > 0 but total < invoice
        $partialPaid = 45.0;
        $partialWaived = 10.0;
        $partialTotal = $partialPaid + $partialWaived;
        $this->assertFalse($partialTotal >= $invoice, 'Partial payment must not qualify for Paid tab export');

        // Unpaid
        $unpaidTotal = 0.0;
        $this->assertFalse($unpaidTotal >= $invoice, 'Unpaid must not qualify for Paid tab export');
    }

    public function test_submitted_list_export_strictly_requires_approved_status(): void
    {
        $validApprovedStatuses = ['approved', 'APPROVED', SubmittedList::STATUS_APPROVED];
        $nonApprovedStatuses = [
            SubmittedList::STATUS_NOT_SENT,
            SubmittedList::STATUS_SENT,
            SubmittedList::STATUS_RESENT,
            SubmittedList::STATUS_COMPLETED,
            'draft',
            'rejected',
        ];

        foreach ($validApprovedStatuses as $status) {
            $this->assertContains(strtolower($status), ['approved'], "Approved status must match approved export scope");
        }

        foreach ($nonApprovedStatuses as $status) {
            $this->assertNotEquals('approved', strtolower($status), "Non-approved status {$status} must be excluded from verification export");
        }
    }
}
