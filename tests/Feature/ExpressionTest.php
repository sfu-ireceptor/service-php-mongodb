<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use PHPUnit\Framework\Attributes\Test;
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

    #[Test]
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

    #[Test]
    public function filter_on_cell_id()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "cell_id", "value": "64d2baf8554044761789204c"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['64d308908816563d5131a9f0', '64d308908816563d5131a9f1', '64d308908816563d5131a9f2'], array_column($t['CellExpression'], 'expression_id'));
    }

    #[Test]
    public function filter_on_ontology_label()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "property.label", "value": "RPS29"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['64d308908816563d5131a9f2'], array_column($t['CellExpression'], 'expression_id'));
        $this->assertEquals(12, $t['CellExpression'][0]['value']);
    }

    #[Test]
    public function filter_greater_or_equal()
    {
        $s = '{"filters": {"op": ">=", "content": {"field": "value", "value": 3}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['64d2f53dfb7ace7bc139c4e9', '64d2f53dfb7ace7bc139cec1', '64d2f53dfb7ace7bc139cec2', '64d308908816563d5131a9f2'], array_column($t['CellExpression'], 'expression_id'));
    }

    #[Test]
    public function facets_on_repertoire_id()
    {
        $response = $this->postJsonString($this->uri, '{"facets": "repertoire_id"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertEquals(['64d2a21b8ab142c7479d0f13' => 6, '64d2a2268ab142c7479d0f2a' => 6], $this->facetCounts($t, 'repertoire_id'));
    }

    #[Test]
    public function invalid_JSON()
    {
        $response = $this->postJsonString($this->uri, '{"size": ');
        $response->assertStatus(400);
    }
}
