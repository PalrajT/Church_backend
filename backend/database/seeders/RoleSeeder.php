<?php

namespace Database\Seeders;

use App\Models\System\MenuPage;
use App\Models\User\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        Role::updateOrCreate(
            ['name' => 'Super User'],
            [
                'description' => 'Global super user with unrestricted access across all parishes.',
                'super_user_role' => true,
                'user_access_menu_pages' => null,
                'active_status' => true,
            ]
        );

        // Grant Administrator all seeded menu pages & actions by default if not yet configured
        $adminRole = Role::firstOrNew(['name' => 'Administrator']);
        $adminPermissions = $adminRole->user_access_menu_pages;
        if (empty($adminPermissions)) {
            $pages = MenuPage::with('actions')->where('active_status', true)->get();
            if ($pages->isNotEmpty()) {
                $adminPermissions = [];
                foreach ($pages as $page) {
                    $actionIds = $page->actions->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                    $adminPermissions[(string) $page->id] = $actionIds;
                }
            }
        }

        $adminRole->fill([
            'description' => $adminRole->description ?? 'Parish administrator.',
            'super_user_role' => false,
            'user_access_menu_pages' => $adminPermissions,
            'active_status' => true,
        ]);
        $adminRole->save();
    }
}
