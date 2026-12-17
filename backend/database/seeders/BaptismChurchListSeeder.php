<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BaptismChurchListSeeder extends Seeder
{
    public function run(): void
    {
        $churches = [
            ['churches_id' => '1', 'church_name' => "Curtlestown (St Patrick's)", 'status' => 'Active', 'sort_order' => 0],
            ['churches_id' => '1', 'church_name' => "Enniskerry (St Mary's)", 'status' => 'Active', 'sort_order' => 0],
            ['churches_id' => '2,3,4', 'church_name' => 'Holy Redeemer Church', 'status' => 'Active', 'sort_order' => 0],
            ['churches_id' => '1', 'church_name' => "Kimachanogue (St Machanogue's)", 'status' => 'Active', 'sort_order' => 0],
            ['churches_id' => '1,2,3,4', 'church_name' => 'Other', 'status' => 'Active', 'sort_order' => 0],
            ['churches_id' => '2,3,4', 'church_name' => 'Queen of Peace Church', 'status' => 'Active', 'sort_order' => 0],
            ['churches_id' => '2,3,4', 'church_name' => "St Mary's Enniskerry", 'status' => 'Active', 'sort_order' => 0],
            ['churches_id' => '2,3,4', 'church_name' => "St. Fergal's Church", 'status' => 'Active', 'sort_order' => 0],
            ['churches_id' => '2,3,4', 'church_name' => "St. Peter's Church", 'status' => 'Active', 'sort_order' => 0],
        ];

        foreach ($churches as $church) {
            DB::table('baptism_church_lists')->updateOrInsert(
                ['church_name' => $church['church_name']],
                $church
            );
        }
    }
}
