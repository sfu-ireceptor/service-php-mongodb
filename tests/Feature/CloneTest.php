<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Queries against POST /airr/v1/clone and GET /airr/v1/clone/{clone_id}.
 *
 * Seed data is a subset of the covid19-1.ireceptor.org repository (see
 * database/seeders/AirrCollectionsSeeder.php). It has 3 IGH clones from repertoire
 * PRJCA002413-LRS1-IG-CLONE (study PRJCA002413). Its connector id
 * (ir_annotation_set_metadata_id) differs from its repertoire_id, so the
 * optimized query path has to link clones to it through the repertoire.
 * Filters on indexed fields and facets on repertoire_id go through the
 * optimized path, others through the regular one.
 */
class CloneTest extends TestCase
{
    protected $uri = '/airr/v1/clone';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(AirrCollectionsSeeder::class);
    }

    #[Test]
    public function all_clones()
    {
        $response = $this->postJsonString($this->uri, '{}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertIsArray($t['Info']);
        $this->assertEquals(['64124b5de369913e67511201', '64124b5de369913e67511202', '64124b5de369913e67511203'], array_column($t['Clone'], 'clone_id'));

        $clone = $t['Clone'][0];
        $this->assertEquals('PRJCA002413-LRS1-IG-CLONE', $clone['repertoire_id']);
        $this->assertEquals('CATSRNWYLESW', $clone['junction_aa']);
        $this->assertEquals(18, $clone['clone_count']);
        $this->assertEquals(500, $clone['umi_count']);
        // iReceptor gene fields are mapped to their AIRR names, arrays as comma-separated strings
        $this->assertEquals('IGHV3-48', $clone['v_gene']);
        $this->assertEquals('IGHV3', $clone['v_subgroup']);
    }

    #[Test]
    public function filter_on_repertoire_id()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "repertoire_id", "value": "PRJCA002413-LRS1-IG-CLONE"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['64124b5de369913e67511201', '64124b5de369913e67511202', '64124b5de369913e67511203'], array_column($t['Clone'], 'clone_id'));
    }

    #[Test]
    public function filter_on_indexed_field()
    {
        $s = '{"filters": {"op": "=", "content": {"field": "v_call", "value": "IGHV3-48"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertEquals(['64124b5de369913e67511201'], array_column($t['Clone'], 'clone_id'));
    }

    #[Test]
    public function junction_aa_contains()
    {
        // optimized as a search on the substring field
        $s = '{"filters": {"op": "contains", "content": {"field": "junction_aa", "value": "ARDLPG"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['64124b5de369913e67511202'], array_column($t['Clone'], 'clone_id'));
    }

    #[Test]
    public function filter_greater_or_equal()
    {
        $s = '{"filters": {"op": ">=", "content": {"field": "clone_count", "value": 2}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['64124b5de369913e67511201'], array_column($t['Clone'], 'clone_id'));
    }

    #[Test]
    public function facets_on_repertoire_id()
    {
        $response = $this->postJsonString($this->uri, '{"facets": "repertoire_id"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertEquals(['PRJCA002413-LRS1-IG-CLONE' => 3], $this->facetCounts($t, 'repertoire_id'));
    }

    #[Test]
    public function facets_on_other_field()
    {
        // fail on PHP deprecations instead of logging them
        $this->withoutDeprecationHandling();
        $response = $this->postJsonString($this->uri, '{"facets": "j_call"}');
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals(['IGHJ4' => 2, 'IGHJ5' => 1], $this->facetCounts($t, 'j_call'));
    }

    #[Test]
    public function tsv_download()
    {
        $response = $this->postJsonString($this->uri, '{"format": "tsv"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'text/tsv; charset=utf-8');

        $rows = $this->tsvRows($response);
        $this->assertEquals(['64124b5de369913e67511201', '64124b5de369913e67511202', '64124b5de369913e67511203'], array_column($rows, 'clone_id'));
        $this->assertEquals('PRJCA002413-LRS1-IG-CLONE', $rows[0]['repertoire_id']);
        $this->assertEquals('CATSRNWYLESW', $rows[0]['junction_aa']);
        $this->assertEquals('18', $rows[0]['clone_count']);
        $this->assertEquals('IGHV3-48', $rows[0]['v_gene']);
    }

    #[Test]
    public function tsv_download_on_repertoire_id()
    {
        // the optimized query path writes the same rows
        $s = '{"format": "tsv", "filters": {"op": "=", "content": {"field": "repertoire_id", "value": "PRJCA002413-LRS1-IG-CLONE"}}}';
        $response = $this->postJsonString($this->uri, $s);
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'text/tsv; charset=utf-8');

        $rows = $this->tsvRows($response);
        $this->assertEquals(['64124b5de369913e67511201', '64124b5de369913e67511202', '64124b5de369913e67511203'], array_column($rows, 'clone_id'));
        $this->assertEquals('CATSRNWYLESW', $rows[0]['junction_aa']);
        $this->assertEquals('18', $rows[0]['clone_count']);
        $this->assertEquals('IGHV3-48', $rows[0]['v_gene']);
    }

    #[Test]
    public function internal_id_not_exposed()
    {
        $this->assertNoInternalId($this->postJsonString($this->uri, '{}'), 'Clone');
        // optimized query path
        $this->assertNoInternalId($this->postJsonString($this->uri, '{"filters": {"op": "=", "content": {"field": "repertoire_id", "value": "PRJCA002413-LRS1-IG-CLONE"}}}'), 'Clone');
        $this->assertNoInternalId($this->getJson($this->uri . '/64124b5de369913e67511202'), 'Clone');
        $this->assertNoInternalIdInTsv($this->postJsonString($this->uri, '{"format": "tsv"}'));
    }

    #[Test]
    public function invalid_JSON()
    {
        $response = $this->postJsonString($this->uri, '{"size": ');
        $response->assertStatus(400);
    }

    #[Test]
    public function single_clone()
    {
        $response = $this->getJson($this->uri . '/64124b5de369913e67511202');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json');

        $t = $this->responseJson($response);
        $this->assertCount(1, $t['Clone']);
        $this->assertEquals('64124b5de369913e67511202', $t['Clone'][0]['clone_id']);
        $this->assertEquals('CARDLPGGGFGGNVWFDPW', $t['Clone'][0]['junction_aa']);
    }

    #[Test]
    public function single_clone_not_found()
    {
        $response = $this->getJson($this->uri . '/no-such-clone');
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals([], $t['Clone']);
    }

    #[Test]
    public function single_matches_clone_id_filter()
    {
        $this->assertSingleMatchesFilter($this->uri, 'Clone', 'clone_id');
    }
}
