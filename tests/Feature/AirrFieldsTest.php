<?php

namespace Tests\Feature;

use App\AirrReactivity;
use App\FileMapping;
use Database\Seeders\AirrCollectionsSeeder;
use Database\Seeders\SamplesCollectionSeeder;
use Database\Seeders\SequencesCollectionSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A response with no fields or include_fields returns every AIRR field in the mapping
 * file (ir_adc_api_response), with null for those a record doesn't have. This holds
 * on every query path: the regular path, the optimized path (a filter on an indexed
 * field such as repertoire_id) and the single-ID endpoints.
 *
 * Repertoires are not checked field by field: their AIRR fields are deeply nested and
 * some objects (subject.genotype) are stored whole. RepertoireWithIdTest checks that
 * single repertoires match the list response. There is no receptor data to check.
 */
class AirrFieldsTest extends TestCase
{
    // fails unless each record in the $list of the response has every AIRR field
    //  of the given mapping file classes
    private function assertAllAirrFields($response, $list, $classes, $path = 'single')
    {
        $response->assertStatus(200);
        $records = $this->responseJson($response)[$list];
        $this->assertNotEmpty($records, "$path: no $list records to check");
        $fields = array_filter(array_keys(FileMapping::createMappingArray('ir_adc_api_response', 'ir_adc_api_response', ['ir_class' => $classes])));
        $this->assertNotEmpty($fields);
        foreach ($records as $i => $record) {
            foreach ($fields as $field) {
                $this->assertTrue(Arr::has($record, $field), "$path: $list record $i has no $field");
            }
        }
    }

    private function paths($uri, $repertoire_id, $other_filter)
    {
        return [
            'regular' => $this->postJsonString($uri, json_encode(['filters' => $other_filter])),
            'optimized' => $this->postJsonString($uri, json_encode(['filters' => ['op' => '=', 'content' => ['field' => 'repertoire_id', 'value' => $repertoire_id]]])),
        ];
    }

    #[Test]
    public function rearrangement_fields()
    {
        $this->seed(SamplesCollectionSeeder::class);
        $this->seed(SequencesCollectionSeeder::class);
        $classes = ['rearrangement', 'ir_rearrangement', 'Rearrangement', 'IR_Rearrangement'];
        foreach ($this->paths('/airr/v1/rearrangement', '9', ['op' => '>=', 'content' => ['field' => 'junction_aa_length', 'value' => 0]]) as $path => $response) {
            $this->assertAllAirrFields($response, 'Rearrangement', $classes, $path);
        }
        $this->assertAllAirrFields($this->getJson('/airr/v1/rearrangement/5d2cd9eb9a6c030b30832c00'), 'Rearrangement', $classes);
    }

    #[Test]
    public function cell_fields()
    {
        $this->seed(AirrCollectionsSeeder::class);
        $classes = ['cell', 'ir_cell', 'Cell', 'IR_Cell'];
        foreach ($this->paths('/airr/v1/cell', '64d2a21b8ab142c7479d0f13', ['op' => '=', 'content' => ['field' => 'adc_annotation_cell_id', 'value' => 'ACGATGTTCTTGAGGT-6']]) as $path => $response) {
            $this->assertAllAirrFields($response, 'Cell', $classes, $path);
        }
        $this->assertAllAirrFields($this->getJson('/airr/v1/cell/64d2b5ed73a887b62fb39ad3'), 'Cell', $classes);
    }

    #[Test]
    public function clone_fields()
    {
        $this->seed(AirrCollectionsSeeder::class);
        $classes = ['clone', 'ir_clone', 'Clone', 'IR_Clone'];
        foreach ($this->paths('/airr/v1/clone', 'PRJCA002413-LRS1-IG-CLONE', ['op' => '>=', 'content' => ['field' => 'junction_length', 'value' => 0]]) as $path => $response) {
            $this->assertAllAirrFields($response, 'Clone', $classes, $path);
        }
        $this->assertAllAirrFields($this->getJson('/airr/v1/clone/64124b5de369913e67511202'), 'Clone', $classes);
    }

    #[Test]
    public function expression_fields()
    {
        $this->seed(AirrCollectionsSeeder::class);
        $classes = ['geneexpression', 'cellexpression', 'ir_expression', 'GeneExpression', 'CellExpression', 'IR_Expression'];
        foreach ($this->paths('/airr/v1/expression', '64d2a21b8ab142c7479d0f13', ['op' => '>=', 'content' => ['field' => 'value', 'value' => 0]]) as $path => $response) {
            $this->assertAllAirrFields($response, 'CellExpression', $classes, $path);
        }
    }

    #[Test]
    public function reactivity_fields()
    {
        $this->seed(AirrCollectionsSeeder::class);
        foreach ($this->paths('/airr/v1/reactivity', '64d2a21b8ab142c7479d0f13', ['op' => '=', 'content' => ['field' => 'antigen.label', 'value' => 'ORF3a']]) as $path => $response) {
            $this->assertAllAirrFields($response, 'Reactivity', AirrReactivity::getMapClasses(), $path);
        }
    }

    /**
     * rev_comp stored as a boolean is returned unchanged, and the older '+'/'-' form
     * is converted to a boolean, on every query path.
     */
    #[Test]
    public function rev_comp_values()
    {
        $this->seed(SamplesCollectionSeeder::class);
        DB::table('sequences')->delete();
        // stored value => returned value
        $stored = [
            'bool-true' => [true, true],
            'bool-false' => [false, false],
            'minus' => ['-', true],
            'plus' => ['+', false],
            'missing' => [null, null],
        ];
        foreach ($stored as $sequence_id => [$rev_comp]) {
            DB::table('sequences')->insert(['sequence_id' => $sequence_id, 'repertoire_id' => '9', 'rev_comp' => $rev_comp]);
        }

        $uri = '/airr/v1/rearrangement';
        foreach ($stored as $sequence_id => [, $rev_comp]) {
            $responses = [
                'single' => $this->getJson("$uri/$sequence_id"),
                'regular' => $this->postJsonString($uri, json_encode(['filters' => ['op' => 'in', 'content' => ['field' => 'sequence_id', 'value' => [$sequence_id]]]])),
                'optimized' => $this->postJsonString($uri, json_encode(['filters' => ['op' => 'and', 'content' => [
                    ['op' => '=', 'content' => ['field' => 'repertoire_id', 'value' => '9']],
                    ['op' => '=', 'content' => ['field' => 'sequence_id', 'value' => $sequence_id]],
                ]]])),
            ];
            foreach ($responses as $path => $response) {
                $records = $this->responseJson($response)['Rearrangement'];
                $this->assertCount(1, $records, "$path $sequence_id");
                $this->assertSame($rev_comp, $records[0]['rev_comp'], "$path $sequence_id rev_comp");
            }
        }
    }
}
