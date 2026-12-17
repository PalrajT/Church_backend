<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            SystemMenuSeeder::class,
            RoleSeeder::class,
            TypeSeeder::class,
            ChurchFormConfigSeeder::class,
            SchoolAndTeacherSeeder::class,
            BaptismChurchListSeeder::class,
            UserSeeder::class,
            ExternalFormConfigSeeder::class,
        ]);
    }
}
