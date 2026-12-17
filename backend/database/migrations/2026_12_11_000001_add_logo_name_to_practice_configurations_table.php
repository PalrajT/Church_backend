<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::connection('mysql_main')->hasColumn('practice_configurations', 'logo_name')) {
            Schema::connection('mysql_main')->table('practice_configurations', function (Blueprint $table) {
                $table->string('logo_name')->nullable()->after('logo');
            });
        }
    }

    public function down(): void
    {
        if (Schema::connection('mysql_main')->hasColumn('practice_configurations', 'logo_name')) {
            Schema::connection('mysql_main')->table('practice_configurations', function (Blueprint $table) {
                $table->dropColumn('logo_name');
            });
        }
    }
};
