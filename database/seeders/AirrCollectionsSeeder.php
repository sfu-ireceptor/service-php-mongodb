<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

// seeds the repertoire, cell, expression, reactivity, clone and stat collections with
//  a small subset of the covid19-1.ireceptor.org repository, converted from its ADC API
//  responses back to repository fields using the AIRR-iReceptor mapping file.
//  This replaces the repertoires seeded by SamplesCollectionSeeder. No repository has
//  receptor data, so the receptor collection is left empty
class AirrCollectionsSeeder extends Seeder
{
    // collection => seed file
    protected $collections = [
        'samples' => 'samples_covid19.json',
        'cell' => 'cell.json',
        'expression' => 'expression.json',
        'reactivity' => 'reactivity.json',
        'clone' => 'clone.json',
        'stat' => 'stat.json',
        'receptor' => null,
    ];

    public function run()
    {
        foreach ($this->collections as $collection => $file) {
            // delete existing collection
            DB::table($collection)->delete();

            if ($file == null) {
                continue;
            }

            // get data
            $json = File::get(database_path('seeders/' . $file));
            $data = json_decode($json, true);

            // add to collection
            DB::table($collection)->insert($data);
        }
    }
}
