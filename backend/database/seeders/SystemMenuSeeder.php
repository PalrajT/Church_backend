<?php

namespace Database\Seeders;

use App\Models\System\MenuAction;
use App\Models\System\MenuPage;
use Illuminate\Database\Seeder;

class SystemMenuSeeder extends Seeder
{
    public function run(): void
    {
        $tree = [
            [
                'name' => 'Dashboard',
                'ref_key' => 'menu_header_dashboard',
                'display_order' => 1,
                'actions' => ['view'],
                'children' => [
                    [
                        'name' => 'Main Dashboard',
                        'ref_key' => 'menu_pages_main_dashboard',
                        'display_order' => 1,
                        'actions' => ['view', 'export'],
                    ],
                ],
            ],
            [
                'name' => 'Students',
                'ref_key' => 'menu_header_students',
                'display_order' => 2,
                'actions' => ['view'],
                'children' => [
                    [
                        'name' => 'Enrolled Students',
                        'ref_key' => 'menu_pages_students_list',
                        'display_order' => 1,
                        'actions' => ['view', 'create_new', 'edit', 'delete', 'export'],
                    ],
                    [
                        'name' => 'Enrolment Forms',
                        'ref_key' => 'menu_pages_enrolment_forms',
                        'display_order' => 2,
                        'actions' => ['view', 'create_new', 'edit', 'send'],
                    ],
                ],
            ],
            [
                'name' => 'Tray',
                'ref_key' => 'menu_header_tray',
                'display_order' => 3,
                'actions' => ['view'],
                'children' => [
                    [
                        'name' => 'Admission Tray',
                        'ref_key' => 'menu_pages_admission_tray',
                        'display_order' => 1,
                        'actions' => ['view', 'approve', 'reject'],
                    ],
                ],
            ],
            [
                'name' => 'Settings',
                'ref_key' => 'menu_header_settings',
                'display_order' => 4,
                'actions' => ['view'],
                'children' => [
                    [
                        'name' => 'Users',
                        'ref_key' => 'menu_pages_user_login_setting',
                        'display_order' => 1,
                        'actions' => ['view', 'create_new', 'edit', 'save', 'delete', 'change_password'],
                    ],
                    [
                        'name' => 'User Roles',
                        'ref_key' => 'menu_pages_user_roles_setting',
                        'display_order' => 2,
                        'actions' => ['view', 'create_new', 'edit', 'save', 'delete'],
                    ],
                    [
                        'name' => 'Church Management',
                        'ref_key' => 'menu_pages_church_management',
                        'display_order' => 3,
                        'actions' => ['view', 'create_new', 'edit', 'delete'],
                    ],
                    [
                        'name' => 'Email Templates',
                        'ref_key' => 'menu_pages_email_templates',
                        'display_order' => 4,
                        'actions' => ['view', 'create_new', 'edit', 'delete'],
                    ],
                    [
                        'name' => 'Configurations',
                        'ref_key' => 'menu_pages_configurations',
                        'display_order' => 5,
                        'actions' => ['view', 'edit'],
                    ],
                ],
            ],
        ];

        foreach ($tree as $node) {
            $this->seedNode($node, null, 1);
        }
    }

    private function seedNode(array $node, ?int $parentId, int $level): void
    {
        $page = MenuPage::updateOrCreate(
            ['ref_key' => $node['ref_key']],
            [
                'name' => $node['name'],
                'parent_id' => $parentId,
                'level' => $level,
                'display_order' => $node['display_order'] ?? 0,
                'active_status' => true,
            ]
        );

        foreach ($node['actions'] ?? [] as $actionKey) {
            MenuAction::updateOrCreate(
                ['menu_page_id' => $page->id, 'action_key' => $actionKey],
                [
                    'name' => ucwords(str_replace('_', ' ', $actionKey)),
                    'active_status' => true,
                ]
            );
        }

        foreach ($node['children'] ?? [] as $child) {
            $this->seedNode($child, $page->id, $level + 1);
        }
    }
}
