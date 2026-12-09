<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use Tests\TestCase;

/**
 * Queries against POST /airr/v1/expression.
 *
 * Seed data is a subset of the covid19-1.ireceptor.org repository (see
 * database/seeders/AirrCollectionsSeeder.php). It has 12 expression records, the
 * first 3 of each of the 4 seeded cells, so 6 per repertoire.
 */
class ExpressionTest extends TestCase
{
    protected $uri = '/airr/v1/expression';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(AirrCollectionsSeeder::class);
    }

    /** @test */
    public function all_expression()
    {
        $response = $this->postJsonString($this->uri, '{}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertIsArray($t['Info']);
        $this->assertCount(12, $t['CellExpression']);

        $expression = $t['CellExpression'][0];
        $this->assertEquals('64d2f53dfb7ace7bc139c4e9', $expression['expression_id']);
        $this->assertEquals('64d2b5ed73a887b62fb39ad3', $expression['cell_id']);
        // property and property_id are returned as an ontology object
        $this->assertEquals(['label' => 'COX7B', 'id' => 'ENSG:ENSG00000131174'], $expression['property']);
        $this->assertEquals(3, $expression['value']);
    }

    /** @test */
    public function filter_on_cell_id()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "cell_id", "value": "64d2baf8554044761789204c"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['64d308908816563d5131a9f0', '64d308908816563d5131a9f1', '64d308908816563d5131a9f2'], array_column($t['CellExpression'], 'expression_id'));
    }

    /** @test */
    public function filter_on_ontology_label()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "property.label", "value": "RPS29"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['64d308908816563d5131a9f2'], array_column($t['CellExpression'], 'expression_id'));
        $this->assertEquals(12, $t['CellExpression'][0]['value']);
    }

    /** @test */
    public function filter_greater_or_equal()
    {
        $s = '{"filters": {"op": ">=", "content": {"field": "value", "value": 3}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['64d2f53dfb7ace7bc139c4e9', '64d2f53dfb7ace7bc139cec1', '64d2f53dfb7ace7bc139cec2', '64d308908816563d5131a9f2'], array_column($t['CellExpression'], 'expression_id'));
    }

    /** @test */
    public function facets_on_repertoire_id()
    {
        $response = $this->postJsonString($this->uri, '{"facets": "repertoire_id"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertEquals(['64d2a21b8ab142c7479d0f13' => 6, '64d2a2268ab142c7479d0f2a' => 6], $this->facetCounts($t, 'repertoire_id'));
    }

    /** @test */
    public function facets_on_ontology_label()
    {
        // fail on PHP deprecations instead of logging them
        $this->withoutDeprecationHandling();

        $response = $this->postJsonString($this->uri, '{"facets": "property.label"}');
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $counts = $this->facetCounts($t, 'property.label');
        $this->assertCount(12, $counts);
        $this->assertEquals(1, $counts['RPS29']);
    }

    /** @test */
    public function tsv_download()
    {
        $response = $this->postJsonString($this->uri, '{"format": "tsv"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'text/tsv; charset=utf-8');

        $rows = $this->tsvRows($response);
        $this->assertCount(12, $rows);

        // ontology fields are written as one column per subfield
        $this->assertEquals('64d2f53dfb7ace7bc139c4e9', $rows[0]['expression_id']);
        $this->assertEquals('COX7B', $rows[0]['property.label']);
        $this->assertEquals('ENSG:ENSG00000131174', $rows[0]['property.id']);
        $this->assertEquals('3', $rows[0]['value']);
    }

    /** @test */
    public function tsv_download_on_repertoire_id()
    {
        // the optimized query path writes the same rows
        $s = '{"format": "tsv", "filters": {"op": "=", "content": {"field": "repertoire_id", "value": "64d2a21b8ab142c7479d0f13"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'text/tsv; charset=utf-8');

        $rows = $this->tsvRows($response);
        $this->assertCount(6, $rows);
        $this->assertEquals('COX7B', $rows[0]['property.label']);
        $this->assertEquals('ENSG:ENSG00000131174', $rows[0]['property.id']);
        $this->assertEquals('64d2a21b8ab142c7479d0f13', $rows[0]['repertoire_id']);
    }

    /** @test */
    public function tsv_download_with_fields()
    {
        $s = '{"format": "tsv", "fields": ["expression_id", "property.label", "value"], "filters": {"op": "=", "content": {"field": "cell_id", "value": "64d2baf8554044761789204c"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $this->assertEquals([
            ['expression_id' => '64d308908816563d5131a9f0', 'property.label' => 'RFC2', 'value' => '1'],
            ['expression_id' => '64d308908816563d5131a9f1', 'property.label' => 'AL121603.2', 'value' => '1'],
            ['expression_id' => '64d308908816563d5131a9f2', 'property.label' => 'RPS29', 'value' => '12'],
        ], $this->tsvRows($response));
    }

    /** @test */
    public function internal_id_not_exposed()
    {
        $this->assertNoInternalId($this->postJsonString($this->uri, '{}'), 'CellExpression');
        // optimized query path
        $this->assertNoInternalId($this->postJsonString($this->uri, '{"filters": {"op": "=", "content": {"field": "repertoire_id", "value": "64d2a21b8ab142c7479d0f13"}}}'), 'CellExpression');
        $this->assertNoInternalIdInTsv($this->postJsonString($this->uri, '{"format": "tsv"}'));
    }

    /** @test */
    public function invalid_JSON()
    {
        $response = $this->postJsonString($this->uri, '{"size": ');
        $response->assertStatus(400);
    }
}
