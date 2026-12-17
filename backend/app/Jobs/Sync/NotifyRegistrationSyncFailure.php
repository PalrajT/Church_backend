<?php

namespace App\Jobs\Sync;

use App\Models\ExternalForm\ExternalForm;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotifyRegistrationSyncFailure implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $backoff = [60, 300];

    /**
     * @param  ExternalForm  $externalForm  The immutable snapshot that was saved
     * @param  string  $errorMessage  The error that prevented Child creation
     * @param  array  $childData  The form data that failed to sync
     */
    public function __construct(
        public ExternalForm $externalForm,
        public string $errorMessage,
        public array $childData = [],
    ) {}

    public function handle(): void
    {
        $adminEmail = config('app.admin_notification_email', config('mail.mailers.smtp.username'));

        if (! $adminEmail) {
            Log::error('No admin email configured for registration sync failure notification');

            return;
        }

        $childName = trim(($this->childData['candidate_first_name'] ?? '').' '.($this->childData['candidate_last_name'] ?? ''));
        $parish = $this->childData['parish'] ?? $this->childData['church'] ?? 'Unknown';
        $sacrament = $this->childData['sacrament_type'] ?? 'Unknown';

        $subject = "Registration Sync Failed - {$childName} ({$parish})";

        $body = "A registration failed to sync to the main database.\n\n";
        $body .= "Child: {$childName}\n";
        $body .= "Parish: {$parish}\n";
        $body .= "Sacrament: {$sacrament}\n";
        $body .= "Error: {$this->errorMessage}\n\n";
        $body .= "External Form ID: {$this->externalForm->id}\n";
        $body .= "Time: {$this->externalForm->created_at}\n\n";
        $body .= "The registration data is preserved in the external database.\n";
        $body .= "Please retry the sync from the admin panel or create the child record manually.\n";

        try {
            Mail::raw($body, function ($message) use ($adminEmail, $subject) {
                $message->to($adminEmail)
                    ->subject($subject);
            });

            Log::info('Registration sync failure notification sent', [
                'external_form_id' => $this->externalForm->id,
                'admin_email' => $adminEmail,
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to send registration sync failure notification', [
                'external_form_id' => $this->externalForm->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error('NotifyRegistrationSyncFailure failed permanently', [
            'external_form_id' => $this->externalForm->id,
            'error' => $e->getMessage(),
        ]);
    }
}
