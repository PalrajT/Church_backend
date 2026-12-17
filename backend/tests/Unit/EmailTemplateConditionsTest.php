<?php

namespace Tests\Unit;

use App\Enums\ChildStatus;
use App\Enums\EmailTemplateRef;
use App\Events\Child\ChildStatusChanged;
use App\Events\Receipt\ReceiptIssued;
use App\Listeners\Child\SendStatusChangedNotification;
use App\Listeners\Payment\SendReceiptEmailNotification;
use App\Models\Child\Child;
use App\Models\Child\Receipt;
use App\Services\Email\EmailService;
use PHPUnit\Framework\TestCase;

class EmailTemplateConditionsTest extends TestCase
{
    /**
     * Verify all 10 Email Template Legends match the expected enum references.
     */
    public function test_email_template_legends_match_enum_definitions(): void
    {
        $legends = [
            'ETMPL 003' => EmailTemplateRef::PaymentReceipt->value, // payment link
            'ETMPL 006' => EmailTemplateRef::DataConfirmationFHC->value, // Registration Confirmation mail with pdf for Non-Catholic school
            'ETMPL 009' => EmailTemplateRef::DataConfirmationConf->value, // Registration Confirmation mail with pdf for Catholic school
            'ETMPL 128' => EmailTemplateRef::ContributionInvoice->value, // payment receipt
            'ETMPL 172' => EmailTemplateRef::SacramentalRegistration21->value, // certificate first time reject
            'ETMPL 173' => EmailTemplateRef::SacramentalRegistration22->value, // certificate second time reject
            'ETMPL 180' => EmailTemplateRef::AssignedForm41->value, // Enrolment Form
            'ETMPL 183' => EmailTemplateRef::ContributionDeclined->value, // Contribution pay later means
            'ETMPL 184' => EmailTemplateRef::DataConfEnniskerry->value, // Registration Confirmation mail for Enniskerry Parish Church
            'ETMPL 185' => EmailTemplateRef::BaptCertRecieved->value, // baptism certificate re-submit thank you
        ];

        foreach ($legends as $refCode => $enumValue) {
            $this->assertSame($refCode, $enumValue);
        }
    }

    /**
     * ETMPL 184: Registration Confirmation mail for Enniskerry Parish Church
     */
    public function test_enniskerry_parish_resolves_to_etmpl_184(): void
    {
        $childData = [
            'parish' => 'Enniskerry Parish',
            'sacrament_type' => 'Confirmation',
        ];

        $template = ChildStatus::Completed->templateRef($childData);
        $this->assertSame(EmailTemplateRef::DataConfEnniskerry, $template);
        $this->assertSame('ETMPL 184', $template->value);
    }

    /**
     * ETMPL 006: Registration Confirmation mail with pdf for Non-Catholic school
     */
    public function test_non_catholic_school_resolves_to_etmpl_006(): void
    {
        $childData = [
            'parish' => 'St. Peter Parish',
            'school_name' => "St. Andrew's National School",
            'school_type' => 'Non-Catholic School',
            'sacrament_type' => 'First Holy Communion',
        ];

        $template = ChildStatus::Completed->templateRef($childData);
        $this->assertSame(EmailTemplateRef::DataConfirmationFHC, $template);
        $this->assertSame('ETMPL 006', $template->value);
    }

    /**
     * ETMPL 009: Registration Confirmation mail with pdf for Catholic school
     */
    public function test_catholic_school_resolves_to_etmpl_009(): void
    {
        $childData = [
            'parish' => "St. Peter's Parish",
            'school_name' => "St. Peter's School",
            'sacrament_type' => 'Confirmation',
        ];

        $template = ChildStatus::Completed->templateRef($childData);
        $this->assertSame(EmailTemplateRef::DataConfirmationConf, $template);
        $this->assertSame('ETMPL 009', $template->value);
    }

    /**
     * ETMPL 172: certificate first time reject (Sent status)
     */
    public function test_first_time_certificate_reject_resolves_to_etmpl_172(): void
    {
        $childData = [
            'sacrament_type' => 'Confirmation',
            'baptism_cert_rejected_at' => '2026-10-07T10:00:00Z',
        ];

        $template = ChildStatus::Sent->templateRef($childData);
        $this->assertSame(EmailTemplateRef::SacramentalRegistration21, $template);
        $this->assertSame('ETMPL 172', $template->value);
    }

