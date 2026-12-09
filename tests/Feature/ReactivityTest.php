<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use Database\Seeders\SamplesCollectionSeeder;
use Tests\TestCase;

/**
 * Queries against POST /airr/v1/reactivity.
 *
 * Expected counts depend on database/seeders/reactivity.json: 2 reactivity
 * records, reactivity-1 in repertoire 8 and reactivity-2 in repertoire 9.
 */
class ReactivityTest extends TestCase
{
    protected $uri = '/airr/v1/reactivity';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(SamplesCollectionSeeder::class);
        $this->seed(AirrCollectionsSeeder::class);
    }

    /** @test */
    public function all_reactivity()
    {
        $response = $this->postJsonString($this->uri, '{}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertIsArray($t['Info']);
        $this->assertEquals(['reactivity-1', 'reactivity-2'], array_column($t['Reactivity'], 'reactivity_id'));

        // antigen and antigen_id are returned as an ontology object
        $this->assertEquals(['label' => 'Myelin basic protein', 'id' => 'UNIPROT:P02686'], $t['Reactivity'][0]['antigen']);
        $this->assertEquals(1.75, $t['Reactivity'][0]['reactivity_value']);
    }

    /** @test */
    public function filter_on_repertoire_id()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "repertoire_id", "value": "9"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['reactivity-2'], array_column($t['Reactivity'], 'reactivity_id'));
    }

    /** @test */
    public function filter_on_ontology_id()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "antigen.id", "value": "UNIPROT:P02686"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['reactivity-1'], array_column($t['Reactivity'], 'reactivity_id'));
    }

    /** @test */
    public function facets_on_repertoire_id()
    {
        $response = $this->postJsonString($this->uri, '{"facets": "repertoire_id"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertEquals(['8' => 1, '9' => 1], $this->facetCounts($t, 'repertoire_id'));
    }

    /** @test */
    public function invalid_JSON()
    {
        $response = $this->postJsonString($this->uri, '{"size": ');
        $response->assertStatus(400);
    }
}
