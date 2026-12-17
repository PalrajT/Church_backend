<?php

namespace Tests\Feature;

use App\Models\Child\Child;
use App\Models\Child\Tray\SubmittedList;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class BaptismCertificateStorageTest extends TestCase
{
    public function test_upload_child_baptism_ref_files_uses_uuid_folder_and_archives_previous(): void
    {
        Storage::fake('public');

        $uuid = (string) Str::uuid();
        $child = new Child;
        $child->uuid = $uuid;
        $child->sacrament_type = 1;
        $child->child_data = [];

        $firstFile = UploadedFile::fake()->create('cert1.pdf', 100, 'application/pdf');
        $paths = Child::uploadChildBaptismRefFiles($child, $firstFile, false);

        $this->assertSame(["baptism-certs/{$uuid}/first_holy_child/{$uuid}.pdf"], $paths);
        Storage::disk('public')->assertExists("baptism-certs/{$uuid}/first_holy_child/{$uuid}.pdf");
        $this->assertSame("{$uuid}.pdf", $child->baptism_certificate_file);
        $this->assertArrayNotHasKey('base64', $child->child_data['baptism_certificate']);

        // Re-upload via base64 payload: previous file must be moved into archive/
        $secondPayload = [
            'name' => 'updated_cert.png',
            'type' => 'image/png',
            'size' => 12,
            'base64' => 'data:image/png;base64,'.base64_encode('fake-png-data'),
        ];
        $newPaths = Child::uploadChildBaptismRefFiles($child, $secondPayload, false);

        $this->assertSame(["baptism-certs/{$uuid}/first_holy_child/{$uuid}.png"], $newPaths);
        Storage::disk('public')->assertMissing("baptism-certs/{$uuid}/first_holy_child/{$uuid}.pdf");
        Storage::disk('public')->assertExists("baptism-certs/{$uuid}/first_holy_child/archive/{$uuid}.pdf");
        Storage::disk('public')->assertExists("baptism-certs/{$uuid}/first_holy_child/{$uuid}.png");
        $this->assertSame("{$uuid}.png", $child->baptism_certificate_file);
    }

    public function test_upload_baptism_cert_files_uses_sptstrfle_naming_and_date_archive(): void
    {
        Storage::fake('public');

        $uuid = (string) Str::uuid();
        $child = new Child;
        $child->uuid = $uuid;
        $child->sacrament_type = 3;
        $child->child_data = [];

        $first = UploadedFile::fake()->create('MyCert.PDF', 50, 'application/pdf');
        $paths = Child::uploadBaptismCertFiles($child, 'my_baptism_cert', $first, false);

        $expectedName = 'mycertSPTSTRFLEmy_baptism_cert.pdf';
        $this->assertSame(["baptism-certs/{$uuid}/baptism_request/{$expectedName}"], $paths);
        Storage::disk('public')->assertExists("baptism-certs/{$uuid}/baptism_request/{$expectedName}");
        $this->assertSame($expectedName, $child->child_data['my_baptism_cert_path']);

        // Re-upload same module: old file moves to YYYY-MM-DD/
        $second = UploadedFile::fake()->create('NewCert.jpg', 50, 'image/jpeg');
        $newPaths = Child::uploadBaptismCertFiles($child, 'my_baptism_cert', $second, false);

        $newExpectedName = 'newcertSPTSTRFLEmy_baptism_cert.jpg';
        $dateFolder = now()->format('Y-m-d');
        $this->assertSame(["baptism-certs/{$uuid}/baptism_request/{$newExpectedName}"], $newPaths);
        Storage::disk('public')->assertMissing("baptism-certs/{$uuid}/baptism_request/{$expectedName}");
        Storage::disk('public')->assertExists("baptism-certs/{$uuid}/baptism_request/{$dateFolder}/{$expectedName}");
        Storage::disk('public')->assertExists("baptism-certs/{$uuid}/baptism_request/{$newExpectedName}");
    }

    public function test_rejects_invalid_extension_and_oversized_file(): void
    {
        Storage::fake('public');

        $child = new Child;
        $child->uuid = (string) Str::uuid();
        $child->child_data = [];

        $badExt = UploadedFile::fake()->create('script.exe', 10, 'application/octet-stream');
        $this->expectException(\InvalidArgumentException::class);
        Child::uploadChildBaptismRefFiles($child, $badExt, false);
    }

    public function test_rejects_oversized_base64_payload(): void
    {
        Storage::fake('public');

        $child = new Child;
        $child->uuid = (string) Str::uuid();
        $child->child_data = [];

        $oversized = [
            'name' => 'huge.pdf',
            'type' => 'application/pdf',
            'base64' => base64_encode(str_repeat('A', Child::MAX_CERT_FILE_SIZE + 1)),
        ];

        $this->expectException(\InvalidArgumentException::class);
        Child::uploadChildBaptismRefFiles($child, $oversized, false);
    }

    public function test_certificate_download_route_is_registered(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes());
        $route = $routes->first(fn ($r) => $r->uri() === 'api/admin/submitted-list/certificate/download');

        $this->assertNotNull($route, 'Certificate download route should be registered.');
        $this->assertContains('GET', $route->methods());
        $this->assertContains('POST', $route->methods());
    }
}