    /**
     * ETMPL 173: certificate second time reject (Resent status)
     */
    public function test_second_time_certificate_reject_resolves_to_etmpl_173(): void
    {
        $childData = [
            'sacrament_type' => 'Confirmation',
            'baptism_cert_rejected_at' => '2026-10-07T12:00:00Z',
        ];

        $template = ChildStatus::Resent->templateRef($childData);
        $this->assertSame(EmailTemplateRef::SacramentalRegistration22, $template);
        $this->assertSame('ETMPL 173', $template->value);
    }

    /**
     * ETMPL 185: baptism certificate re-submit thank you
     */
    public function test_baptism_certificate_resubmit_resolves_to_etmpl_185(): void
    {
        $childData = [
            'sacrament_type' => 'Confirmation',
            'parish' => "St. Peter's Parish",
            'baptism_cert_reentry_submitted_at' => '2026-10-07T12:30:00Z',
        ];

        $template = ChildStatus::Completed->templateRef($childData);
        $this->assertSame(EmailTemplateRef::BaptCertRecieved, $template);
        $this->assertSame('ETMPL 185', $template->value);
    }

    /**
     * SENT without a cert reject fires no certificate email.
     */
    public function test_sent_without_certificate_reject_returns_null(): void
    {
        $this->assertNull(ChildStatus::Sent->templateRef([
            'sacrament_type' => 'Confirmation',
        ]));
    }

    /**
     * RESENT without a cert reject fires no certificate email.
     */
    public function test_resent_without_certificate_reject_returns_null(): void
    {
        $this->assertNull(ChildStatus::Resent->templateRef([
            'sacrament_type' => 'Confirmation',
        ]));
    }

    /**
     * ETMPL 185 fires on Completed when the record still carries the reject
     * that triggered the re-upload (reentry flag not required).
     */
    public function test_completed_after_reject_returns_etmpl_185(): void
    {
        $template = ChildStatus::Completed->templateRef([
            'sacrament_type' => 'Confirmation',
            'parish' => "St. Peter's Parish",
            'baptism_cert_rejected_at' => '2026-10-07T10:00:00Z',
        ]);
        $this->assertSame(EmailTemplateRef::BaptCertRecieved, $template);
    }

    /**
     * Registration forms post the picked school as `church` (no school_name),
     * so 006/009 must split on the school list from that field.
     */
    public function test_church_field_splits_006_and_009_by_school_list(): void
    {
        $nonCatholic = ChildStatus::Completed->templateRef([
            'sacrament_type' => 'Confirmation',
            'parish' => 'Holy Redeemer Parish',
            'church' => 'St. Andrews School',
        ]);
        $this->assertSame(EmailTemplateRef::DataConfirmationFHC, $nonCatholic);

        $catholic = ChildStatus::Completed->templateRef([
            'sacrament_type' => 'Confirmation',
            'parish' => 'Holy Redeemer Parish',
            'church' => 'St. Cronans School',
        ]);
        $this->assertSame(EmailTemplateRef::DataConfirmationConf, $catholic);
    }

    /**
     * Enniskerry resolves from `church` alone when `parish` is absent.
     */
    public function test_church_enniskerry_without_parish_resolves_to_etmpl_184(): void
    {
        $template = ChildStatus::Completed->templateRef([
            'sacrament_type' => 'Confirmation',
            'church' => 'Enniskerry-Parish',
        ]);
        $this->assertSame(EmailTemplateRef::DataConfEnniskerry, $template);
    }

    public function test_render_template_escapes_untrusted_text_and_preserves_buttons(): void
    {
        $reflection = new \ReflectionClass(\App\Services\Email\EmailService::class);
        $method = $reflection->getMethod('renderTemplate');

        $template = '<p>Hello {{STUDENT_NAME}}</p>{{REGISTER_NOW_BUTTON}}';
        $variables = [
            'STUDENT_NAME' => 'John <script>alert("xss")</script> & Sons',
            'REGISTER_NOW_BUTTON' => '<a href="https://example.com" class="btn">Register</a>',
        ];

        $rendered = $method->invoke(null, $template, $variables, null);

        // Student name should have tags escaped
        $this->assertStringContainsString('John &lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt; &amp; Sons', $rendered);
        $this->assertStringNotContainsString('<script>', $rendered);

        // Button should remain raw HTML
        $this->assertStringContainsString('<a href="https://example.com" class="btn">Register</a>', $rendered);
    }
}
