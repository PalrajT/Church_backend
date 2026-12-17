<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

trait UsesTenantDb
{
    /**
     * Apply single-database church scoping when not using a dedicated tenant database.
     */
    public static function bootUsesTenantDb(): void
    {
        static::addGlobalScope('church', function (Builder $builder) {
            if (! app()->bound('request')) {
                return;
            }

            $request = request();
            $user = $request->user();
            if ($user && method_exists($user, 'isSuperUser') && $user->isSuperUser()) {
                return;
            }

            $churchId = $request->attributes->get('churches_id');
            if ($churchId && in_array('churches_id', $builder->getModel()->getFillable(), true)) {
                $builder->where($builder->getModel()->getTable().'.churches_id', $churchId);
            }
        });
    }

    /**
     * Get the database connection name for this model.
     * Uses tenant DB if available, otherwise defaults to main connection.
     */
    public function getConnectionName()
    {
        // Use tenant DB if available and configured
        if (request()->attributes->get('use_tenant_db')) {
            return 'church_tenant';
        }

        // Fall back to default connection
        return config('database.default');
    }

    /**
     * Remove the global scope — useful for super user queries.
     */
    public static function withoutChurchScope(): Builder
    {
        return static::withoutGlobalScope('church');
    }
}
