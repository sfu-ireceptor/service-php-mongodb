<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use Database\Seeders\SamplesCollectionSeeder;
use Tests\TestCase;

/**
 * Queries against the iReceptor Plus /irplus/v1/stats endpoints.
 *
 * Expected values depend on database/seeders/stat.json, which matches the
 * rearrangements in sequences.json: 10 rearrangements per repertoire,
 * 10 productive in repertoire 8 and 5 in repertoire 9.
 */
class StatsTest extends TestCase
{
    protected $uri = '/irplus/v1/stats';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(SamplesCollectionSeeder::class);
        $this->seed(AirrCollectionsSeeder::class);
    }

    // statistics of one repertoire in a stats response as [statistic_name => total]
    public function statisticTotals($result)
    {
        return array_column($result['statistics'], 'total', 'statistic_name');
    }

    /** @test */
    public function index()
    {
        $response = $this->postJson($this->uri);
        $response->assertStatus(200);
        $response->assertExactJson(['result' => 'success']);
    }

    /** @test */
    public function rearrangement_count_all_repertoires()
    {
        $response = $this->postJsonString($this->uri . '/rearrangement/count', '{}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json');

        $t = $this->responseJson($response);
        $this->assertIsArray($t['Info']);
        $this->assertCount(2, $t['Result']);

        $this->assertEquals(['repertoire_id' => '8', 'sample_processing_id' => 'sp-8', 'data_processing_id' => 'dp-8'], $t['Result'][0]['repertoire']);
        $this->assertEquals(['repertoire_id' => '9', 'sample_processing_id' => 'sp-9', 'data_processing_id' => 'dp-9'], $t['Result'][1]['repertoire']);

        // each repertoire has only its own statistics
        $expected = ['rearrangement_count' => 10, 'rearrangement_count_productive' => 10, 'duplicate_count' => 0, 'duplicate_count_productive' => 0];
        $this->assertEquals($expected, $this->statisticTotals($t['Result'][0]));
        $this->assertCount(4, $t['Result'][1]['statistics']);
        $expected['rearrangement_count_productive'] = 5;
        $this->assertEquals($expected, $this->statisticTotals($t['Result'][1]));
    }

    /** @test */
    public function rearrangement_count_one_statistic()
    {
        $s = '{"repertoires": [{"repertoire": {"repertoire_id": "9"}}], "statistics": ["rearrangement_count_productive"]}';
        $response = $this->postJsonString($this->uri . '/rearrangement/count', $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertCount(1, $t['Result']);
        $this->assertEquals('9', $t['Result'][0]['repertoire']['repertoire_id']);
        $this->assertEquals([
            ['statistic_name' => 'rearrangement_count_productive', 'total' => 5, 'data' => [['key' => '', 'count' => 5]]],
        ], $t['Result'][0]['statistics']);
    }

    /** @test */
    public function junction_length()
    {
        $s = '{"repertoires": [{"repertoire": {"repertoire_id": "9"}}], "statistics": ["junction_aa_length"]}';
        $response = $this->postJsonString($this->uri . '/rearrangement/junction_length', $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertEquals([
            ['statistic_name' => 'junction_aa_length', 'total' => 10, 'data' => [['key' => '0', 'count' => 8], ['key' => '8', 'count' => 2]]],
        ], $t['Result'][0]['statistics']);
    }

    /** @test */
    public function junction_length_requires_repertoires()
    {
        $response = $this->postJsonString($this->uri . '/rearrangement/junction_length', '{}');
        $response->assertStatus(400);
        $response->assertJson(['Message' => 'Error processing the request']);
    }

    /** @test */
    public function gene_usage()
    {
        $s = '{"repertoires": [{"repertoire": {"repertoire_id": "9"}}], "statistics": ["v_gene_unique"]}';
        $response = $this->postJsonString($this->uri . '/rearrangement/gene_usage', $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $statistic = $t['Result'][0]['statistics'][0];
        $this->assertEquals('v_gene_unique', $statistic['statistic_name']);
        $this->assertEquals(9, $statistic['total']);
        $this->assertEquals(['IGHV1-18' => 4, 'IGHV1-69' => 1, 'IGHV3-30-3' => 3, 'IGHV4-39' => 1], array_column($statistic['data'], 'count', 'key'));
    }

    /** @test */
    public function statistic_not_valid_for_entry_point()
    {
        $s = '{"repertoires": [{"repertoire": {"repertoire_id": "9"}}], "statistics": ["junction_aa_length"]}';
        $response = $this->postJsonString($this->uri . '/rearrangement/gene_usage', $s);
        $response->assertStatus(400);
    }

    /** @test */
    public function invalid_JSON()
    {
        $response = $this->postJsonString($this->uri . '/rearrangement/count', '{"repertoires": ');
        $response->assertStatus(400);
    }

    /** @test */
    public function clone_stats_not_implemented()
    {
        foreach (['/clone', '/clone/count'] as $path) {
            $response = $this->postJsonString($this->uri . $path, '{}');
            $response->assertStatus(200);
            $response->assertJson(['Message' => 'Clone statistics have not been implemented yet']);
        }
    }
}
