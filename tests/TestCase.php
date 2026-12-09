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
