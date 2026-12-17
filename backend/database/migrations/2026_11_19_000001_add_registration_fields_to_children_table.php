<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected function getConnectionName(): string
    {
        return config('database.default') === 'sqlite' ? config('database.default') : 'mysql_main';
    }

    public function up(): void
    {
        $conn = $this->getConnectionName();

        if (! Schema::connection($conn)->hasTable('children')) {
            return;
        }

        Schema::connection($conn)->table('children', function (Blueprint $table) use ($conn) {
            // Candidate info
            if (! Schema::connection($conn)->hasColumn('children', 'candidate_first_name')) {
                $table->string('candidate_first_name', 150)->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'candidate_last_name')) {
                $table->string('candidate_last_name', 150)->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'date_of_birth')) {
                $table->date('date_of_birth')->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'gender')) {
                $table->string('gender', 20)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'special_needs')) {
                $table->text('special_needs')->nullable();
            }

            // Parents info
            if (! Schema::connection($conn)->hasColumn('children', 'father_first_name')) {
                $table->string('father_first_name', 100)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'father_last_name')) {
                $table->string('father_last_name', 100)->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'father_religion')) {
                $table->string('father_religion', 100)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'mother_first_name')) {
                $table->string('mother_first_name', 100)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'mother_last_name')) {
                $table->string('mother_last_name', 100)->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'mother_maiden_name')) {
                $table->string('mother_maiden_name', 100)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'mother_religion')) {
                $table->string('mother_religion', 100)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'email_address')) {
                $table->string('email_address', 150)->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'mobile_number')) {
                $table->string('mobile_number', 50)->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'parent_email_type')) {
                $table->string('parent_email_type', 50)->nullable();
            }

            // Address info
            if (! Schema::connection($conn)->hasColumn('children', 'street_address')) {
                $table->string('street_address', 255)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'address_line_2')) {
                $table->string('address_line_2', 255)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'city')) {
                $table->string('city', 100)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'state_region')) {
                $table->string('state_region', 100)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'county')) {
                $table->string('county', 100)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'eircode')) {
                $table->string('eircode', 20)->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'country')) {
                $table->string('country', 100)->nullable()->default('Ireland');
            }

            // School & Teacher info
            if (! Schema::connection($conn)->hasColumn('children', 'school_id')) {
                $table->unsignedInteger('school_id')->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'school_name')) {
                $table->string('school_name', 200)->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'teacher_id')) {
                $table->unsignedInteger('teacher_id')->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'teacher_name')) {
                $table->string('teacher_name', 200)->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'teacher_name_other')) {
                $table->string('teacher_name_other', 200)->nullable();
            }

            // Baptism & Godparents
            if (! Schema::connection($conn)->hasColumn('children', 'baptised_catholic')) {
                $table->string('baptised_catholic', 20)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'baptised_parish')) {
                $table->string('baptised_parish', 200)->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'baptised_parish_other')) {
                $table->string('baptised_parish_other', 200)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'church_baptised_address')) {
                $table->string('church_baptised_address', 255)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'baptism_church_email')) {
                $table->string('baptism_church_email', 150)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'baptism_date')) {
                $table->date('baptism_date')->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'baptism_certificate_file')) {
                $table->string('baptism_certificate_file', 255)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'godfather_name')) {
                $table->string('godfather_name', 150)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'godfather_dob')) {
                $table->date('godfather_dob')->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'godmother_name')) {
                $table->string('godmother_name', 150)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'godmother_dob')) {
                $table->date('godmother_dob')->nullable();
            }

            // Consent, Participation, Financials
            if (! Schema::connection($conn)->hasColumn('children', 'registration_type')) {
                $table->string('registration_type', 150)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'parish')) {
                $table->string('parish', 150)->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'church_name')) {
                $table->string('church_name', 150)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'registration_form_id')) {
                $table->string('registration_form_id', 50)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'course_id')) {
                $table->string('course_id', 100)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'registration_fees')) {
                $table->decimal('registration_fees', 10, 2)->default(0.00)->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'invoice_amount')) {
                $table->decimal('invoice_amount', 10, 2)->default(0.00)->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'payment_choice')) {
                $table->string('payment_choice', 50)->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'parents_group')) {
                $table->string('parents_group', 50)->nullable()->index();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'voluntary_contribution')) {
                $table->string('voluntary_contribution', 50)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'share_contact_consent')) {
                $table->string('share_contact_consent', 20)->nullable();
            }
            if (! Schema::connection($conn)->hasColumn('children', 'is_privacy_agreed')) {
                $table->boolean('is_privacy_agreed')->default(false);
            }
            if (! Schema::connection($conn)->hasColumn('children', 'commitment_agreed')) {
                $table->boolean('commitment_agreed')->default(false);
            }
            if (! Schema::connection($conn)->hasColumn('children', 'signature')) {
                $table->mediumText('signature')->nullable();
            }
        });

        // Backfill data from child_data JSON
        $this->backfillExistingRecords($conn);
    }

    protected function backfillExistingRecords(string $conn): void
    {
        if (! Schema::connection($conn)->hasTable('children')) {
            return;
        }

        try {
            DB::connection($conn)->table('children')->chunkById(200, function ($rows) use ($conn) {
                foreach ($rows as $row) {
                    $raw = $row->child_data;
                    $data = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
                    if (empty($data) || ! is_array($data)) {
                        continue;
                    }

                    $updates = [];
                    $updates['candidate_first_name'] = $data['candidate_first_name'] ?? $data['child_firstname'] ?? null;
                    $updates['candidate_last_name'] = $data['candidate_last_name'] ?? $data['child_surname'] ?? $data['candidate_surname'] ?? null;
                    $updates['date_of_birth'] = $data['date_of_birth'] ?? $data['child_dob'] ?? null;
                    $updates['gender'] = $data['gender'] ?? null;
                    $updates['special_needs'] = $data['special_needs'] ?? $data['special_circumstances'] ?? null;

                    $updates['father_first_name'] = $data['father_first_name'] ?? $data['father_firstname'] ?? null;
                    $updates['father_last_name'] = $data['father_last_name'] ?? $data['father_surname'] ?? null;
                    $updates['father_religion'] = $data['father_religion'] ?? null;
                    $updates['mother_first_name'] = $data['mother_first_name'] ?? $data['mother_firstname'] ?? null;
                    $updates['mother_last_name'] = $data['mother_last_name'] ?? $data['mother_surname'] ?? null;
                    $updates['mother_maiden_name'] = $data['mother_maiden_name'] ?? null;
                    $updates['mother_religion'] = $data['mother_religion'] ?? null;
                    $updates['email_address'] = $data['email_address'] ?? $data['parent_email'] ?? $data['email'] ?? $data['email_id'] ?? null;
                    $updates['mobile_number'] = $data['mobile_number'] ?? $data['parent_mobile'] ?? $data['mobile'] ?? $data['moile_no'] ?? null;
                    $updates['parent_email_type'] = $data['parent_email_type'] ?? null;

                    $updates['street_address'] = $data['street_address'] ?? $data['child_address1'] ?? $data['address'] ?? null;
                    $updates['address_line_2'] = $data['address_line_2'] ?? $data['child_address2'] ?? null;
                    $updates['city'] = $data['city'] ?? $data['child_town'] ?? null;
                    $updates['state_region'] = $data['state_region'] ?? $data['child_state_region'] ?? null;
                    $updates['county'] = $data['county'] ?? $data['child_county'] ?? null;
                    $updates['eircode'] = $data['eircode'] ?? $data['child_eircode'] ?? null;
                    $updates['country'] = $data['country'] ?? $data['child_country'] ?? 'Ireland';

                    $updates['school_id'] = isset($data['school_id']) && is_numeric($data['school_id']) ? (int) $data['school_id'] : null;
                    $updates['school_name'] = $data['school_name'] ?? $data['school'] ?? $data['child_school'] ?? null;
                    $updates['teacher_id'] = isset($data['teacher_id']) && is_numeric($data['teacher_id']) ? (int) $data['teacher_id'] : (isset($data['teacher_list_id']) && is_numeric($data['teacher_list_id']) ? (int) $data['teacher_list_id'] : null);
                    $updates['teacher_name'] = $data['teacher_name'] ?? $data['child_teacher'] ?? $data['teacher'] ?? null;
                    $updates['teacher_name_other'] = $data['teacher_name_other'] ?? null;

                    $updates['baptised_catholic'] = $data['baptised_catholic'] ?? $data['child_catholic_school'] ?? null;
                    $updates['baptised_parish'] = $data['baptised_parish'] ?? $data['child_daptism_place'] ?? $data['baptism_church'] ?? null;
                    $updates['baptised_parish_other'] = $data['baptised_parish_other'] ?? $data['child_baptised_other'] ?? null;
                    $updates['church_baptised_address'] = $data['church_baptised_address'] ?? null;
                    $updates['baptism_church_email'] = $data['baptism_church_email'] ?? $data['church_baptised_email'] ?? null;
                    $updates['baptism_date'] = $data['baptism_date'] ?? $data['child_baptism_date'] ?? null;
                    $updates['baptism_certificate_file'] = is_string($data['baptism_certificate'] ?? null) ? $data['baptism_certificate'] : null;
                    $updates['godfather_name'] = $data['godfather_fullname'] ?? $data['godfather_name'] ?? null;
                    $updates['godfather_dob'] = $data['godfather_dob'] ?? null;
                    $updates['godmother_name'] = $data['godmother_fullname'] ?? $data['godmother_name'] ?? null;
                    $updates['godmother_dob'] = $data['godmother_dob'] ?? null;

                    $updates['registration_type'] = $data['registration_type'] ?? null;
                    $updates['parish'] = $data['parish'] ?? null;
                    $updates['church_name'] = $data['church'] ?? null;
                    $updates['registration_form_id'] = $data['registration_form_id'] ?? null;
                    $updates['course_id'] = $data['course_id'] ?? null;
                    $updates['registration_fees'] = isset($data['registration_fees']) && is_numeric($data['registration_fees']) ? (float) $data['registration_fees'] : 0.00;
                    $updates['invoice_amount'] = isset($data['invoice_amount']) && is_numeric($data['invoice_amount']) ? (float) $data['invoice_amount'] : 0.00;
                    $updates['payment_choice'] = $data['payment_choice'] ?? null;
                    $updates['parents_group'] = $data['parents_group'] ?? $data['volunter_help'] ?? $data['volunteer_help'] ?? null;
                    $updates['voluntary_contribution'] = $data['voluntary_contribution'] ?? $data['volunter_contribute'] ?? null;
                    $updates['share_contact_consent'] = $data['sacrament_conf_disfamily'] ?? null;
                    $updates['is_privacy_agreed'] = ! empty($data['is_privacypolicy']);
                    $updates['commitment_agreed'] = ! empty($data['is_parental_commit']) || ! empty($data['commitment_agreed']);
                    $updates['signature'] = $data['signature'] ?? null;

                    $nonNullUpdates = array_filter($updates, fn ($v) => $v !== null);

                    if (! empty($nonNullUpdates)) {
                        DB::connection($conn)->table('children')->where('id', $row->id)->update($nonNullUpdates);
                    }
                }
            });
        } catch (\Throwable $e) {
            // Ignore if in-memory without records
        }
    }

    public function down(): void
    {
        $conn = $this->getConnectionName();

        if (! Schema::connection($conn)->hasTable('children')) {
            return;
        }

        Schema::connection($conn)->table('children', function (Blueprint $table) use ($conn) {
            $columns = [
                'candidate_first_name', 'candidate_last_name', 'date_of_birth', 'gender', 'special_needs',
                'father_first_name', 'father_last_name', 'father_religion',
                'mother_first_name', 'mother_last_name', 'mother_maiden_name', 'mother_religion',
                'email_address', 'mobile_number', 'parent_email_type',
                'street_address', 'address_line_2', 'city', 'state_region', 'county', 'eircode', 'country',
                'school_id', 'school_name', 'teacher_id', 'teacher_name', 'teacher_name_other',
                'baptised_catholic', 'baptised_parish', 'baptised_parish_other', 'church_baptised_address',
                'baptism_church_email', 'baptism_date', 'baptism_certificate_file',
                'godfather_name', 'godfather_dob', 'godmother_name', 'godmother_dob',
                'registration_type', 'parish', 'church_name', 'registration_form_id', 'course_id',
                'registration_fees', 'invoice_amount', 'payment_choice', 'parents_group',
                'voluntary_contribution', 'share_contact_consent', 'is_privacy_agreed', 'commitment_agreed', 'signature',
            ];

            foreach ($columns as $column) {
                if (Schema::connection($conn)->hasColumn('children', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
