<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('church_form_configs');
        Schema::connection('mysql_main')->create('church_form_configs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('churches_id');
            $table->string('sacrament')->index(); // 'fhc' or 'confirmation'
            $table->string('status')->default('active')->index();

            // Address format
            $table->string('address_format')->default('single_line'); // 'single_line' or 'structured'

            // School fields
            $table->boolean('show_home_school_toggle')->default(false);
            $table->boolean('show_teacher_field')->default(false);
            $table->string('school_widget_type')->default('dropdown'); // 'dropdown' or 'radio'

            // Parent fields
            $table->boolean('father_name_required')->default(true);
            $table->integer('mobile_maxlength')->default(12);

            // Baptism fields
            $table->boolean('show_baptised_catholic_field')->default(false);
            $table->string('baptism_other_variant')->default('full'); // 'simple' or 'full'
            $table->boolean('force_baptism_other_option')->default(false);

            // Consent / commitment fields
            $table->boolean('show_parental_commitment')->default(false);
            $table->boolean('show_privacy_policy')->default(false);
            $table->text('privacy_policy_text')->nullable();
            $table->boolean('show_volunteer_help')->default(false);
            $table->text('volunteer_help_label')->nullable();
            $table->text('volunteer_help_hint')->nullable();
            $table->string('sacrament_conf_disfamily_mode')->default('hidden'); // 'hidden', 'conditional', 'always'
            $table->boolean('show_sacramental_preparation')->default(false);
            $table->boolean('show_volunteer_contribute')->default(false);
            $table->boolean('show_payment_choice')->default(false);

            // Confirmation-only sacrament questions (Enniskerry)
            $table->boolean('show_penance_reconciliation')->default(false);
            $table->boolean('show_received_fhc')->default(false);

            // Step layout (JSON array of step definitions)
            $table->json('step_layout')->nullable();

            // Custom field labels (JSON object)
            $table->json('field_labels')->nullable();

            // Audit columns
            $table->integer('created_user_id')->nullable();
            $table->integer('updated_user_id')->nullable();
            $table->integer('deleted_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();

            $table->unique(['churches_id', 'sacrament']);
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_main')->dropIfExists('church_form_configs');
    }
};
