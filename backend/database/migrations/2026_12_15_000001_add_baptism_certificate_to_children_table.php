<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
            if (! Schema::connection($conn)->hasColumn('children', 'baptism_certificate')) {
                $table->longText('baptism_certificate')->nullable()->after('baptism_certificate_file');
            }
        });
    }

    public function down(): void
    {
        $conn = $this->getConnectionName();

        if (! Schema::connection($conn)->hasTable('children')) {
            return;
        }

        Schema::connection($conn)->table('children', function (Blueprint $table) use ($conn) {
            if (Schema::connection($conn)->hasColumn('children', 'baptism_certificate')) {
                $table->dropColumn('baptism_certificate');
            }
        });
    }
};
