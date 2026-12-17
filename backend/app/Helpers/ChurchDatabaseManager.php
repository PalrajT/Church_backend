<?php

namespace App\Helpers;

use App\Models\System\Church;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ChurchDatabaseManager
{
    protected Church $church;

    public function __construct(Church $church)
    {
        $this->church = $church;
    }

    /**
     * Switch to the tenant database for this church.
     */
    public function switchToTenant(): void
    {
        if (! $this->church->db_name) {
            throw new \Exception("No database configured for church: {$this->church->name}");
        }

        $this->configureConnection('church_tenant', $this->church->db_name);

        Log::info('Switched to tenant database', [
            'churches_id' => $this->church->id,
            'database' => $this->church->db_name,
        ]);
    }

    /**
     * Switch both `church_external_tenant` and `mysql_external` to this church's external DB.
     */
    public function switchToExternalTenant(): void
    {
        if (! $this->church->db_external_name) {
            throw new \Exception("No external database configured for church: {$this->church->name}");
        }

        $this->configureConnection('church_external_tenant', $this->church->db_external_name);
        $this->configureConnection('mysql_external', $this->church->db_external_name);

        Log::info('Switched to external tenant database', [
            'churches_id' => $this->church->id,
            'database' => $this->church->db_external_name,
        ]);
    }

    /**
     * Configure, reconnect, and verify a named MySQL tenant connection.
     */
    protected function configureConnection(string $connectionName, string $databaseName): void
    {
        if (empty($this->church->db_host) || empty($this->church->db_username)) {
            throw new \Exception("Incomplete database credentials for church: {$this->church->name}");
        }

        config([
            "database.connections.{$connectionName}" => [
                'driver' => 'mysql',
                'host' => $this->church->db_host,
                'port' => $this->church->db_port ?? 3306,
                'database' => $databaseName,
                'username' => $this->church->db_username,
                'password' => $this->church->db_password ?? '',
                'charset' => $this->church->db_charset ?? 'utf8mb4',
                'collation' => $this->church->db_collation ?? 'utf8mb4_unicode_ci',
                'prefix' => '',
            ],
        ]);

        DB::purge($connectionName);
        DB::reconnect($connectionName);

        try {
            DB::connection($connectionName)->getPdo();
        } catch (\Exception $e) {
            DB::purge($connectionName);
            throw new \Exception("Failed to connect to {$connectionName} ({$databaseName}) for church: {$this->church->name}. {$e->getMessage()}");
        }
    }

    /**
     * Get the master database connection name.
     */
    public function getMasterConnection(): string
    {
        return 'mysql';
    }

    /**
     * Check if this church has a tenant database configured.
     */
    public function hasTenantDatabase(): bool
    {
        return ! empty($this->church->db_name);
    }

    /**
     * Check if this church has an external tenant database configured.
     */
    public function hasExternalDatabase(): bool
    {
        return ! empty($this->church->db_external_name);
    }

    /**
     * Get the tenant database connection name.
     */
    public function getTenantConnection(): string
    {
        return 'church_tenant';
    }

    /**
     * Get the external tenant database connection name.
     */
    public function getExternalTenantConnection(): string
    {
        return 'mysql_external';
    }
}
