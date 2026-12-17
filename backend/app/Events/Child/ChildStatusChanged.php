<?php

namespace App\Events\Child;

use App\Models\Child\Child;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChildStatusChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Child $child,
        public string $oldStatus,
        public string $newStatus,
        // false = send the status mail only, the status itself is already
        // written by the caller (submission confirmation on register/resubmit).
        public bool $updateStatus = true,
    ) {}
}
