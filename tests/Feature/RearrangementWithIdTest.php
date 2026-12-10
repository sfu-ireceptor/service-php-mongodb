<?php

namespace Tests\Feature;

use Database\Seeders\SamplesCollectionSeeder;
use Database\Seeders\SequencesCollectionSeeder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * GET /airr/v1/rearrangement/{id} returns a one-item Rearrangement list
 * whose sequence_id is the requested ID. The lookup is by sequence_id, not the
 * internal MongoDB _id, which the seed data does not set.
 */
class RearrangementWithIdTest extends TestCase
{
    protected $uri = '/airr/v1/rearrangement';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(SamplesCollectionSeeder::class);
        $this->seed(SequencesCollectionSeeder::class);
    }

    #[Test]
    public function check_valid_JSON_response()
    {
        $response = $this->getJson($this->uri . '/5d2cd9eb9a6c030b30832c00');
        $response->assertStatus(200);

        $response->assertHeader('content-type', 'application/json');

        $response->assertJson([]);
    }

    #[Test]
    public function check_correct_JSON_response()
    {
        $response = $this->getJson($this->uri . '/5d2cd9eb9a6c030b30832c00');

        // has info and rearrangement objects
        $response->assertJson(['Info' => []]);
        $response->assertJson(['Rearrangement' => []]);

        $json = $response->content();
        $t = json_decode($json);

        // AIRR returns a list of rearrangements, identified by sequence_id
        $this->assertCount(1, $t->Rearrangement);
        $sequence_id = data_get($t, 'Rearrangement.0.sequence_id');
        $this->assertEquals('5d2cd9eb9a6c030b30832c00', $sequence_id);
    }

    #[Test]
    public function single_matches_sequence_id_filter()
    {
        $this->assertSingleMatchesFilter($this->uri, 'Rearrangement', 'sequence_id');
    }
}
