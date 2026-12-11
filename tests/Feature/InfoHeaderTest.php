<?php

namespace Tests\Feature;

use Database\Seeders\AirrCollectionsSeeder;
use Database\Seeders\SequencesCollectionSeeder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The Info object at the top of every ADC API JSON response: it must be the
 * service Info object itself ({"Info": {"title": ..., "version": ...}}), not
 * wrapped in a second Info object, on the regular, filtered (optimized), facet
 * and single-ID paths of every endpoint.
 */
class InfoHeaderTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(AirrCollectionsSeeder::class);
        $this->seed(SequencesCollectionSeeder::class);
    }

    public static function endpoints(): array
    {
        $repertoire = ['filters' => ['op' => '=', 'content' => ['field' => 'repertoire_id', 'value' => '64d2a21b8ab142c7479d0f13']]];
        $sequences = ['filters' => ['op' => '=', 'content' => ['field' => 'repertoire_id', 'value' => '8']]];
        $clones = ['filters' => ['op' => '=', 'content' => ['field' => 'repertoire_id', 'value' => 'PRJCA002413-LRS1-IG-CLONE']]];

        $cases = [];
        foreach (['v1', 'v2'] as $v) {
            $cases += [
                "$v repertoire" => ['POST', "/airr/$v/repertoire", []],
                "$v repertoire filter" => ['POST', "/airr/$v/repertoire", $repertoire],
                "$v repertoire facets" => ['POST', "/airr/$v/repertoire", ['facets' => 'repertoire_id']],
                "$v repertoire single" => ['GET', "/airr/$v/repertoire/64d2a21b8ab142c7479d0f13", null],
            ];
        }

        return $cases + [
            'rearrangement' => ['POST', '/airr/v1/rearrangement', ['size' => 1]],
            'rearrangement filter' => ['POST', '/airr/v1/rearrangement', $sequences],
            'rearrangement facets' => ['POST', '/airr/v1/rearrangement', $sequences + ['facets' => 'repertoire_id']],
            'rearrangement single' => ['GET', '/airr/v1/rearrangement/5d2cd9eb9a6c030b30832c00', null],
            'cell' => ['POST', '/airr/v1/cell', ['size' => 1]],
            'cell filter' => ['POST', '/airr/v1/cell', $repertoire],
            'cell facets' => ['POST', '/airr/v1/cell', $repertoire + ['facets' => 'repertoire_id']],
            'cell single' => ['GET', '/airr/v1/cell/64d2b5ed73a887b62fb39ad3', null],
            'clone' => ['POST', '/airr/v1/clone', ['size' => 1]],
            'clone filter' => ['POST', '/airr/v1/clone', $clones],
            'clone facets' => ['POST', '/airr/v1/clone', $clones + ['facets' => 'repertoire_id']],
            'clone single' => ['GET', '/airr/v1/clone/64124b5de369913e67511202', null],
            'expression' => ['POST', '/airr/v1/expression', ['size' => 1]],
            'expression filter' => ['POST', '/airr/v1/expression', $repertoire],
            'expression facets' => ['POST', '/airr/v1/expression', $repertoire + ['facets' => 'repertoire_id']],
            'reactivity' => ['POST', '/airr/v1/reactivity', ['size' => 1]],
            'reactivity filter' => ['POST', '/airr/v1/reactivity', $repertoire],
            'reactivity facets' => ['POST', '/airr/v1/reactivity', $repertoire + ['facets' => 'repertoire_id']],
            'receptor' => ['POST', '/airr/v1/receptor', ['size' => 1]],
            'receptor facets' => ['POST', '/airr/v1/receptor', ['facets' => 'receptor_type']],
        ];
    }

    #[Test]
    #[DataProvider('endpoints')]
    public function info_is_not_nested($method, $uri, $body)
    {
        $response = $method === 'GET' ? $this->getJson($uri) : $this->postJson($uri, $body);
        $response->assertStatus(200);

        $info = $response->json('Info');
        $this->assertIsArray($info);
        $this->assertArrayNotHasKey('Info', $info);
        $this->assertSame(config('ireceptor.airr_info_title'), $info['title'] ?? null);
        $this->assertSame(config('ireceptor.airr_info_version'), $info['version'] ?? null);
    }
}
