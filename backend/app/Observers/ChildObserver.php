<?php

namespace App\Observers;

use App\Enums\ChildStatus;
use App\Enums\EnrolmentFormStatus;
use App\Events\Child\ChildStatusChanged;
use App\Models\Child\Child;
use App\Models\Child\Receipt;
use App\Models\Payment\PaymentIntent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ChildObserver
{
    public function creating(Child $child): void
    {
        if (empty($child->uuid)) {
            $child->uuid = Str::uuid()->toString();
        }

        if (! empty($child->application_status_id)) {
            $mapped = ChildStatus::fromMasterId((int) $child->application_status_id);
            if ($mapped) {
                $child->status = $mapped->value;
            } elseif ((int) $child->application_status_id === 1) {
                $child->status = 'INCOMPLETE';
            }
        } elseif (! empty($child->status)) {
            $child->application_status_id = ChildStatus::masterIdFor($child->status);
        } else {
            $child->application_status_id = ChildStatus::NotSent->masterId();
            $child->status = ChildStatus::NotSent->value;
        }

        // Pay Later registrations automatically enter the Enrolment Form workflow
        if (empty($child->enrolment_form_status) && ! empty($child->child_data)) {
            $data = is_array($child->child_data) ? $child->child_data : [];
            $choice = strtolower(trim((string) ($data['payment_choice'] ?? $data['volunter_contribute'] ?? $data['voluntary_contribute'] ?? '')));
            if (in_array($choice, ['later', 'pay later', 'no'], true) || $child->contribution_status === 'scheduled') {
                $child->enrolment_form_status = EnrolmentFormStatus::NotSent->value;
            }
        }

        // Fallback: generate idempotency_key if not already set by service layer
        if (empty($child->idempotency_key) && ! empty($child->child_data)) {
            $data = is_array($child->child_data) ? $child->child_data : [];
            $firstName = strtolower(trim($data['candidate_first_name'] ?? $data['first_name'] ?? ''));
            $surname = strtolower(trim($data['candidate_surname'] ?? $data['surname'] ?? $data['candidate_last_name'] ?? ''));
            $sacramentType = strtolower(trim($data['sacrament_type'] ?? ''));
            $dob = strtolower(trim($data['date_of_birth'] ?? ''));
            $churchId = $child->churches_id ?? ($data['churches_id'] ?? null);

            if ($firstName && $surname) {
                $child->idempotency_key = hash('sha256', implode('|', [
                    $churchId ?? '',
                    $firstName,
                    $surname,
                    $sacramentType,
                    $dob,
                ]));
            }
        }
    }

    public function created(Child $child): void
    {
        $childData = is_array($child->child_data) ? $child->child_data : [];

        // A wiped/re-inserted children table reuses ids: detach any payment rows
        // that predate this record so they are never counted against it.
        Receipt::where('child_id', $child->id)
            ->where('created_at', '<', $child->created_at)
            ->update(['child_id' => null]);
        PaymentIntent::where('child_id', $child->id)
            ->where('created_at', '<', $child->created_at)
            ->update(['child_id' => null]);

        // Set email_type based on sacrament type
        if (empty($child->email_type)) {
            $rawSacrament = $childData['sacrament_type'] ?? $child->sacrament_type ?? '';
            $child->email_type = \App\Enums\SacramentType::resolve($rawSacrament)?->emailType() ?? (strtolower(trim((string) $rawSacrament)) ?: 'general');
            $child->saveQuietly();
        }

        // Skip email for Quick Add (ref_no set)
        if (! empty($childData['ref_no'])) {
            Log::info('Skipping email for Quick Add', ['child_id' => $child->id]);

            return;
        }

        // Submission confirmation (ETMPL 006/009, chosen by parish): fires for
        // every completed registration form — Entire (NOT_SENT), auto-approved
        // or Baptism. Send only: the status was already written by the caller.
        $currentStatus = $child->status;
        if (! empty($child->completed_at) || $currentStatus === ChildStatus::Completed->value) {
            DB::afterCommit(function () use ($child, $currentStatus) {
                try {
                    event(new ChildStatusChanged(
                        $child,
                        ChildStatus::NotSent->value,
                        ChildStatus::Completed->value,
                        updateStatus: false,
                    ));
                    Log::info("Child created with {$currentStatus} status — confirmation dispatched", ['child_id' => $child->id]);
                } catch (\Exception $e) {
                    Log::warning('Confirmation email dispatch failed during child creation', [
                        'child_id' => $child->id,
                        'status' => $currentStatus,
                        'error' => $e->getMessage(),
                    ]);
                }
            });

            return;
        }

        // Incomplete registration form (draft) awaiting the registration link mail.
        if ($currentStatus === ChildStatus::NotSent->value) {
            DB::afterCommit(function () use ($child, $currentStatus) {
                try {
                    event(new ChildStatusChanged($child, $currentStatus, ChildStatus::Sent->value));
                    Log::info('Child created → email dispatch initiated', ['child_id' => $child->id, 'old_status' => $currentStatus]);
                } catch (\Exception $e) {
                    // Email sending failure should not prevent child creation
                    Log::warning('Email dispatch failed during child creation, continuing', [
                        'child_id' => $child->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            });
        }
    }

    public function saving(Child $child): void
    {
        if ($child->isDirty('application_status_id') && ! empty($child->application_status_id)) {
            $mapped = ChildStatus::fromMasterId((int) $child->application_status_id);
            if ($mapped) {
                $child->status = $mapped->value;
            } elseif ((int) $child->application_status_id === 1) {
                $child->status = 'INCOMPLETE';
            }
        } elseif ($child->isDirty('status') && ctype_digit(trim((string) $child->status))) {
            $masterId = (int) trim((string) $child->status);
            $child->application_status_id = $masterId;
            $mapped = ChildStatus::fromMasterId($masterId);
            if ($mapped) {
                $child->status = $mapped->value;
            } elseif ($masterId === 1) {
                $child->status = 'INCOMPLETE';
            }
        } elseif ($child->isDirty('status') || empty($child->application_status_id)) {
            $child->application_status_id = ChildStatus::masterIdFor($child->status);
        }
    }

    public function updated(Child $child): void
    {
        // Status changes are now tracked via ChildStatusChanged events
    }

    public function deleted(Child $child): void
    {
        Log::info('Child record soft deleted', ['child_id' => $child->id]);
        $child->receipts()->delete();
    }
}
