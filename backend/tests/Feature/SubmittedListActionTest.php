<?php

namespace Tests\Feature;

use App\Jobs\SendMailJob;
use App\Models\Child\Child;
use App\Models\Child\Tray\SubmittedList;
use App\Services\Registration\SubmittedListService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubmittedListActionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Disabled: writes data to the database.');
        Bus::fake([SendMailJob::class]);

        if (! class_exists(\App\Models\Child\Tray\Child::class)) {
            class_alias(Child::class, \App\Models\Child\Tray\Child::class);
        }
    }

    protected function createChildWithEmail(): Child
    {
        return Child::create([
            'child_data' => [
                'email_address' => 'test@example.com',
                'candidate_first_name' => 'John',
                'candidate_last_name' => 'Doe',
            ],
            'status' => 'NOT_SENT',
        ]);
    }

    protected function createSubmittedList(Child $child, string $status): SubmittedList
    {
        return SubmittedList::create([
            'child_id' => $child->id,
            'uuid' => Str::uuid()->toString(),
            'email_type' => 'baptism',
            'status' => $status,
            'child_data' => $child->child_data,
        ]);
    }

    // ── APPROVE TESTS ─────────────────────────────────────────────

    public function test_approve_from_sent_succeeds()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_SENT);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'approve',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $this->assertEquals(SubmittedList::STATUS_APPROVED, $submitted->status);
        $this->assertNotNull($submitted->approved_at);
    }

    public function test_approve_from_resent_succeeds()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_RESENT);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'approve',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $this->assertEquals(SubmittedList::STATUS_APPROVED, $submitted->status);
    }

    public function test_approve_from_completed_succeeds()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_COMPLETED);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'approve',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $this->assertEquals(SubmittedList::STATUS_APPROVED, $submitted->status);
    }

    public function test_approve_from_approved_fails()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_APPROVED);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'approve',
            'user' => null,
        ];

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Cannot approve from status: APPROVED');
        $service->performAction($request);
    }

    // ── COMPLETE TESTS ────────────────────────────────────────────

    public function test_complete_from_resent_succeeds()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_RESENT);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'complete',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $this->assertEquals(SubmittedList::STATUS_COMPLETED, $submitted->status);
        $this->assertNotNull($submitted->completed_at);
    }

    public function test_complete_from_not_sent_fails()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_NOT_SENT);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'complete',
            'user' => null,
        ];

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Cannot complete from status: NOT_SENT');
        $service->performAction($request);
    }

    public function test_complete_from_sent_fails()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_SENT);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'complete',
            'user' => null,
        ];

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Cannot complete from status: SENT');
        $service->performAction($request);
    }

    // ── REJECT TESTS ──────────────────────────────────────────────

    public function test_reject_non_cert_sacrament_resets_to_not_sent()
    {
        $child = $this->createChildWithEmail();
        $child->child_data['sacrament_type'] = 'Marriage';
        $child->save();

        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_SENT);
        $submitted->child_data['sacrament_type'] = 'Marriage';
        $submitted->save();

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'reject',
            'reject_reason' => 'Incorrect information',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $this->assertEquals(SubmittedList::STATUS_NOT_SENT, $submitted->status);
    }

    public function test_reject_fhc_keeps_sent_and_marks_cert_rejected()
    {
        $child = $this->createChildWithEmail();
        $child->child_data['sacrament_type'] = 'First Holy Communion';
        $child->status = SubmittedList::STATUS_SENT;
        $child->save();

        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_SENT);
        $submitted->child_data['sacrament_type'] = 'First Holy Communion';
        $submitted->save();

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'reject',
            'reject_reason' => 'Blurry certificate',
            'current_tab' => 'sent',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $child->refresh();
        $this->assertEquals(SubmittedList::STATUS_SENT, $submitted->status);
        $this->assertEquals('rejected', $child->baptism_cert_verify_status);
        $this->assertNotNull($child->baptism_cert_verified_at);
    }

    public function test_reject_completed_tab_sets_resent()
    {
        $child = $this->createChildWithEmail();
        $child->child_data['sacrament_type'] = 'Confirmation';
        $child->status = SubmittedList::STATUS_COMPLETED;
        $child->save();

        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_COMPLETED);
        $submitted->child_data['sacrament_type'] = 'Confirmation';
        $submitted->save();

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'reject',
            'reject_reason' => 'Name mismatch',
            'current_tab' => 'completed',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $child->refresh();
        $this->assertEquals(SubmittedList::STATUS_RESENT, $submitted->status);
        $this->assertEquals('rejected', $child->baptism_cert_verify_status);
    }

    public function test_reject_baptism_from_sent_stays_sent()
    {
        $child = $this->createChildWithEmail();
        $child->child_data['sacrament_type'] = 'Baptism';
        $child->status = SubmittedList::STATUS_SENT;
        $child->save();

        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_SENT);
        $submitted->child_data['sacrament_type'] = 'Baptism';
        $submitted->save();

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'reject',
            'reject_reason' => 'Wrong certificate',
            'current_tab' => 'sent',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $child->refresh();
        $this->assertEquals(SubmittedList::STATUS_SENT, $submitted->status);
        $this->assertEquals('rejected', $child->baptism_cert_verify_status);
        $this->assertEquals(
            'Wrong certificate',
            $child->child_data['baptism_cert_rejection_reason'] ?? null
        );
    }

    // ── UPDATE-STATUS TESTS ───────────────────────────────────────

    public function test_update_status_valid_transition_succeeds()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_COMPLETED);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'update-status',
            'status' => SubmittedList::STATUS_NOT_SENT,
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $this->assertEquals(SubmittedList::STATUS_NOT_SENT, $submitted->status);
    }

    public function test_update_status_invalid_transition_fails()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_APPROVED);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'update-status',
            'status' => SubmittedList::STATUS_SENT,
            'user' => null,
        ];

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Invalid status transition from APPROVED to SENT');
        $service->performAction($request);
    }

    // ── ARCHIVE TESTS ─────────────────────────────────────────────

    public function test_archive_toggles_is_archived()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_SENT);
        $this->assertFalse($submitted->is_archived);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'archive',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $this->assertTrue($submitted->is_archived);
    }

    public function test_archive_toggle_back()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_SENT);
        $submitted->is_archived = true;
        $submitted->save();

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'archive',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $this->assertFalse($submitted->is_archived);
    }

    // ── VALIDATION TESTS ──────────────────────────────────────────

    public function test_unknown_action_rejects()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_SENT);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'invalid_action',
            'user' => null,
        ];

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Unknown action: invalid_action');
        $service->performAction($request);
    }

    public function test_nonexistent_uuid_rejects()
    {
        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => 'nonexistent-uuid-12345',
            'action' => 'approve',
            'user' => null,
        ];

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Registration not found.');
        $service->performAction($request);
    }

    // ── IDEMPOTENCY TESTS ─────────────────────────────────────────

    public function test_approve_already_approved_throws()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_APPROVED);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'approve',
            'user' => null,
        ];

        $this->expectException(\Exception::class);
        $service->performAction($request);

        $submitted->refresh();
        $this->assertEquals(SubmittedList::STATUS_APPROVED, $submitted->status);
    }

    // ── SEND-EMAIL VIA ACTION TESTS ───────────────────────────────

    public function test_send_email_via_action_from_not_sent()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_NOT_SENT);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'send-email',
            'subject' => 'Welcome',
            'content' => 'Your registration has been received.',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $this->assertEquals(SubmittedList::STATUS_SENT, $submitted->status);
    }
}
