<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Queries against POST /airr/v1/cell and GET /airr/v1/cell/{cell_id}.
 *
 * Seed data is a subset of the covid19-1.ireceptor.org repository (see
 * database/seeders/AirrCollectionsSeeder.php). It has 4 cells from study PRJNA744851,
 * 2 in repertoire 64d2a21b8ab142c7479d0f13 (subject R16) and 2 in repertoire
 * 64d2a2268ab142c7479d0f2a (subject R28). Filters and facets on repertoire_id
 * go through the optimized query path, other fields through the regular one.
 */
class CellTest extends TestCase
{
    protected $uri = '/airr/v1/cell';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(AirrCollectionsSeeder::class);
    }

    #[Test]
    public function all_cells()
    {
        $response = $this->postJsonString($this->uri, '{}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertIsArray($t['Info']);
        $this->assertEquals(['64d2b5ed73a887b62fb39ad3', '64d2b5ed73a887b62fb39ad4', '64d2baf8554044761789204c', '64d2baf8554044761789204d'], array_column($t['Cell'], 'cell_id'));

        $cell = $t['Cell'][0];
        $this->assertEquals('64d2a21b8ab142c7479d0f13', $cell['repertoire_id']);
        $this->assertFalse($cell['virtual_pairing']);
        $this->assertEquals('single-cell transcriptome', $cell['expression_study_method']);
        // iReceptor fields are passed through
        $this->assertEquals('ACGATGTTCTTGAGGT-6', $cell['adc_annotation_cell_id']);

        // AIRR fields missing from the database are returned as null
        $this->assertArrayHasKey('rearrangements', $cell);
        $this->assertNull($cell['rearrangements']);
    }

    #[Test]
    public function filter_on_repertoire_id()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "repertoire_id", "value": "64d2a2268ab142c7479d0f2a"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertEquals(['64d2baf8554044761789204c', '64d2baf8554044761789204d'], array_column($t['Cell'], 'cell_id'));
    }

    #[Test]
    public function filter_on_cell_id()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "cell_id", "value": "64d2b5ed73a887b62fb39ad4"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['64d2b5ed73a887b62fb39ad4'], array_column($t['Cell'], 'cell_id'));
    }

    #[Test]
    public function facets_on_repertoire_id()
    {
        $response = $this->postJsonString($this->uri, '{"facets": "repertoire_id"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertEquals(['64d2a21b8ab142c7479d0f13' => 2, '64d2a2268ab142c7479d0f2a' => 2], $this->facetCounts($t, 'repertoire_id'));
    }

    #[Test]
    public function facets_on_other_field()
    {
        // fail on PHP deprecations instead of logging them
        $this->withoutDeprecationHandling();
        $response = $this->postJsonString($this->uri, '{"facets": "expression_study_method"}');
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['single-cell transcriptome' => 4], $this->facetCounts($t, 'expression_study_method'));
    }

    #[Test]
    public function fields_size_and_from()
    {
        $s = '{"fields": ["cell_id"], "size": 2, "from": 1}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals([['cell_id' => '64d2b5ed73a887b62fb39ad4'], ['cell_id' => '64d2baf8554044761789204c']], $t['Cell']);
    }

    #[Test]
    public function tsv_download()
    {
        $response = $this->postJsonString($this->uri, '{"format": "tsv"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'text/tsv; charset=utf-8');
        $response->assertHeader('content-disposition', 'attachment;filename="data.tsv"');

        $rows = $this->tsvRows($response);
        $this->assertCount(4, $rows);
        $this->assertEquals('64d2b5ed73a887b62fb39ad3', $rows[0]['cell_id']);
        $this->assertEquals('64d2a21b8ab142c7479d0f13', $rows[0]['repertoire_id']);
        $this->assertEquals('single-cell transcriptome', $rows[0]['expression_study_method']);
        // missing fields are empty, booleans are T/F
        $this->assertEquals('', $rows[0]['rearrangements']);
        $this->assertEquals('F', $rows[0]['virtual_pairing']);
    }

    #[Test]
    public function tsv_download_on_repertoire_id()
    {
        // the optimized query path writes the same rows
        $s = '{"format": "tsv", "filters": {"op": "=", "content": {"field": "repertoire_id", "value": "64d2a21b8ab142c7479d0f13"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'text/tsv; charset=utf-8');

        $rows = $this->tsvRows($response);
        $this->assertEquals(['64d2b5ed73a887b62fb39ad3', '64d2b5ed73a887b62fb39ad4'], array_column($rows, 'cell_id'));
        $this->assertEquals('64d2a21b8ab142c7479d0f13', $rows[0]['repertoire_id']);
        $this->assertEquals('', $rows[0]['rearrangements']);
        $this->assertEquals('F', $rows[0]['virtual_pairing']);
    }

    #[Test]
    public function tsv_download_with_fields()
    {
        $response = $this->postJsonString($this->uri, '{"format": "tsv", "fields": ["cell_id", "repertoire_id"], "size": 2}');
        $response->assertStatus(200);

        $this->assertEquals([
            ['cell_id' => '64d2b5ed73a887b62fb39ad3', 'repertoire_id' => '64d2a21b8ab142c7479d0f13'],
            ['cell_id' => '64d2b5ed73a887b62fb39ad4', 'repertoire_id' => '64d2a21b8ab142c7479d0f13'],
        ], $this->tsvRows($response));
    }

    #[Test]
    public function invalid_size()
    {
        $response = $this->postJsonString($this->uri, '{"size": -1}');
        $response->assertStatus(400);
        $response->assertJson(['message' => "Error in parameters: Size parameter needs to be a positive integer.\n"]);
    }

    #[Test]
    public function internal_id_not_exposed()
    {
        $this->assertNoInternalId($this->postJsonString($this->uri, '{}'), 'Cell');
        // optimized query path
        $this->assertNoInternalId($this->postJsonString($this->uri, '{"filters": {"op": "=", "content": {"field": "repertoire_id", "value": "64d2a21b8ab142c7479d0f13"}}}'), 'Cell');
        $this->assertNoInternalId($this->getJson($this->uri . '/64d2baf8554044761789204c'), 'Cell');
        $this->assertNoInternalIdInTsv($this->postJsonString($this->uri, '{"format": "tsv"}'));
    }

    #[Test]
    public function invalid_JSON()
    {
        $response = $this->postJsonString($this->uri, '{"size": ');
        $response->assertStatus(400);
    }

    #[Test]
    public function single_cell()
    {
        $response = $this->getJson($this->uri . '/64d2baf8554044761789204c');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json');

        $t = $this->responseJson($response);
        $this->assertIsArray($t['Info']);
        $this->assertCount(1, $t['Cell']);
        $this->assertEquals('64d2baf8554044761789204c', $t['Cell'][0]['cell_id']);
        $this->assertEquals('64d2a2268ab142c7479d0f2a', $t['Cell'][0]['repertoire_id']);
    }

    #[Test]
    public function single_cell_not_found()
    {
        $response = $this->getJson($this->uri . '/no-such-cell');
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals([], $t['Cell']);
    }

    #[Test]
    public function single_matches_cell_id_filter()
    {
        $this->assertSingleMatchesFilter($this->uri, 'Cell', 'cell_id');
    }
}
