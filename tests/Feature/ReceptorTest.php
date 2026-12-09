<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Queries against POST /airr/v1/receptor.
 *
 * No iReceptor repository has receptor data, so the receptor collection is
 * seeded empty and these tests check the response format only.
 */
class ReceptorTest extends TestCase
{
    protected $uri = '/airr/v1/receptor';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(AirrCollectionsSeeder::class);
    }

    #[Test]
    public function no_receptors()
    {
        $response = $this->postJsonString($this->uri, '{}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json; charset=utf-8');

        $t = $this->responseJson($response);
        $this->assertIsArray($t['Info']);
        $this->assertEquals([], $t['Receptor']);
    }

    #[Test]
    public function facets_on_field()
    {
        $response = $this->postJsonString($this->uri, '{"facets": "receptor_type"}');
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals([], $t['Facet']);
    }

    #[Test]
    public function tsv_download()
    {
        $response = $this->postJsonString($this->uri, '{"format": "tsv"}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'text/tsv; charset=utf-8');

        // a header line and no rows
        $this->assertEquals([], $this->tsvRows($response));
        $this->assertStringStartsWith("receptor_id\treceptor_hash\t", $this->responseBody($response));
    }

    #[Test]
    public function invalid_JSON()
    {
        $response = $this->postJsonString($this->uri, '{"size": ');
        $response->assertStatus(400);
    }
}
