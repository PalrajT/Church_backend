<?php

namespace Tests\Feature;

use App\Jobs\SendMailJob;
use App\Models\Child\Child;
use App\Models\Child\Tray\SubmittedList;
use App\Services\Registration\SubmittedListService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubmittedListServiceTest extends TestCase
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

    public function test_send_email_from_not_sent_changes_to_sent()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_NOT_SENT);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'send-email',
            'subject' => 'Test subject',
            'content' => 'Test content',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $this->assertEquals(SubmittedList::STATUS_SENT, $submitted->status);
        $this->assertNotNull($submitted->sent_at);
    }

    public function test_send_email_from_sent_changes_to_resent()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_SENT);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'send-email',
            'subject' => 'Test subject',
            'content' => 'Test content',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $this->assertEquals(SubmittedList::STATUS_RESENT, $submitted->status);
    }

    public function test_send_email_from_resent_stays_resent()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_RESENT);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'send-email',
            'subject' => 'Test subject',
            'content' => 'Test content',
            'user' => null,
        ];

        $result = $service->performAction($request);

        $this->assertNotNull($result);
        $submitted->refresh();
        $this->assertEquals(SubmittedList::STATUS_RESENT, $submitted->status);
    }

    public function test_send_email_from_approved_fails()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_APPROVED);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'send-email',
            'subject' => 'Test subject',
            'content' => 'Test content',
            'user' => null,
        ];

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Cannot send email from status: APPROVED');
        $service->performAction($request);
    }

    public function test_send_email_from_completed_fails()
    {
        $child = $this->createChildWithEmail();
        $submitted = $this->createSubmittedList($child, SubmittedList::STATUS_COMPLETED);

        $service = new SubmittedListService;
        $request = (object) [
            'uuid' => $submitted->uuid,
            'action' => 'send-email',
            'subject' => 'Test subject',
            'content' => 'Test content',
            'user' => null,
        ];

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Cannot send email from status: COMPLETED');
        $service->performAction($request);
    }
}
