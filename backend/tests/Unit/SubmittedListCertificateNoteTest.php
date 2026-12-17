<?php

namespace Tests\Unit;

use App\Models\Child\Note;
use App\Models\Child\Tray\SubmittedList;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

class SubmittedListCertificateNoteTest extends TestCase
{
    protected static bool $booted = false;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (! self::$booted) {
            $app = require __DIR__.'/../../bootstrap/app.php';
            $app->make(Kernel::class)->bootstrap();
            self::$booted = true;
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.mysql_main' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
            'audit.enabled' => false,
        ]);

        DB::purge('sqlite');
        DB::purge('mysql_main');

        foreach (['sqlite', 'mysql_main'] as $conn) {
            Schema::connection($conn)->create('notes', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('churches_id')->nullable();
                $table->string('entity_type');
                $table->integer('entity_id');
                $table->string('title')->nullable();
                $table->text('content');
                $table->string('content_format')->default('plain_text');
                $table->string('visibility_level')->default('staff_only');
                $table->integer('created_user_id')->nullable();
                $table->integer('updated_user_id')->nullable();
                $table->integer('deleted_user_id')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->nullable();
            });

            Schema::connection($conn)->create('users', function (Blueprint $table) {
                $table->increments('id');
                $table->string('display_name')->nullable();
                $table->string('username')->nullable();
                $table->unsignedInteger('churches_id')->nullable();
            });
        }
    }

    public function test_store_certificate_note_saves_notes_field_and_shows_in_child_index(): void
    {
        $model = new SubmittedList;
        $model->id = 42;

        $request = Request::create('/api/admin/submitted-list/action', 'POST', [
            'action' => 'approve',
            'notes' => 'Certificate verified with parish office.',
        ]);

        $method = new \ReflectionMethod(SubmittedList::class, 'storeCertificateNote');
        $method->setAccessible(true);
        $method->invoke(
            null,
            $model,
            $request,
            'Baptism Certificate Approved',
            ['comment', 'note', 'notes', 'remarks', 'baptism_cert_notes']
        );

        $indexResult = Note::childIndex((object) ['child_id' => 42]);
        $this->assertNotNull($indexResult);
        $items = $indexResult->items();
        $this->assertCount(1, $items);
        $this->assertSame('child', $items[0]->entity_type);
        $this->assertSame(42, (int) $items[0]->entity_id);
        $this->assertSame('Baptism Certificate Approved', $items[0]->title);
        $this->assertSame('Certificate verified with parish office.', $items[0]->content);
    }

    public function test_store_certificate_note_ignores_empty_or_array_values(): void
    {
        $model = new SubmittedList;
        $model->id = 99;

        $request = (object) [
            'notes' => '   ',
            'comment' => ['invalid'],
        ];

        $method = new \ReflectionMethod(SubmittedList::class, 'storeCertificateNote');
        $method->setAccessible(true);
        $method->invoke(
            null,
            $model,
            $request,
            'Baptism Certificate Approved',
            ['comment', 'note', 'notes']
        );

        $indexResult = Note::childIndex((object) ['child_id' => 99]);
        $this->assertNotNull($indexResult);
        $this->assertCount(0, $indexResult->items());
    }

    public function test_build_certificate_comments_combines_history_and_child_notes(): void
    {
        $model = new SubmittedList;
        $model->id = 77;
        $model->baptism_cert_verify_status = 'accepted';
        $model->baptism_cert_verified_at = '2026-12-14T07:53:00+00:00';
        $model->child_data = [
            'baptism_cert_history' => [
                [
                    'date_time' => '2026-12-14T07:48:00+00:00',
                    'user_id' => 1,
                    'user' => 'Admin',
                    'action' => 'Reject',
                    'comment' => 'not original',
                ],
                [
                    'date_time' => '2026-12-14T07:53:00+00:00',
                    'user_id' => 1,
                    'user' => 'Admin',
                    'action' => 'Accept',
                    'comment' => '',
                ],
            ],
        ];

        Note::store((object) [
            'entity_type' => 'child',
            'entity_id' => 77,
            'title' => 'Parish Follow-up',
            'content' => 'Called parish to confirm.',
        ]);

        $notes = Note::where('entity_type', 'child')
            ->where('entity_id', 77)
            ->get();

        $method = new \ReflectionMethod(SubmittedList::class, 'buildCertificateComments');
        $method->setAccessible(true);
        $comments = $method->invoke(null, $model, $notes);

        $this->assertCount(3, $comments);
        $actions = array_column($comments, 'action');
        $this->assertContains('Accept', $actions);
        $this->assertContains('Reject', $actions);
        $this->assertContains('Note', $actions);

        $commentTexts = array_column($comments, 'comment');
        $this->assertContains('not original', $commentTexts);
        $this->assertContains('Called parish to confirm.', $commentTexts);
    }

    public function test_hydrate_certificate_for_review_populates_url_and_base64_from_disk(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $diskPath = 'baptism-certs/test-uuid/first_holy_child/test-uuid.png';
        \Illuminate\Support\Facades\Storage::disk('public')->put($diskPath, 'fake-png-bytes');

        $model = new SubmittedList;
        $model->uuid = 'test-uuid';
        $model->baptism_certificate_file = 'test-uuid.png';
        $model->child_data = [
            'baptism_certificate' => [
                'name' => 'reupload.png',
                'type' => 'image/png',
                'path' => $diskPath,
            ],
            'baptism_cert_paths' => [
                'child_baptism' => [$diskPath],
            ],
        ];

        $method = new \ReflectionMethod(SubmittedList::class, 'hydrateCertificateForReview');
        $method->setAccessible(true);
        [$childData, $certificateUrl] = $method->invoke(null, $model);

        $this->assertNotNull($certificateUrl);
        $this->assertSame($certificateUrl, $childData['baptism_certificate']['url']);
        $this->assertSame(
            'data:image/png;base64,'.base64_encode('fake-png-bytes'),
            $childData['baptism_certificate']['base64']
        );
    }
}
