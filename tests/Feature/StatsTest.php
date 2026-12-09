<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use Tests\TestCase;

/**
 * Queries against the iReceptor Plus /irplus/v1/stats endpoints.
 *
 * Seed data is a subset of the covid19-1.ireceptor.org repository (see
 * database/seeders/AirrCollectionsSeeder.php). Two repertoires have rearrangements
 * and statistics, both from subject R16 of study PRJNA744851 with 2 productive
 * rearrangements each: 64bad40f836b6492baa1b746 (TRA, junction_aa_length 13
 * and 14) and 64bad40f836b6492baa1b747 (TRB, junction_aa_length 15 and 16).
 */
class StatsTest extends TestCase
{
    protected $uri = '/irplus/v1/stats';

    public function setUp(): void
    {
        parent::setUp();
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
        // only repertoires with rearrangements are returned
        $response = $this->postJsonString($this->uri . '/rearrangement/count', '{}');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json');

        $t = $this->responseJson($response);
        $this->assertIsArray($t['Info']);
        $this->assertEquals(['64bad40f836b6492baa1b746', '64bad40f836b6492baa1b747'], array_column(array_column($t['Result'], 'repertoire'), 'repertoire_id'));
        $this->assertEquals(['repertoire_id' => '64bad40f836b6492baa1b746', 'sample_processing_id' => '64bad40f836b6492baa1b746', 'data_processing_id' => '64bad40f836b6492baa1b746'], $t['Result'][0]['repertoire']);

        // each repertoire has only its own statistics
        $expected = ['rearrangement_count' => 2, 'rearrangement_count_productive' => 2, 'duplicate_count' => 2, 'duplicate_count_productive' => 2];
        foreach ($t['Result'] as $result) {
            $this->assertCount(4, $result['statistics']);
            $this->assertEquals($expected, $this->statisticTotals($result));
        }
    }

    /** @test */
    public function rearrangement_count_one_statistic()
    {
        $s = '{"repertoires": [{"repertoire": {"repertoire_id": "64bad40f836b6492baa1b747"}}], "statistics": ["rearrangement_count_productive"]}';
        $response = $this->postJsonString($this->uri . '/rearrangement/count', $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertCount(1, $t['Result']);
        $this->assertEquals('64bad40f836b6492baa1b747', $t['Result'][0]['repertoire']['repertoire_id']);
        $this->assertEquals([
            ['statistic_name' => 'rearrangement_count_productive', 'total' => 2, 'data' => [['key' => 'rearrangement_count_productive', 'count' => 2]]],
        ], $t['Result'][0]['statistics']);
    }

    /** @test */
    public function junction_length()
    {
        $s = '{"repertoires": [{"repertoire": {"repertoire_id": "64bad40f836b6492baa1b746"}}, {"repertoire": {"repertoire_id": "64bad40f836b6492baa1b747"}}], "statistics": ["junction_aa_length"]}';
        $response = $this->postJsonString($this->uri . '/rearrangement/junction_length', $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $this->assertCount(2, $t['Result']);
        $this->assertEquals([
            ['statistic_name' => 'junction_aa_length', 'total' => 2, 'data' => [['key' => '13', 'count' => 1], ['key' => '14', 'count' => 1]]],
        ], $t['Result'][0]['statistics']);
        $this->assertEquals([
            ['statistic_name' => 'junction_aa_length', 'total' => 2, 'data' => [['key' => '15', 'count' => 1], ['key' => '16', 'count' => 1]]],
        ], $t['Result'][1]['statistics']);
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
        $s = '{"repertoires": [{"repertoire": {"repertoire_id": "64bad40f836b6492baa1b747"}}]}';
        $response = $this->postJsonString($this->uri . '/rearrangement/gene_usage', $s);
        $response->assertStatus(200);

        $t = $this->responseJson($response);
        $statistics = $t['Result'][0]['statistics'];
        $this->assertCount(48, $statistics);

        $data = array_column($statistics, 'data', 'statistic_name');
        $this->assertEquals([['key' => 'TRBV27', 'count' => 1], ['key' => 'TRBV6-2', 'count' => 1]], $data['v_gene_unique']);
        // subgroup statistics are stored under their repository name (v_family_unique)
        $this->assertEquals([['key' => 'TRBV27', 'count' => 1], ['key' => 'TRBV6', 'count' => 1]], $data['v_subgroup_unique']);
    }

    /** @test */
    public function statistic_not_valid_for_entry_point()
    {
        $s = '{"repertoires": [{"repertoire": {"repertoire_id": "64bad40f836b6492baa1b747"}}], "statistics": ["junction_aa_length"]}';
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
