<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use Database\Seeders\SamplesCollectionSeeder;
use Tests\TestCase;

/**
 * Queries against POST /airr/v1/clone and GET /airr/v1/clone/{clone_id}.
 *
 * Expected counts depend on database/seeders/clone.json: 3 clones, clone-8-1
 * and clone-8-2 (both IGHV4-39*01) in repertoire 8 and clone-9-1 in
 * repertoire 9. Filters on indexed fields and facets on repertoire_id go
 * through the optimized query path, others through the regular one.
 */
class CloneTest extends TestCase
{
    protected $uri = '/airr/v1/clone';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(SamplesCollectionSeeder::class);
        $this->seed(AirrCollectionsSeeder::class);
    }

    /** @test */
    public function all_clones()
    {
        $response = $this->postJsonString($this->uri, '{}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertIsArray($t['Info']);
        $this->assertEquals(['clone-8-1', 'clone-8-2', 'clone-9-1'], array_column($t['Clone'], 'clone_id'));
        $this->assertEquals(7, $t['Clone'][0]['clone_count']);
        $this->assertEquals('5d2cd9eb9a6c030b30832bdb,5d2cd9eb9a6c030b30832bdd', $t['Clone'][0]['sequences']);
        // iReceptor gene fields are mapped to their AIRR names
        $this->assertEquals('IGHV4-39', $t['Clone'][0]['v_gene']);
    }

    /** @test */
    public function filter_on_indexed_field()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "v_call", "value": "IGHV4-39*01"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertEquals(['clone-8-1', 'clone-8-2'], array_column($t['Clone'], 'clone_id'));
    }

    /** @test */
    public function junction_aa_contains()
    {
        // optimized as a search on the substring field
        $s = '{"filters": {"op": "contains", "content": {"field": "junction_aa", "value": "ARHL"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['clone-8-1'], array_column($t['Clone'], 'clone_id'));
    }

    /** @test */
    public function filter_greater_or_equal()
    {
        $s = '{"filters": {"op": ">=", "content": {"field": "clone_count", "value": 2}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['clone-8-1', 'clone-8-2'], array_column($t['Clone'], 'clone_id'));
    }

    /** @test */
    public function facets_on_repertoire_id()
    {
        $response = $this->postJsonString($this->uri, '{"facets": "repertoire_id"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertEquals(['8' => 2, '9' => 1], $this->facetCounts($t, 'repertoire_id'));
    }

    /** @test */
    public function facets_on_other_field()
    {
        $response = $this->postJsonString($this->uri, '{"facets": "j_call"}');
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['IGHJ4*02' => 2, 'IGHJ6*02' => 1], $this->facetCounts($t, 'j_call'));
    }

    /** @test */
    public function invalid_JSON()
    {
        $response = $this->postJsonString($this->uri, '{"size": ');
        $response->assertStatus(400);
    }

    /** @test */
    public function single_clone()
    {
        $response = $this->getJson($this->uri . '/clone-9-1');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json');

        $t = $this->responseJson($response);
        $this->assertCount(1, $t['Clone']);
        $this->assertEquals('clone-9-1', $t['Clone'][0]['clone_id']);
        $this->assertEquals('IGHV1-18*01', $t['Clone'][0]['v_call']);
    }

    /** @test */
    public function single_clone_not_found()
    {
        $response = $this->getJson($this->uri . '/no-such-clone');
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals([], $t['Clone']);
    }
}
