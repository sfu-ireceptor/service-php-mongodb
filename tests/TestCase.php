<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    // POST a raw string body as JSON (postJson() only takes an array)
    public function postJsonString($uri, $content)
    {
        $headers = [
            'CONTENT_LENGTH' => mb_strlen($content, '8bit'),
            'CONTENT_TYPE' => 'application/json',
            'Accept' => 'application/json',
        ];

        return $this->call('POST', $uri, [], [], [], $this->transformHeadersToServerVars($headers), $content);
    }

    // body of a streamed or regular response
    public function responseBody($response)
    {
        if ($response->baseResponse instanceof StreamedResponse) {
            return $response->streamedContent();
        }

        return $response->getContent();
    }

    // response body decoded as an associative array, failing the test if it isn't JSON
    public function responseJson($response)
    {
        $json = json_decode($this->responseBody($response), true);
        if (! is_array($json)) {
            $this->fail('Invalid JSON');
        }

        return $json;
    }

    // fails if a record in the given list of a response has the database's internal
    //  document id (_id, or id as laravel-mongodb 5 renames it) at the top level.
    //  AIRR ontology objects have their own id subfields, which are allowed
    public function assertNoInternalId($response, $list)
    {
        $records = $this->responseJson($response)[$list];
        $this->assertNotEmpty($records, "no $list records to check");
        foreach ($records as $i => $record) {
            $this->assertArrayNotHasKey('_id', $record, "$list record $i exposes _id");
            $this->assertArrayNotHasKey('id', $record, "$list record $i exposes id");
        }
    }

    // fails if a TSV download has an _id or id column
    public function assertNoInternalIdInTsv($response)
    {
        $header = explode("\t", strtok($this->responseBody($response), "\n"));
        $this->assertNotContains('_id', $header, 'TSV has an _id column');
        $this->assertNotContains('id', $header, 'TSV has an id column');
    }

    // fails unless GET $uri/{id} returns the same record as POST $uri with a filter on
    //  $id_field = id, for every record that POST $uri {} returns. Both responses must
    //  have the same fields, values and value types; only the order of fields may differ
    public function assertSingleMatchesFilter($uri, $list, $id_field)
    {
        $records = $this->responseJson($this->postJsonString($uri, '{}'))[$list];
        $this->assertNotEmpty($records, "no $list records to check");
        foreach ($records as $record) {
            $id = $record[$id_field];
            $single = $this->responseJson($this->getJson($uri . '/' . rawurlencode($id)))[$list];
            $filter = json_encode(['filters' => ['op' => '=', 'content' => ['field' => $id_field, 'value' => $id]]]);
            $filtered = $this->responseJson($this->postJsonString($uri, $filter))[$list];
            $this->assertCount(1, $filtered, "filter on $id_field $id");
            $this->assertSame($this->sortKeys($filtered), $this->sortKeys($single), "$uri/$id differs from a filter on $id_field");
        }
    }

    // an array with the keys of its associative arrays sorted, at every level
    public function sortKeys($value)
    {
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map([$this, 'sortKeys'], $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    // a TSV download as a list of rows keyed by the header fields, failing the test if
    //  a row doesn't have one value per header field
    public function tsvRows($response)
    {
        $lines = explode("\n", trim($this->responseBody($response), "\n"));
        $header = explode("\t", array_shift($lines));
        $rows = [];
        foreach ($lines as $i => $line) {
            $values = explode("\t", $line);
            $this->assertCount(count($header), $values, 'TSV row ' . ($i + 1) . ' does not match the header');
            $rows[] = array_combine($header, $values);
        }

        return $rows;
    }

    // a Facet list as [value => count], since MongoDB doesn't guarantee the order
    public function facetCounts($json, $field)
    {
        $counts = [];
        foreach ($json['Facet'] as $facet) {
            $counts[$facet[$field]] = $facet['count'];
        }
        ksort($counts);

        return $counts;
    }
}
