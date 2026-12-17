<?php

namespace App\Http\Requests\Admin\SubmittedList;

use Illuminate\Foundation\Http\FormRequest;

class ActionRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'uuid' => 'required|string|exists:children,uuid',
            'action' => 'required|string|in:approve,reject,complete,archive,send-email,update-status',
        ];

        return match ($this->action) {
            'update-status' => array_merge($rules, [
                'status' => 'required|string|in:NOT_SENT,SENT,RESENT,APPROVED,COMPLETED',
            ]),
            'reject' => array_merge($rules, [
                'reject_reason' => 'nullable|string|max:1000',
                'current_tab' => 'nullable|string|in:sent,completed',
            ]),
            'send-email' => array_merge($rules, [
                'subject' => 'nullable|string|max:255',
                'content' => 'nullable|string|max:200000',
                'ref_no' => 'nullable|string|max:50',
                'attachment_name' => 'nullable|string|max:255',
                'attachment_base64' => 'nullable|string',
            ]),
            default => $rules,
        };
    }

    public function messages(): array
    {
        return [
            'uuid.required' => 'Registration UUID is required.',
            'uuid.exists' => 'Registration not found.',
            'action.required' => 'Action is required.',
            'action.in' => 'Invalid action. Allowed actions: approve, reject, complete, archive, send-email, update-status.',
            'status.required' => 'Status is required for update-status action.',
            'status.in' => 'Invalid status. Allowed statuses: NOT_SENT, SENT, RESENT, APPROVED, COMPLETED.',
            'current_tab.in' => 'Current tab must be either "sent" or "completed".',
        ];
    }
}
