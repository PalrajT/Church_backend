<?php

namespace App\Helpers;

use App\Models\System\Church;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ChurchDatabaseProvisioner
{
    /**
     * Validate a database identifier to prevent SQL injection in DDL statements.
     */
    protected function assertSafeDbIdentifier(string $name): string
    {
        if (! preg_match('/^[a-zA-Z0-9_]{1,64}$/', $name)) {
            throw new \InvalidArgumentException('Invalid database identifier.');
        }

        return $name;
    }

    /**
     * Create tenant databases for a church (main + external).
     */
    public function createTenantDatabases(Church $church): void
    {
        try {
            $churchId = (int) $church->id;
            if ($churchId <= 0) {
                throw new \InvalidArgumentException('Invalid church ID for database provisioning.');
            }

            $mainDbName = $this->assertSafeDbIdentifier((string) ($church->db_name ?: "db_church_v{$churchId}"));
            $extDbName = $this->assertSafeDbIdentifier((string) ($church->db_external_name ?: "db_church_external_v{$churchId}"));

            // Create main tenant database
            DB::statement("CREATE DATABASE IF NOT EXISTS `{$mainDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

            // Create external tenant database
            DB::statement("CREATE DATABASE IF NOT EXISTS `{$extDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

            $connectionAttributes = [
                'db_name' => $mainDbName,
                'db_external_name' => $extDbName,
                'db_host' => $church->db_host ?: config('database.connections.mysql.host'),
                'db_port' => $church->db_port ?: config('database.connections.mysql.port'),
                'db_username' => $church->db_username ?: config('database.connections.mysql.username'),
                'db_password' => $church->db_password ?? config('database.connections.mysql.password'),
            ];

            $church->forceFill($connectionAttributes);

            // Persist DB connection info only when backed by a `churches` table
            if (Schema::hasTable('churches')) {
                $church->save();
            }

            // Switch to tenant DBs and run migrations
            $manager = new ChurchDatabaseManager($church);
            $manager->switchToTenant();
            $manager->switchToExternalTenant();

            // Run tenant-specific migrations
            $this->runTenantMigrations($mainDbName);

            // Seed initial data
            $this->seedTenantData($church);

            Log::info("Created tenant databases for church: {$church->name}", [
                'churches_id' => $church->id,
                'main_db' => $mainDbName,
                'external_db' => $extDbName,
            ]);
        } catch (\Exception $e) {
            Log::error("Failed to create tenant databases for church: {$church->name}", [
                'churches_id' => $church->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Run tenant-specific migrations.
     */
    protected function runTenantMigrations(string $dbName): void
    {
        // Create church_form_configs table
        DB::connection('church_tenant')->statement("
            CREATE TABLE IF NOT EXISTS `church_form_configs` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `churches_id` INT UNSIGNED NOT NULL,
                `sacrament` VARCHAR(255) NOT NULL,
                `status` VARCHAR(255) DEFAULT 'active',
                `address_format` VARCHAR(255) DEFAULT 'single_line',
                `show_home_school_toggle` BOOLEAN DEFAULT FALSE,
                `show_teacher_field` BOOLEAN DEFAULT FALSE,
                `school_widget_type` VARCHAR(255) DEFAULT 'dropdown',
                `father_name_required` BOOLEAN DEFAULT TRUE,
                `mobile_maxlength` INT DEFAULT 12,
                `show_baptised_catholic_field` BOOLEAN DEFAULT FALSE,
                `baptism_other_variant` VARCHAR(255) DEFAULT 'full',
                `force_baptism_other_option` BOOLEAN DEFAULT FALSE,
                `show_parental_commitment` BOOLEAN DEFAULT FALSE,
                `show_privacy_policy` BOOLEAN DEFAULT FALSE,
                `privacy_policy_text` TEXT NULL,
                `show_volunteer_help` BOOLEAN DEFAULT FALSE,
                `volunteer_help_label` TEXT NULL,
                `volunteer_help_hint` TEXT NULL,
                `sacrament_conf_disfamily_mode` VARCHAR(255) DEFAULT 'hidden',
                `show_sacramental_preparation` BOOLEAN DEFAULT FALSE,
                `show_volunteer_contribute` BOOLEAN DEFAULT FALSE,
                `show_payment_choice` BOOLEAN DEFAULT FALSE,
                `show_penance_reconciliation` BOOLEAN DEFAULT FALSE,
                `show_received_fhc` BOOLEAN DEFAULT FALSE,
                `step_layout` JSON NULL,
                `field_labels` JSON NULL,
                `created_user_id` INT NULL,
                `updated_user_id` INT NULL,
                `deleted_user_id` INT NULL,
                `created_at` DATETIME NULL,
                `updated_at` DATETIME NULL,
                `deleted_at` DATETIME NULL,
                INDEX `idx_church_id` (`churches_id`),
                UNIQUE KEY `unique_church_sacrament` (`churches_id`, `sacrament`)
            )
        ");

        // Create baptism_church_lists table
        DB::connection('church_tenant')->statement("
            CREATE TABLE IF NOT EXISTS `baptism_church_lists` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `churches_id` INT UNSIGNED NULL,
                `parent_church_id` INT UNSIGNED NULL,
                `church` VARCHAR(255) NULL,
                `name` VARCHAR(255) NOT NULL,
                `status` VARCHAR(255) DEFAULT 'active',
                `sort_order` INT DEFAULT 0,
                `created_user_id` INT NULL,
                `updated_user_id` INT NULL,
                `deleted_user_id` INT NULL,
                `created_at` DATETIME NULL,
                `updated_at` DATETIME NULL,
                `deleted_at` DATETIME NULL,
                INDEX `idx_church_id` (`churches_id`),
                INDEX `idx_parent_church_id` (`parent_church_id`),
                INDEX `idx_name` (`name`),
                INDEX `idx_status` (`status`)
            )
        ");

        // Create teacher_school_mapping table (FormOptionMaster)
        DB::connection('church_tenant')->statement("
            CREATE TABLE IF NOT EXISTS `teacher_school_mapping` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `churches_id` INT UNSIGNED NULL,
                `sacrament` INT UNSIGNED NOT NULL,
                `school_list_id` INT UNSIGNED NULL,
                `teacher_list_id` JSON NULL,
                `status` VARCHAR(255) DEFAULT 'active',
                `sort_order` INT DEFAULT 0,
                `created_user_id` INT NULL,
                `updated_user_id` INT NULL,
                `deleted_user_id` INT NULL,
                `created_at` DATETIME NULL,
                `updated_at` DATETIME NULL,
                `deleted_at` DATETIME NULL,
                INDEX `idx_churches_id` (`churches_id`),
                INDEX `idx_sacrament` (`sacrament`),
                INDEX `idx_school_list_id` (`school_list_id`),
                INDEX `idx_status` (`status`)
            )
        ");
    }

    /**
     * Seed initial data for the tenant.
     */
    protected function seedTenantData(Church $church): void
    {
        // Seed default church form configs for FHC and Confirmation (idempotent for shared DBs)
        DB::connection('church_tenant')->table('church_form_configs')->insertOrIgnore([
            [
                'churches_id' => $church->id,
                'sacrament' => 'fhc',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'churches_id' => $church->id,
                'sacrament' => 'confirmation',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        Log::info("Seeded tenant data for church: {$church->name}");
    }

    /**
     * Drop tenant databases for a church (main + external).
     */
    public function dropTenantDatabase(Church $church): void
    {
        if (! $church->db_name) {
            return;
        }

        try {
            $mainDb = $this->assertSafeDbIdentifier((string) $church->db_name);
            $extDb = $church->db_external_name
                ? $this->assertSafeDbIdentifier((string) $church->db_external_name)
                : null;

            // Drop main tenant database
            DB::statement("DROP DATABASE IF EXISTS `{$mainDb}`");

            // Drop external tenant database
            if ($extDb) {
                DB::statement("DROP DATABASE IF EXISTS `{$extDb}`");
            }

            $church->update([
                'db_name' => null,
                'db_external_name' => null,
                'db_host' => null,
                'db_port' => null,
                'db_username' => null,
                'db_password' => null,
            ]);

            Log::info("Dropped tenant databases for church: {$church->name}", [
                'churches_id' => $church->id,
                'main_db' => $mainDb,
                'external_db' => $extDb,
            ]);
        } catch (\Exception $e) {
            Log::error("Failed to drop tenant databases for church: {$church->name}", [
                'churches_id' => $church->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
