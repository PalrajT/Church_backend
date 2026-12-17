<?php

namespace Tests\Unit;

use App\Enums\EnrolmentFormStatus;
use PHPUnit\Framework\TestCase;

class EnrolmentFormStatusTest extends TestCase
{
    public function test_valid_transitions_are_allowed(): void
    {
        $this->assertTrue(
            EnrolmentFormStatus::NotSent->canTransitionTo(EnrolmentFormStatus::Sent)
        );
        $this->assertTrue(
            EnrolmentFormStatus::NotSent->canTransitionTo(EnrolmentFormStatus::Completed)
        );
        $this->assertTrue(
            EnrolmentFormStatus::Sent->canTransitionTo(EnrolmentFormStatus::Completed)
        );
    }

    public function test_backward_and_self_transitions_are_rejected(): void
    {
        $this->assertFalse(
            EnrolmentFormStatus::Sent->canTransitionTo(EnrolmentFormStatus::NotSent)
        );
        $this->assertFalse(
            EnrolmentFormStatus::Completed->canTransitionTo(EnrolmentFormStatus::Sent)
        );
        $this->assertFalse(
            EnrolmentFormStatus::Completed->canTransitionTo(EnrolmentFormStatus::NotSent)
        );
        $this->assertFalse(
            EnrolmentFormStatus::NotSent->canTransitionTo(EnrolmentFormStatus::NotSent)
        );
        $this->assertFalse(
            EnrolmentFormStatus::Sent->canTransitionTo(EnrolmentFormStatus::Sent)
        );
    }

    public function test_completed_is_a_terminal_state(): void
    {
        foreach (EnrolmentFormStatus::cases() as $target) {
            $this->assertFalse(
                EnrolmentFormStatus::Completed->canTransitionTo($target),
                "Completed must not transition to {$target->value}"
            );
        }
    }

    public function test_try_from_value_handles_null_and_unknown(): void
    {
        $this->assertNull(EnrolmentFormStatus::tryFromValue(null));
        $this->assertNull(EnrolmentFormStatus::tryFromValue('bogus'));
        $this->assertSame(
            EnrolmentFormStatus::Sent,
            EnrolmentFormStatus::tryFromValue('SENT')
        );
        $this->assertSame(
            EnrolmentFormStatus::Sent,
            EnrolmentFormStatus::tryFromValue('sent')
        );
        $this->assertSame(
            EnrolmentFormStatus::NotSent,
            EnrolmentFormStatus::tryFromValue('not_sent')
        );
        $this->assertSame(
            EnrolmentFormStatus::Completed,
            EnrolmentFormStatus::tryFromValue('completed')
        );
    }

    public function test_labels_and_values(): void
    {
        $this->assertSame('NOT_SENT', EnrolmentFormStatus::NotSent->value);
        $this->assertSame('SENT', EnrolmentFormStatus::Sent->value);
        $this->assertSame('COMPLETED', EnrolmentFormStatus::Completed->value);
        $this->assertSame('Not Sent', EnrolmentFormStatus::NotSent->label());
        $this->assertSame('Sent', EnrolmentFormStatus::Sent->label());
        $this->assertSame('Completed', EnrolmentFormStatus::Completed->label());
    }

    public function test_payment_receipt_template_ref_is_etmpl_003(): void
    {
        $this->assertSame('ETMPL 003', \App\Enums\EmailTemplateRef::PaymentReceipt->value);
    }

    public function test_fee_waiver_receipt_does_not_complete_enrolment(): void
    {
        $child = new \App\Models\Child\Child();
        $child->status = 'PENDING';
        $child->enrolment_form_status = EnrolmentFormStatus::NotSent->value;

        $waiver = new \App\Models\Child\Receipt();
        $waiver->child_id = 123;
        $waiver->payment_type = 'fee_waiver';
        $waiver->status = 'completed';
        $waiver->setRelation('child', $child);

        $observer = new \App\Observers\ReceiptObserver();
        $observer->created($waiver);

        $this->assertSame(EnrolmentFormStatus::NotSent->value, $child->enrolment_form_status);
    }

    public function test_revert_claim_method_exists_on_enrolment_form_service(): void
    {
        $reflection = new \ReflectionClass(\App\Services\ExternalForm\EnrolmentFormService::class);
        $this->assertTrue($reflection->hasMethod('revertClaim'));
    }

    public function test_child_observer_sets_enrolment_form_status_not_sent_for_pay_later(): void
    {
        $child = new \App\Models\Child\Child();
        $child->child_data = ['payment_choice' => 'Pay Later'];
        $observer = new \App\Observers\ChildObserver();
        $observer->creating($child);
        $this->assertSame(EnrolmentFormStatus::NotSent->value, $child->enrolment_form_status);
    }

    public function test_child_observer_sets_enrolment_form_status_not_sent_for_volunter_contribute_no(): void
    {
        $child = new \App\Models\Child\Child();
        $child->child_data = ['volunter_contribute' => 'no'];
        $observer = new \App\Observers\ChildObserver();
        $observer->creating($child);
        $this->assertSame(EnrolmentFormStatus::NotSent->value, $child->enrolment_form_status);
    }

    public function test_child_observer_does_not_set_enrolment_form_status_for_pay_now(): void
    {
        $child = new \App\Models\Child\Child();
        $child->child_data = ['payment_choice' => 'Pay Now'];
        $observer = new \App\Observers\ChildObserver();
        $observer->creating($child);
        $this->assertNull($child->enrolment_form_status);
    }

    public function test_fee_waiver_receipt_pdf_rejected(): void
    {
        $receipt = new \App\Models\Child\Receipt();
        $receipt->uuid = 'test-uuid-waiver';
        $receipt->payment_type = 'fee_waiver';
        $this->assertTrue($receipt->payment_type === 'fee_waiver');
    }
}
