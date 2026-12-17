<?php

namespace Tests\Feature;

use App\Models\Child\Receipt;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReceiptPdfEndpointTest extends TestCase
{
    private array $seededFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Disabled: writes data to the database.');
    }

    protected function tearDown(): void
    {
        foreach ($this->seededFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    /**
     * Controller builds storage_path("app/receipts/{child_id}/Receipt_...").
     * With child_id = null the double slash collapses, so the file lives at
     * app/receipts/Receipt_{uuid}_{Y-m-d}.pdf on disk.
     */
    private function seedPdf(Receipt $receipt): string
    {
        $date = $receipt->paid_at?->format('Y-m-d') ?? now()->format('Y-m-d');
        $path = storage_path('app/receipts/Receipt_'.$receipt->uuid.'_'.$date.'.pdf');
        file_put_contents($path, '%PDF-1.4 seeded test artifact');
        $this->seededFiles[] = $path;

        return $path;
    }

    public function test_unknown_uuid_returns_404(): void
    {
        $this->getJson('/api/public/receipt/'.(string) Str::uuid().'/pdf')
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }

    public function test_fee_waiver_receipt_is_rejected(): void
    {
        $receipt = Receipt::create([
            'uuid' => (string) Str::uuid(),
            'child_id' => null,
            'email' => 'parent@example.com',
            'amount' => 0,
            'base_amount' => 0,
            'service_charge' => 0,
            'payment_type' => 'fee_waiver',
            'status' => 'completed',
        ]);

        $this->getJson('/api/public/receipt/'.$receipt->uuid.'/pdf')
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_existing_pdf_is_served_inline_with_no_store_headers(): void
    {
        $receipt = Receipt::create([
            'uuid' => (string) Str::uuid(),
            'child_id' => null,
            'email' => 'parent@example.com',
            'amount' => 25.00,
            'base_amount' => 25.00,
            'service_charge' => 0,
            'payment_type' => 'voluntary_contribution',
            'status' => 'completed',
            'paid_at' => now()->subDay(),
        ]);
        $this->seedPdf($receipt);

        $response = $this->get('/api/public/receipt/'.$receipt->uuid.'/pdf');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_download_flag_returns_attachment_disposition(): void
    {
        $receipt = Receipt::create([
            'uuid' => (string) Str::uuid(),
            'child_id' => null,
            'email' => 'parent@example.com',
            'amount' => 10.00,
            'base_amount' => 10.00,
            'service_charge' => 0,
            'payment_type' => 'voluntary_contribution',
            'status' => 'completed',
            'paid_at' => now()->subDay(),
        ]);
        $this->seedPdf($receipt);

        $response = $this->get('/api/public/receipt/'.$receipt->uuid.'/pdf?download=1');

        $response->assertStatus(200);
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }
}
