<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use Database\Seeders\SamplesCollectionSeeder;
use Tests\TestCase;

/**
 * Queries against POST /airr/v1/receptor.
 *
 * Expected counts depend on database/seeders/receptor.json: 2 Ig receptors,
 * receptor-1 (IGH/IGK) and receptor-2 (IGH/IGL).
 */
class ReceptorTest extends TestCase
{
    protected $uri = '/airr/v1/receptor';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(SamplesCollectionSeeder::class);
        $this->seed(AirrCollectionsSeeder::class);
    }

    /** @test */
    public function all_receptors()
    {
        $response = $this->postJsonString($this->uri, '{}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertIsArray($t['Info']);
        $this->assertEquals(['receptor-1', 'receptor-2'], array_column($t['Receptor'], 'receptor_id'));
        $this->assertEquals('IGK', $t['Receptor'][0]['receptor_variable_domain_2_locus']);
        $this->assertEquals('IEDB_RECEPTOR:1', $t['Receptor'][0]['receptor_ref']);
    }

    /** @test */
    public function filter_on_field()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "receptor_variable_domain_2_locus", "value": "IGL"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['receptor-2'], array_column($t['Receptor'], 'receptor_id'));
    }

    /** @test */
    public function facets_on_field()
    {
        $response = $this->postJsonString($this->uri, '{"facets": "receptor_type"}');
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['Ig' => 2], $this->facetCounts($t, 'receptor_type'));
    }

    /** @test */
    public function invalid_JSON()
    {
        $response = $this->postJsonString($this->uri, '{"size": ');
        $response->assertStatus(400);
    }
}
