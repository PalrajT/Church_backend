<?php

namespace App\Jobs\Pdf;

use App\Models\Child\Child;
use App\Models\Child\Receipt;
use App\Models\System\Church;
use App\Services\Email\EmailService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Throwable;

class GeneratePdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $backoff = [60, 300];

    public $timeout = 120;

    /**
     * @param  string  $type  'registration' or 'receipt'
     * @param  int  $childId  Child ID (required for registration, used for receipt lookup)
     * @param  string|null  $receiptUuid  Receipt UUID (only for receipt type)
     * @param  bool  $returnPath  If true, store path in cache for status polling
     */
    public function __construct(
        public string $type,
        public int $childId,
        public ?string $receiptUuid = null,
        public bool $returnPath = true,
    ) {}

    public function handle(): string
    {
        return match ($this->type) {
            'registration' => $this->generateRegistrationPdf(),
            'receipt' => $this->generateReceiptPdf(),
            default => throw new \InvalidArgumentException("Unknown PDF type: {$this->type}"),
        };
    }

    private function generateRegistrationPdf(): string
    {
        $child = Child::find($this->childId);
        if (! $child) {
            throw new \RuntimeException("Child not found: {$this->childId}");
        }

        $childData = is_array($child->child_data) ? $child->child_data : [];
        $sacramentType = $childData['sacrament_type'] ?? $childData['registration_type'] ?? 'First Holy Communion';
        $submittedDate = ! empty($child->created_at) ? $child->created_at->format('d/m/Y') : date('d/m/Y');

        if (! empty($childData['date_of_birth']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $childData['date_of_birth'])) {
            $childData['date_of_birth'] = date('d-m-Y', strtotime($childData['date_of_birth']));
        }
        if (! empty($childData['baptism_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $childData['baptism_date'])) {
            $childData['baptism_date'] = date('d-m-Y', strtotime($childData['baptism_date']));
        }

        $church = $child->church ?: ($child->churches_id ? Church::findConfig($child->churches_id) : null);
        if (! $church) {
            $parishName = $childData['parish'] ?? $childData['church'] ?? $childData['parish_church'] ?? null;
            if ($parishName) {
                $church = Church::resolveChurch($parishName);
            }
        }

        $churchSlug = $church ? Str::slug($church->slug ?: $church->name) : null;
        if (! $churchSlug && ! empty($childData['parish'])) {
            $churchSlug = Str::slug($childData['parish']);
        }

        $viewName = 'pdf.child-registration';
        if ($churchSlug) {
            $candidates = [
                "pdf.churches.{$churchSlug}",
                "pdf.child-registration-{$churchSlug}",
            ];
            foreach ($candidates as $candidate) {
                if (View::exists($candidate)) {
                    $viewName = $candidate;
                    break;
                }
            }
        }

        $pdf = Pdf::loadView($viewName, [
            'child_data' => $childData,
            'sacrament_type' => $sacramentType,
            'submitted_date' => $submittedDate,
            'church' => $church,
        ]);
        $pdf->setPaper('a4', 'portrait');

        $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $childData['candidate_first_name'] ?? 'Child');
        $regDir = storage_path("app/registrations/{$child->id}");
        $filename = "Registration_Form_{$safeName}.pdf";
        $path = "{$regDir}/{$filename}";

        if (! file_exists($regDir)) {
            mkdir($regDir, 0755, true);
        }

        // Atomic write: write to temp file first, then rename to prevent corrupted PDFs
        $tmpPath = $path.'.tmp.'.uniqid();
        file_put_contents($tmpPath, $pdf->output());
        rename($tmpPath, $path);

        Log::info('Registration PDF generated', [
            'child_id' => $this->childId,
            'path' => $path,
        ]);

        return $path;
    }

    private function generateReceiptPdf(): string
    {
        $receipt = Receipt::where('uuid', $this->receiptUuid)->first();
        if (! $receipt) {
            throw new \RuntimeException("Receipt not found: {$this->receiptUuid}");
        }

        $child = $receipt->child_id ? Child::find($receipt->child_id) : null;
        $childData = ($child && is_array($child->child_data)) ? $child->child_data : [];

        $practice = EmailService::practiceFor($child?->churches_id);
        $church = ($child && $child->churches_id) ? Church::findConfig($child->churches_id) : null;

        $candidateName = trim(($childData['candidate_first_name'] ?? '').' '.($childData['candidate_surname'] ?? $childData['candidate_last_name'] ?? ''));
        if (empty($candidateName)) {
            $candidateName = $child->child_name ?? $receipt->notes ?? 'Child';
        }

        $amountVal = (float) $receipt->amount;
        $amountFormatted = number_format($amountVal, 2);
        $baseAmount = $receipt->base_amount ?? $amountVal;
        $serviceCharge = $receipt->service_charge ?? 0;

        $receiptDate = $receipt->paid_at?->format('d-m-Y')
            ?? $receipt->created_at?->format('d-m-Y')
            ?? now()->format('d-m-Y');

        $logoCandidates = [
            $practice?->logo,
            public_path('logo1.png'),
            public_path('logo.png'),
            storage_path('app/public/logo1.png'),
            storage_path('app/public/logo.png'),
            dirname(base_path()).'/church-frontend/public/logo1.png',
            dirname(base_path()).'/church-frontend/public/logo.png',
        ];

        $logoSrc = null;
        foreach ($logoCandidates as $candidate) {
            if (empty($candidate)) {
                continue;
            }
            if (is_string($candidate) && str_starts_with($candidate, 'data:image/')) {
                $logoSrc = $candidate;
                break;
            }
            if (is_string($candidate) && str_starts_with($candidate, '/storage/')) {
                $candidate = storage_path('app/public/'.ltrim(substr($candidate, strlen('/storage/')), '/'));
            }
            if (is_string($candidate) && is_file($candidate)) {
                $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
                $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'svg' => 'image/svg+xml'];
                $mime = $mimeMap[$ext] ?? 'image/png';
                $logoSrc = 'data:'.$mime.';base64,'.base64_encode(file_get_contents($candidate));
                break;
            }
        }

        $charityNumber = config('app.charity_number', 'RCN20016166');

        $pdf = Pdf::loadView('pdf.receipt', [
            'receipt' => $receipt,
            'receiptId' => $receipt->id,
            'receiptNumber' => $receipt->uuid,
            'receiptDate' => $receiptDate,
            'amount' => $amountFormatted,
            'baseAmount' => number_format($baseAmount, 2),
            'serviceCharge' => number_format($serviceCharge, 2),
            'childName' => $candidateName,
            'charityNumber' => $charityNumber,
            'logoSrc' => $logoSrc,
            'churchName' => $church?->name ?? $practice?->copyright_name ?? "St. Valerie's\nBray Enniskerry\nPartnership",
        ]);
        $pdf->setPaper('a4', 'portrait');

        $receiptDir = storage_path("app/receipts/{$this->childId}");
        $filename = 'Receipt_'.($receipt->uuid).'_'.now()->format('Y-m-d').'.pdf';
        $path = "{$receiptDir}/{$filename}";

        if (! file_exists($receiptDir)) {
            mkdir($receiptDir, 0755, true);
        }

        // Atomic write: write to temp file first, then rename to prevent corrupted PDFs
        $tmpPath = $path.'.tmp.'.uniqid();
        file_put_contents($tmpPath, $pdf->output());
        rename($tmpPath, $path);

        Log::info('Receipt PDF generated', [
            'receipt_uuid' => $this->receiptUuid,
            'child_id' => $this->childId,
            'path' => $path,
        ]);

        return $path;
    }

    public function failed(Throwable $e): void
    {
        Log::error('GeneratePdfJob failed permanently', [
            'type' => $this->type,
            'child_id' => $this->childId,
            'receipt_uuid' => $this->receiptUuid,
            'error' => $e->getMessage(),
        ]);
    }
}
