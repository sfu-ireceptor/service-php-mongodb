<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use Database\Seeders\SamplesCollectionSeeder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * GET /airr/v1/repertoire/{id} returns that single repertoire.
 * Uses repertoire 9 from database/seeders/samples.json.
 */
class RepertoireWithIdTest extends TestCase
{
    protected $uri = '/airr/v1/repertoire';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(SamplesCollectionSeeder::class);
    }

    #[Test]
    public function check_valid_JSON_response()
    {
        $response = $this->getJson($this->uri . '/9');
        $response->assertStatus(200);

        $response->assertHeader('content-type', 'application/json');

        $response->assertJson([]);
    }

    #[Test]
    public function check_correct_JSON_response()
    {
        $response = $this->getJson($this->uri . '/9');

        // has info and repertoire objects
        $response->assertJson(['Info' => []]);
        $response->assertJson(['Repertoire' => []]);

        $json = $response->content();
        $t = json_decode($json);

        $this->assertCount(1, $t->Repertoire);

        $repertoire_id = data_get($t, 'Repertoire.0.repertoire_id');
        $this->assertEquals('9', $repertoire_id);
    }

    #[Test]
    public function single_matches_repertoire_id_filter()
    {
        $this->assertSingleMatchesFilter($this->uri, 'Repertoire', 'repertoire_id');
    }

    #[Test]
    public function single_matches_repertoire_id_filter_covid19()
    {
        // covid19-1 repertoires, one of which has a repertoire_id that isn't an ObjectId
        $this->seed(AirrCollectionsSeeder::class);
        $this->assertSingleMatchesFilter($this->uri, 'Repertoire', 'repertoire_id');
    }
}
