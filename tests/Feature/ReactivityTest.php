<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use Tests\TestCase;

/**
 * Queries against POST /airr/v1/reactivity.
 *
 * Seed data is a subset of the covid19-1.ireceptor.org repository (see
 * database/seeders/AirrCollectionsSeeder.php). It has 4 reactivity records, one per
 * seeded cell: dextramer barcode counts for the SARS-CoV-2 ORF3a peptide
 * ALSKGVHFV on HLA-A*02:01.
 */
class ReactivityTest extends TestCase
{
    protected $uri = '/airr/v1/reactivity';

    public function setUp(): void
    {
        parent::setUp();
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
        $this->assertEquals(['6772dfa407cb4262941481c8', '6772dfa407cb4262941481c9', '6772e13ef748803624d6bfa3', '6772e13ef748803624d6bfa4'], array_column($t['Reactivity'], 'reactivity_id'));

        $reactivity = $t['Reactivity'][0];
        $this->assertEquals('64d2b5ed73a887b62fb39ad3', $reactivity['cell_id']);
        // ontology fields are returned as objects
        $this->assertEquals(['label' => 'ORF3a', 'id' => 'NCBIPROTEIN:BCI50534.1'], $reactivity['antigen']);
        $this->assertEquals(['label' => 'HLA-A', 'id' => 'MRO:0000046'], $reactivity['mhc_gene_1']);
        $this->assertEquals('HLA-A*02:01', $reactivity['mhc_allele_1']);
        $this->assertEquals(4, $reactivity['reactivity_value']);
    }

    /** @test */
    public function filter_on_repertoire_id()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "repertoire_id", "value": "64d2a21b8ab142c7479d0f13"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['6772dfa407cb4262941481c8', '6772dfa407cb4262941481c9'], array_column($t['Reactivity'], 'reactivity_id'));
    }

    /** @test */
    public function filter_greater_or_equal()
    {
        $s = '{"filters": {"op": ">=", "content": {"field": "reactivity_value", "value": 5}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['6772dfa407cb4262941481c9', '6772e13ef748803624d6bfa3', '6772e13ef748803624d6bfa4'], array_column($t['Reactivity'], 'reactivity_id'));
    }

    /** @test */
    public function facets_on_repertoire_id()
    {
        $response = $this->postJsonString($this->uri, '{"facets": "repertoire_id"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertEquals(['64d2a21b8ab142c7479d0f13' => 2, '64d2a2268ab142c7479d0f2a' => 2], $this->facetCounts($t, 'repertoire_id'));
    }

    /** @test */
    public function facets_on_ontology_label()
    {
        // fail on PHP deprecations instead of logging them
        $this->withoutDeprecationHandling();
        $response = $this->postJsonString($this->uri, '{"facets": "antigen.label"}');
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['ORF3a' => 4], $this->facetCounts($t, 'antigen.label'));
    }

    /** @test */
    public function tsv_download()
    {
        $response = $this->postJsonString($this->uri, '{"format": "tsv"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'text/tsv; charset=utf-8');

        $rows = $this->tsvRows($response);
        $this->assertEquals(['6772dfa407cb4262941481c8', '6772dfa407cb4262941481c9', '6772e13ef748803624d6bfa3', '6772e13ef748803624d6bfa4'], array_column($rows, 'reactivity_id'));

        // ontology fields are written as one column per subfield
        $this->assertEquals('ORF3a', $rows[0]['antigen.label']);
        $this->assertEquals('NCBIPROTEIN:BCI50534.1', $rows[0]['antigen.id']);
        $this->assertEquals('HLA-A', $rows[0]['mhc_gene_1.label']);
        $this->assertEquals('MRO:0000046', $rows[0]['mhc_gene_1.id']);
        $this->assertEquals('HLA-A*02:01', $rows[0]['mhc_allele_1']);
        $this->assertEquals('4', $rows[0]['reactivity_value']);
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
        $this->assertEquals(['6772dfa407cb4262941481c8', '6772dfa407cb4262941481c9'], array_column($rows, 'reactivity_id'));
        $this->assertEquals('ORF3a', $rows[0]['antigen.label']);
        $this->assertEquals('NCBIPROTEIN:BCI50534.1', $rows[0]['antigen.id']);
    }

    /** @test */
    public function internal_id_not_exposed()
    {
        $this->assertNoInternalId($this->postJsonString($this->uri, '{}'), 'Reactivity');
        // optimized query path
        $this->assertNoInternalId($this->postJsonString($this->uri, '{"filters": {"op": "=", "content": {"field": "repertoire_id", "value": "64d2a21b8ab142c7479d0f13"}}}'), 'Reactivity');
        $this->assertNoInternalIdInTsv($this->postJsonString($this->uri, '{"format": "tsv"}'));
    }

    /** @test */
    public function invalid_JSON()
    {
        $response = $this->postJsonString($this->uri, '{"size": ');
        $response->assertStatus(400);
    }
}
