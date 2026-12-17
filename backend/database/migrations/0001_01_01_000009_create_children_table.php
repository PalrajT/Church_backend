<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('children');
        Schema::connection('mysql_main')->create('children', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('churches_id')->nullable();
            $table->string('uuid')->unique();

            // Candidate info
            $table->string('candidate_first_name', 150)->nullable()->index();
            $table->string('candidate_last_name', 150)->nullable()->index();
            $table->date('date_of_birth')->nullable()->index();
            $table->string('gender', 20)->nullable();
            $table->text('special_needs')->nullable();

            // Parents info
            $table->string('father_first_name', 100)->nullable();
            $table->string('father_last_name', 100)->nullable()->index();
            $table->string('father_religion', 100)->nullable();
            $table->string('mother_first_name', 100)->nullable();
            $table->string('mother_last_name', 100)->nullable()->index();
            $table->string('mother_maiden_name', 100)->nullable();
            $table->string('mother_religion', 100)->nullable();
            $table->string('email_address', 150)->nullable()->index();
            $table->string('mobile_number', 50)->nullable()->index();
            $table->string('parent_email_type', 50)->nullable();

            // Address info
            $table->string('street_address', 255)->nullable();
            $table->string('address_line_2', 255)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state_region', 100)->nullable();
            $table->string('county', 100)->nullable();
            $table->string('eircode', 20)->nullable()->index();
            $table->string('country', 100)->nullable()->default('Ireland');

            // School & Teacher info
            $table->unsignedInteger('school_id')->nullable()->index();
            $table->string('school_name', 200)->nullable()->index();
            $table->unsignedInteger('teacher_id')->nullable()->index();
            $table->string('teacher_name', 200)->nullable()->index();
            $table->string('teacher_name_other', 200)->nullable();

            // Baptism & Godparents
            $table->string('baptised_catholic', 20)->nullable();
            $table->string('baptised_parish', 200)->nullable()->index();
            $table->string('baptised_parish_other', 200)->nullable();
            $table->string('church_baptised_address', 255)->nullable();
            $table->string('baptism_church_email', 150)->nullable();
            $table->date('baptism_date')->nullable();
            $table->string('baptism_certificate_file', 255)->nullable();
            $table->string('godfather_name', 150)->nullable();
            $table->date('godfather_dob')->nullable();
            $table->string('godmother_name', 150)->nullable();
            $table->date('godmother_dob')->nullable();

            // Consent, Participation, Financials
            $table->string('registration_type', 150)->nullable();
            $table->string('parish', 150)->nullable()->index();
            $table->string('church_name', 150)->nullable();
            $table->string('registration_form_id', 50)->nullable();
            $table->string('course_id', 100)->nullable();
            $table->decimal('registration_fees', 10, 2)->default(0.00)->index();
            $table->decimal('invoice_amount', 10, 2)->default(0.00)->index();
            $table->string('payment_choice', 50)->nullable()->index();
            $table->string('parents_group', 50)->nullable()->index();
            $table->string('voluntary_contribution', 50)->nullable();
            $table->string('share_contact_consent', 20)->nullable();
            $table->boolean('is_privacy_agreed')->default(false);
            $table->boolean('commitment_agreed')->default(false);
            $table->mediumText('signature')->nullable();

            $table->json('child_data')->nullable();
            $table->json('extra_attributes')->nullable();
            $table->string('status')->default('INCOMPLETE')->index();
            $table->unsignedInteger('application_status_id')->nullable()->index();
            $table->string('contribution_status')->nullable();
            $table->string('enrolment_form_status', 20)->nullable();
            $table->timestamp('payment_deadline_at')->nullable();
            $table->string('email_type')->nullable();
            $table->string('sacrament_type')->nullable();
            $table->date('sacrament_date')->nullable();
            $table->string('sacrament_location')->nullable();
            $table->text('sacrament_notes')->nullable();
            $table->boolean('is_request_own_cert')->default(false);
            $table->boolean('is_request_child_cert')->default(false);
            $table->string('baptism_cert_verify_status')->nullable();
            $table->timestamp('baptism_cert_verified_at')->nullable();
            $table->integer('baptism_cert_verified_by')->nullable();
            $table->json('metadata')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->boolean('is_archived')->default(false)->index();
            $table->integer('created_user_id')->nullable();
            $table->integer('updated_user_id')->nullable();
            $table->integer('deleted_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->string('idempotency_key', 255)->nullable()->unique();

            $table->index('contribution_status');
            $table->index('enrolment_form_status');
            $table->index('churches_id', 'children_church_id_idx');
            $table->index('created_user_id', 'children_created_user_id_idx');
            $table->index('deleted_at', 'children_deleted_at_idx');

        });
    }

    public function down(): void
    {
        Schema::connection('mysql_main')->disableForeignKeyConstraints();
        Schema::connection('mysql_main')->dropIfExists('children');
        Schema::connection('mysql_main')->enableForeignKeyConstraints();
    }
};
