<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

// seeds the cell, clone, expression, receptor, reactivity and stat collections.
//  Records link to the repertoires in samples.json through repertoire_id and
//  ir_annotation_set_metadata_id_* (the repertoire's ir_annotation_set_metadata_id)
class AirrCollectionsSeeder extends Seeder
{
    protected $collections = ['cell', 'clone', 'expression', 'receptor', 'reactivity', 'stat'];

    public function run()
    {
        foreach ($this->collections as $collection) {
            // delete existing collection
            DB::table($collection)->delete();

            // get data
            $json = File::get(database_path('seeders/' . $collection . '.json'));
            $data = json_decode($json, true);

            // add to collection
            DB::table($collection)->insert($data);
        }
    }
}
