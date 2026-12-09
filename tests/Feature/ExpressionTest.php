<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use Database\Seeders\SamplesCollectionSeeder;
use Tests\TestCase;

/**
 * Queries against POST /airr/v1/expression.
 *
 * Expected counts depend on database/seeders/expression.json: 4 expression
 * records, 3 in repertoire 8 (CD4 and CD8A for cell-8-1, CD4 for cell-8-2)
 * and 1 in repertoire 9 (CD19 for cell-9-1).
 */
class ExpressionTest extends TestCase
{
    protected $uri = '/airr/v1/expression';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(SamplesCollectionSeeder::class);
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
        $this->assertEquals(['expr-1', 'expr-2', 'expr-3', 'expr-4'], array_column($t['CellExpression'], 'expression_id'));

        // property and property_id are returned as an ontology object
        $this->assertEquals(['label' => 'CD4', 'id' => 'ENSG00000010610'], $t['CellExpression'][0]['property']);
        $this->assertEquals(12.5, $t['CellExpression'][0]['value']);
    }

    /** @test */
    public function filter_on_cell_id()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "cell_id", "value": "cell-8-1"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['expr-1', 'expr-2'], array_column($t['CellExpression'], 'expression_id'));
    }

    /** @test */
    public function filter_on_ontology_label()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "property.label", "value": "CD4"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['expr-1', 'expr-3'], array_column($t['CellExpression'], 'expression_id'));
    }

    /** @test */
    public function facets_on_repertoire_id()
    {
        $response = $this->postJsonString($this->uri, '{"facets": "repertoire_id"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertEquals(['8' => 3, '9' => 1], $this->facetCounts($t, 'repertoire_id'));
    }

    /** @test */
    public function facets_on_ontology_label()
    {
        $response = $this->postJsonString($this->uri, '{"facets": "property.label"}');
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['CD19' => 1, 'CD4' => 2, 'CD8A' => 1], $this->facetCounts($t, 'property.label'));
    }

    /** @test */
    public function invalid_JSON()
    {
        $response = $this->postJsonString($this->uri, '{"size": ');
        $response->assertStatus(400);
    }
}
