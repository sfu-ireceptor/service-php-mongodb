<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use Database\Seeders\SamplesCollectionSeeder;
use Tests\TestCase;

/**
 * Queries against POST /airr/v1/cell and GET /airr/v1/cell/{cell_id}.
 *
 * Expected counts depend on database/seeders/cell.json: 3 cells, cell-8-1 and
 * cell-8-2 in repertoire 8 and cell-9-1 in repertoire 9. Only cell-8-2 has
 * virtual_pairing set. Filters and facets on repertoire_id go through the
 * optimized query path, other fields through the regular one.
 */
class CellTest extends TestCase
{
    protected $uri = '/airr/v1/cell';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(SamplesCollectionSeeder::class);
        $this->seed(AirrCollectionsSeeder::class);
    }

    /** @test */
    public function all_cells()
    {
        $response = $this->postJsonString($this->uri, '{}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertIsArray($t['Info']);
        $this->assertEquals(['cell-8-1', 'cell-8-2', 'cell-9-1'], array_column($t['Cell'], 'cell_id'));

        // arrays are returned as comma-separated strings, as the mapping types them as string
        $this->assertEquals('5d2cd9eb9a6c030b30832bdb,5d2cd9eb9a6c030b30832bdd', $t['Cell'][0]['rearrangements']);
        $this->assertFalse($t['Cell'][0]['virtual_pairing']);

        // required fields missing from the database are returned as null
        $this->assertArrayHasKey('expression_raw_doi', $t['Cell'][0]);
        $this->assertNull($t['Cell'][0]['expression_raw_doi']);
    }

    /** @test */
    public function filter_on_repertoire_id()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "repertoire_id", "value": "9"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertEquals(['cell-9-1'], array_column($t['Cell'], 'cell_id'));
        $this->assertEquals('9', $t['Cell'][0]['repertoire_id']);
    }

    /** @test */
    public function filter_on_boolean()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "virtual_pairing", "value": true}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['cell-8-2'], array_column($t['Cell'], 'cell_id'));
        $this->assertTrue($t['Cell'][0]['virtual_pairing']);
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
        $response = $this->postJsonString($this->uri, '{"facets": "expression_study_method"}');
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['flow_cytometry' => 2, 'single-cell_transcriptome' => 1], $this->facetCounts($t, 'expression_study_method'));
    }

    /** @test */
    public function fields_size_and_from()
    {
        $s = '{"fields": ["cell_id"], "size": 2, "from": 1}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals([['cell_id' => 'cell-8-2'], ['cell_id' => 'cell-9-1']], $t['Cell']);
    }

    /** @test */
    public function tsv_download()
    {
        $response = $this->postJsonString($this->uri, '{"format": "tsv"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'text/tsv; charset=utf-8');
        $response->assertHeader('content-disposition', 'attachment;filename="data.tsv"');

        $lines = explode("\n", trim($this->responseBody($response)));
        $this->assertCount(4, $lines);

        $header = explode("\t", $lines[0]);
        $this->assertEquals('cell_id', $header[0]);
        $this->assertContains('virtual_pairing', $header);

        // booleans are T/F in TSV
        $row = explode("\t", $lines[2]);
        $this->assertEquals('cell-8-2', $row[0]);
        $this->assertEquals('T', $row[array_search('virtual_pairing', $header)]);
    }

    /** @test */
    public function invalid_size()
    {
        $response = $this->postJsonString($this->uri, '{"size": -1}');
        $response->assertStatus(400);
        $response->assertJson(['message' => "Error in parameters: Size parameter needs to be a positive integer.\n"]);
    }

    /** @test */
    public function invalid_JSON()
    {
        $response = $this->postJsonString($this->uri, '{"size": ');
        $response->assertStatus(400);
    }

    /** @test */
    public function single_cell()
    {
        $response = $this->getJson($this->uri . '/cell-8-2');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json');

        $t = $this->responseJson($response);
        $this->assertIsArray($t['Info']);
        $this->assertCount(1, $t['Cell']);
        $this->assertEquals('cell-8-2', $t['Cell'][0]['cell_id']);
        $this->assertEquals('8', $t['Cell'][0]['repertoire_id']);
    }

    /** @test */
    public function single_cell_not_found()
    {
        $response = $this->getJson($this->uri . '/no-such-cell');
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals([], $t['Cell']);
    }
}
