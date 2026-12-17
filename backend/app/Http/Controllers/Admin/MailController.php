<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Child\EmailLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MailController extends Controller
{
    public function send(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'to' => ['sometimes', 'nullable'],
                'child_id' => ['sometimes', 'integer', 'nullable'],
                'child_ids' => ['sometimes', 'array', 'nullable'],
                'teacher_ids' => ['sometimes', 'array', 'nullable'],
                'template_id' => ['sometimes', 'integer', 'nullable'],
                'ref_no' => ['sometimes', 'string', 'nullable'],
                'subject' => ['sometimes', 'string', 'nullable'],
                'content' => ['sometimes', 'string', 'nullable'],
                'attachments' => ['sometimes', 'array', 'nullable'],
                'action' => ['sometimes', 'string', 'nullable'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $response = EmailLog::sendMail($request);
            if ($response && ($response['success'] ?? false)) {
                return ApiResponse::send(200, $response, 'Email(s) queued for delivery.');
            }

            return ApiResponse::send(203, null, $response['error'] ?? 'Failed to queue email.');
        } catch (\Throwable $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }
}
