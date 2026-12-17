<?php

namespace Database\Seeders;

use App\Models\Settings\SchoolList;
use App\Models\Settings\TeacherList;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SchoolAndTeacherSeeder extends Seeder
{
    public function run(): void
    {
        $schools = [
            ['id' => 8, 'churches_id' => 3, 'name' => 'Bray School Project', 'type' => 'Catholic school', 'status' => 'active', 'sort_order' => 8, 'registration_fees' => 30.00, 'meeting_location' => "St. Fergal's Church"],
            ['id' => 6, 'churches_id' => 4, 'name' => 'New Court School', 'type' => 'Catholic school', 'status' => 'active', 'sort_order' => 6, 'registration_fees' => 80.00, 'meeting_location' => 'Holy Redeemer Side Chapel'],
            ['id' => 3, 'churches_id' => 2, 'name' => 'Ravenswell School', 'type' => 'Catholic school', 'status' => 'active', 'sort_order' => 3, 'registration_fees' => 30.00, 'meeting_location' => "St. Peter's Parish Centre"],
            ['id' => 10, 'churches_id' => 1, 'name' => "St Machanogue's", 'type' => 'Catholic school', 'status' => 'active', 'sort_order' => 10, 'registration_fees' => 0.00, 'meeting_location' => 'Managed by Enniskerry'],
            ['id' => 9, 'churches_id' => 1, 'name' => "St Mary's", 'type' => 'Catholic school', 'status' => 'active', 'sort_order' => 9, 'registration_fees' => 0.00, 'meeting_location' => 'Managed by Enniskerry'],
            ['id' => 11, 'churches_id' => 1, 'name' => "St Patrick's", 'type' => 'Catholic school', 'status' => 'active', 'sort_order' => 11, 'registration_fees' => 0.00, 'meeting_location' => 'Managed by Enniskerry'],
            ['id' => 5, 'churches_id' => 4, 'name' => "St. Andrew's School", 'type' => 'Non-Catholic school', 'status' => 'active', 'sort_order' => 5, 'registration_fees' => 80.00, 'meeting_location' => 'Holy Redeemer Side Chapel'],
            ['id' => 1, 'churches_id' => 4, 'name' => "St. Cronan's School", 'type' => 'Catholic school', 'status' => 'active', 'sort_order' => 1, 'registration_fees' => 40.00, 'meeting_location' => 'Holy Redeemer Side Chapel'],
            ['id' => 7, 'churches_id' => 3, 'name' => "St. Fergal's School", 'type' => 'Catholic school', 'status' => 'active', 'sort_order' => 7, 'registration_fees' => 30.00, 'meeting_location' => "St. Fergal's Church"],
            ['id' => 2, 'churches_id' => 4, 'name' => "St. Patrick's School", 'type' => 'Catholic school', 'status' => 'active', 'sort_order' => 2, 'registration_fees' => 40.00, 'meeting_location' => 'Holy Redeemer Side Chapel'],
            ['id' => 4, 'churches_id' => 2, 'name' => "St. Peter's School", 'type' => 'Catholic school', 'status' => 'active', 'sort_order' => 4, 'registration_fees' => 30.00, 'meeting_location' => "St. Peter's Parish Centre"],
        ];

        foreach ($schools as $school) {
            $id = $school['id'];
            unset($school['id']);
            $school['created_at'] = now();
            $school['updated_at'] = now();
            DB::table('school_lists')->updateOrInsert(['id' => $id], $school);
        }

        $teachers = [
            ['churches_id' => 3, 'title' => null, 'name' => 'B. Sch Project Teacher', 'class' => null, 'school' => "Bray School Project, St. Fergal's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 1],
            ['churches_id' => 3, 'title' => 'Mr.', 'name' => 'O. Connor', 'class' => null, 'school' => "Bray School Project, St. Fergal's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 2],
            ['churches_id' => 3, 'title' => 'Ms.', 'name' => 'Burt', 'class' => null, 'school' => "Bray School Project, St. Fergal's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 3],
            ['churches_id' => 3, 'title' => 'Ms.', 'name' => 'Creamer', 'class' => null, 'school' => "Bray School Project, St. Fergal's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 4],
            ['churches_id' => 3, 'title' => 'Ms.', 'name' => 'Grace', 'class' => null, 'school' => "Bray School Project, St. Fergal's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 5],
            ['churches_id' => 3, 'title' => 'Ms.', 'name' => 'Gray', 'class' => null, 'school' => "Bray School Project, St. Fergal's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 6],
            ['churches_id' => 3, 'title' => 'Ms.', 'name' => "O'Sullivan", 'class' => null, 'school' => "Bray School Project, St. Fergal's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 7],
            ['churches_id' => 4, 'title' => null, 'name' => '2nd Class Teacher', 'class' => null, 'school' => 'New Court School', 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 8],
            ['churches_id' => 4, 'title' => null, 'name' => '6th Class Teacher', 'class' => null, 'school' => 'New Court School', 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 9],
            ['churches_id' => 2, 'title' => 'Mr.', 'name' => 'Smith', 'class' => null, 'school' => 'Ravenswell School', 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 10],
            ['churches_id' => 2, 'title' => 'Ms.', 'name' => 'Crimmins', 'class' => null, 'school' => 'Ravenswell School', 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 11],
            ['churches_id' => 2, 'title' => 'Ms.', 'name' => 'Duane', 'class' => null, 'school' => 'Ravenswell School', 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 12],
            ['churches_id' => 2, 'title' => 'Ms.', 'name' => 'Ni Eochagain', 'class' => null, 'school' => 'Ravenswell School', 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 13],
            ['churches_id' => 2, 'title' => 'Ms.', 'name' => 'Spain', 'class' => null, 'school' => 'Ravenswell School', 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 14],
            ['churches_id' => 2, 'title' => 'Ms.', 'name' => 'Tester', 'class' => null, 'school' => 'Ravenswell School', 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 15],
            ['churches_id' => 1, 'title' => null, 'name' => '2nd Class Teacher', 'class' => null, 'school' => "St Mary's", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 16],
            ['churches_id' => 1, 'title' => null, 'name' => '6th Class Teacher', 'class' => null, 'school' => "St Mary's", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 17],
            ['churches_id' => 4, 'title' => null, 'name' => '2nd Class Teacher', 'class' => null, 'school' => "St. Andrew's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 18],
            ['churches_id' => 4, 'title' => null, 'name' => '6th Class Teacher', 'class' => null, 'school' => "St. Andrew's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 19],
            ['churches_id' => 4, 'title' => 'Mr.', 'name' => 'Karl O Broin', 'class' => null, 'school' => "St. Cronan's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 20],
            ['churches_id' => 4, 'title' => 'Mr.', 'name' => 'Kevin Vance', 'class' => null, 'school' => "St. Cronan's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 21],
            ['churches_id' => 4, 'title' => 'Mr.', 'name' => 'Tom Magee', 'class' => null, 'school' => "St. Cronan's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 22],
            ['churches_id' => 4, 'title' => 'Ms.', 'name' => 'Aoife Duignan', 'class' => null, 'school' => "St. Cronan's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 23],
            ['churches_id' => 4, 'title' => 'Ms.', 'name' => 'Megan McCluskey', 'class' => null, 'school' => "St. Cronan's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 24],
            ['churches_id' => 4, 'title' => 'Ms.', 'name' => 'Cathy Freeman', 'class' => null, 'school' => "St. Patrick's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 25],
            ['churches_id' => 4, 'title' => 'Ms.', 'name' => 'Chelsea Thompson', 'class' => null, 'school' => "St. Patrick's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 26],
            ['churches_id' => 4, 'title' => 'Ms.', 'name' => 'Clodagh Ni Riain', 'class' => null, 'school' => "St. Patrick's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 27],
            ['churches_id' => 4, 'title' => 'Ms.', 'name' => 'Elenor Lematti', 'class' => null, 'school' => "St. Patrick's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 28],
            ['churches_id' => 4, 'title' => 'Ms.', 'name' => 'Emily-Jane Soraghan', 'class' => null, 'school' => "St. Patrick's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 29],
            ['churches_id' => 4, 'title' => 'Ms.', 'name' => 'Kate Hickey', 'class' => null, 'school' => "St. Patrick's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 30],
            ['churches_id' => 4, 'title' => 'Ms.', 'name' => 'Rebecca Dunne or Ms. Ciara Ryan', 'class' => null, 'school' => "St. Patrick's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 31],
            ['churches_id' => 2, 'title' => 'Ms.', 'name' => 'Conway', 'class' => null, 'school' => "St. Peter's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 32],
            ['churches_id' => 2, 'title' => 'Ms.', 'name' => 'Martin', 'class' => null, 'school' => "St. Peter's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 33],
            ['churches_id' => 3, 'title' => 'Mr.', 'name' => 'Donovan', 'class' => 'class 1', 'school' => "Bray School Project, St. Fergal's School", 'email' => 'tysonlucus217@gmail.com', 'status' => 'active', 'sort_order' => 34],
        ];

        foreach ($teachers as $teacher) {
            TeacherList::firstOrCreate(
                ['churches_id' => $teacher['churches_id'], 'name' => $teacher['name'], 'school' => $teacher['school']],
                $teacher
            );
        }
    }
}
