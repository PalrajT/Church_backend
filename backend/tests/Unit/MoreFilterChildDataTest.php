<?php

namespace Tests\Unit;

use App\Helpers\Common;
use App\Http\Requests\Admin\Child\EnrolmentFormIndexRequest;
use App\Http\Requests\Admin\Child\IndexRequest as ChildIndexRequest;
use App\Http\Requests\Admin\SubmittedList\IndexRequest as SubmittedIndexRequest;
use App\Models\Child\Child;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

class MoreFilterChildDataTest extends TestCase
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

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('audit.enabled', false);
        DB::purge('sqlite');

        Schema::dropIfExists('receipts');
        Schema::dropIfExists('children');

        Schema::create('children', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('uuid')->nullable();
            $table->string('candidate_first_name')->nullable();
            $table->string('candidate_last_name')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender')->nullable();
            $table->text('special_needs')->nullable();
            $table->string('father_first_name')->nullable();
            $table->string('father_last_name')->nullable();
            $table->string('father_religion')->nullable();
            $table->string('mother_first_name')->nullable();
            $table->string('mother_last_name')->nullable();
            $table->string('mother_maiden_name')->nullable();
            $table->string('mother_religion')->nullable();
            $table->string('email_address')->nullable();
            $table->string('mobile_number')->nullable();
            $table->string('parent_email_type')->nullable();
            $table->string('street_address')->nullable();
            $table->string('address_line_2')->nullable();
            $table->string('city')->nullable();
            $table->string('state_region')->nullable();
            $table->string('county')->nullable();
            $table->string('eircode')->nullable();
            $table->string('country')->default('Ireland');
            $table->unsignedBigInteger('school_id')->nullable();
            $table->string('school_name')->nullable();
            $table->unsignedBigInteger('teacher_id')->nullable();
            $table->string('teacher_name')->nullable();
            $table->string('teacher_name_other')->nullable();
            $table->string('baptised_catholic')->nullable();
            $table->string('baptised_parish')->nullable();
            $table->string('baptised_parish_other')->nullable();
            $table->text('church_baptised_address')->nullable();
            $table->string('baptism_church_email')->nullable();
            $table->date('baptism_date')->nullable();
            $table->string('baptism_certificate_file')->nullable();
            $table->string('godfather_name')->nullable();
            $table->date('godfather_dob')->nullable();
            $table->string('godmother_name')->nullable();
            $table->date('godmother_dob')->nullable();
            $table->string('registration_type')->nullable();
            $table->string('parish')->nullable();
            $table->string('church_name')->nullable();
            $table->string('sacrament_type')->nullable();
            $table->unsignedBigInteger('registration_form_id')->nullable();
            $table->unsignedBigInteger('course_id')->nullable();
            $table->decimal('registration_fees', 10, 2)->default(0.00);
            $table->decimal('invoice_amount', 10, 2)->default(0.00);
            $table->string('payment_choice')->nullable();
            $table->string('parents_group')->nullable();
            $table->string('voluntary_contribution')->nullable();
            $table->string('share_contact_consent')->nullable();
            $table->boolean('is_privacy_agreed')->default(false);
            $table->boolean('commitment_agreed')->default(false);
            $table->text('signature')->nullable();
            $table->json('child_data')->nullable();
            $table->string('status')->nullable();
            $table->string('email_type')->nullable();
            $table->boolean('is_archived')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('child_id');
            $table->decimal('amount', 10, 2)->default(0);
            $table->decimal('base_amount', 10, 2)->nullable();
            $table->string('payment_intent_id')->nullable();
            $table->string('payment_gateway')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('payment_type')->nullable();
            $table->string('status')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });
    }

    private function seedChild(int $id, array $childData, string $createdAt = '2026-01-10 10:00:00'): void
    {
        DB::table('children')->insert([
            'id' => $id,
            'churches_id' => 1,
            'uuid' => "uuid-{$id}",
            'child_data' => json_encode($childData),
            'status' => 'APPROVED',
            'email_type' => 'APPROVED',
            'is_archived' => 0,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function seedReceipt(int $childId, array $overrides = []): void
    {
        DB::table('receipts')->insert(array_merge([
            'child_id' => $childId,
            'amount' => 105,
            'base_amount' => 105,
            'payment_intent_id' => null,
            'payment_gateway' => null,
            'payment_method' => null,
            'payment_type' => null,
            'status' => 'completed',
            'created_at' => '2026-01-10 11:00:00',
            'updated_at' => '2026-01-10 11:00:00',
            'deleted_at' => null,
        ], $overrides));
    }

    private function filterIds(array $params): array
    {
        $qry = Child::withoutGlobalScope('church')->newQuery()->orderBy('children.id');
        Common::filterChildData($qry, Request::create('/test', 'GET', $params));

        return $qry->pluck('children.id')->all();
    }

    public function test_parents_group_filter_matches_expected_keys_without_disfamily_collision(): void
    {
        // Volunter_help Yes, even when sacrament_conf_disfamily is No
        $this->seedChild(1, ['volunter_help' => 'Yes', 'sacrament_conf_disfamily' => 'No']);
        // Volunter_help No, even when sacrament_conf_disfamily is Yes
        $this->seedChild(2, ['volunter_help' => 'No', 'sacrament_conf_disfamily' => 'Yes']);
        // Admin updated parents_group overrides stale volunter_help
        $this->seedChild(3, ['volunter_help' => 'No', 'parents_group' => 'Yes']);
        // Slide panel planning_group key
        $this->seedChild(4, ['planning_group' => 'No']);
        // Only sacrament_conf_disfamily set (must not match either Yes or No)
        $this->seedChild(5, ['sacrament_conf_disfamily' => 'Yes']);

        $this->assertSame([1, 3], $this->filterIds(['parents_group' => 'Yes']));
        $this->assertSame([2, 4], $this->filterIds(['parents_group' => 'No']));
        $this->assertSame([1, 2, 3, 4, 5], $this->filterIds(['parents_group' => 'select']));
    }

    public function test_payment_type_filter_matches_stripe_manual_and_unpaid(): void
    {
        for ($i = 1; $i <= 8; $i++) {
            $this->seedChild($i, ['candidate_first_name' => "Child{$i}"], '2026-01-10 10:00:00');
        }

        // 1: Stripe via gateway
        $this->seedReceipt(1, ['payment_gateway' => 'stripe', 'payment_method' => 'card', 'payment_type' => 'external']);
        // 2: Legacy Stripe via card + payment_intent_id
        $this->seedReceipt(2, ['payment_gateway' => null, 'payment_method' => 'card', 'payment_intent_id' => 'pi_abc']);
        // 3: Manual via internal + manual
        $this->seedReceipt(3, ['payment_type' => 'internal', 'payment_method' => 'manual']);
        // 4: Manual via completed bank transfer
        $this->seedReceipt(4, ['payment_type' => 'bank_transfer', 'payment_method' => 'bank_transfer']);
        // 5: Pending bank transfer -> Unpaid
        $this->seedReceipt(5, ['payment_type' => 'bank_transfer', 'payment_method' => 'manual', 'status' => 'pending']);
        // 6: Fee waiver only -> no Stripe/manual payment, Unpaid (paid == 0)
        $this->seedReceipt(6, ['payment_type' => 'fee_waiver', 'payment_method' => 'Fee Waiver']);
        // 7: Soft-deleted or pre-child receipt only -> Unpaid
        $this->seedReceipt(7, ['payment_gateway' => 'stripe', 'created_at' => '2026-01-01 00:00:00']);
        $this->seedReceipt(7, ['payment_type' => 'internal', 'payment_method' => 'manual', 'deleted_at' => '2026-01-11 00:00:00']);
        // 8: No receipts at all -> Unpaid

        $this->assertSame([1, 2], $this->filterIds(['payment_type' => 'Stripe']));
        $this->assertSame([3, 4], $this->filterIds(['payment_type' => 'manual']));
        $this->assertSame([5, 6, 7, 8], $this->filterIds(['payment_type' => 'Unpaid']));
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8], $this->filterIds(['payment_type' => 'select']));
    }

    public function test_index_form_requests_allow_parents_group(): void
    {
        $this->assertArrayHasKey('parents_group', (new ChildIndexRequest())->rules());
        $this->assertArrayHasKey('parents_group', (new SubmittedIndexRequest())->rules());
        $this->assertArrayHasKey('parents_group', (new EnrolmentFormIndexRequest())->rules());
    }
}
