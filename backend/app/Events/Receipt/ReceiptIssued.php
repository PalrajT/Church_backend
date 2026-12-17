<?php

namespace App\Events\Receipt;

use App\Models\Child\Child;
use App\Models\Child\Receipt;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ReceiptIssued
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Receipt $receipt,
        public Child $child
    ) {}
}
