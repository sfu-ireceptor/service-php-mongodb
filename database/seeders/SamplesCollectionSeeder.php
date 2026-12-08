<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class SamplesCollectionSeeder extends Seeder
{
    public function run()
    {
        // delete existing collection
        DB::table('samples')->delete();

        // get data
        $json = File::get(database_path('seeders/samples.json'));
        $data = json_decode($json, true);

        foreach ($data as $t) {
            // add to collection
            DB::collection('samples')->insert($t);
        }
    }
}
