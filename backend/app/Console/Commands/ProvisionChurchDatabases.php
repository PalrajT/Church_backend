<?php

namespace App\Console\Commands;

use App\Helpers\ChurchDatabaseProvisioner;
use App\Models\System\Church;
use Illuminate\Console\Command;

class ProvisionChurchDatabases extends Command
{
    protected $signature = 'church:provision {church_id? : Optional parish/church ID from config/churches.php}';

    protected $description = 'Provision and seed main and external tenant databases for configured churches.';

    public function handle(ChurchDatabaseProvisioner $provisioner): int
    {
        $churchId = $this->argument('church_id');

        $churches = $churchId
            ? collect([Church::findConfig($churchId)])->filter()
            : Church::activeFromConfig();

        if ($churches->isEmpty()) {
            $this->error('No matching configured church found.');

            return self::FAILURE;
        }

        foreach ($churches as $church) {
            $this->info("Provisioning databases for [{$church->id}] {$church->name} ({$church->db_name} / {$church->db_external_name})...");
            $provisioner->createTenantDatabases($church);
        }

        $this->info('Church database provisioning complete.');

        return self::SUCCESS;
    }
}
