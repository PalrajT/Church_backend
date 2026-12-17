<?php

namespace Database\Seeders;

use App\Models\User\Type;
use Illuminate\Database\Seeder;

class TypeSeeder extends Seeder
{
    public function run(): void
    {
        Type::updateOrCreate(['id' => 1], ['name' => 'Administrator']);

        // Keep database strictly limited to allowed types
        Type::where('name', '!=', 'Administrator')->delete();
    }
}
