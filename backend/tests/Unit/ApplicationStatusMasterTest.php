<?php

namespace Tests\Unit;

use App\Enums\ChildStatus;
use App\Models\Child\Child;
use App\Observers\ChildObserver;
use PHPUnit\Framework\TestCase;

class ApplicationStatusMasterTest extends TestCase
{
    public function test_child_status_maps_to_and_from_application_status_master_ids(): void
    {
        $expected = [
            2 => ChildStatus::NotSent,
            21 => ChildStatus::Sent,
            22 => ChildStatus::Resent,
            23 => ChildStatus::Completed,
            5 => ChildStatus::Approved,
            6 => ChildStatus::Rejected,
        ];

        foreach ($expected as $masterId => $enum) {
            $this->assertSame($masterId, $enum->masterId());
            $this->assertSame($masterId, ChildStatus::masterIdFor($enum->value));
            $this->assertSame($enum, ChildStatus::fromMasterId($masterId));
        }

        $this->assertSame(1, ChildStatus::masterIdFor('INCOMPLETE'));
        $this->assertSame(1, ChildStatus::masterIdFor(null));
        $this->assertNull(ChildStatus::fromMasterId(1));
    }

    public function test_child_observer_syncs_status_and_application_status_id(): void
    {
        $observer = new ChildObserver();

        $childFromStatus = new Child(['status' => ChildStatus::Sent->value]);
        $observer->saving($childFromStatus);
        $this->assertSame(21, $childFromStatus->application_status_id);

        $childFromMaster = new Child(['application_status_id' => 23]);
        $observer->saving($childFromMaster);
        $this->assertSame(ChildStatus::Completed->value, $childFromMaster->status);

        $childFromNumericStatus = new Child(['status' => 21]);
        $observer->saving($childFromNumericStatus);
        $this->assertSame(21, $childFromNumericStatus->application_status_id);
        $this->assertSame(ChildStatus::Sent->value, $childFromNumericStatus->status);
    }
}
