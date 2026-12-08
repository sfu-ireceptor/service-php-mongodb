<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Service-level endpoints: the HTML root page, the AIRR heartbeat,
 * /info and /swagger. No seed data is needed.
 */
class InfoTest extends TestCase
{
    #[Test]
    public function root()
    {
        $response = $this->getJson('/');
        $response->assertStatus(200);

        $response->assertSeeText('About iReceptor');
    }

    #[Test]
    public function heartbeat()
    {
        $response = $this->postJson('/airr/v1');
        $response->assertStatus(200);

        $response->assertExactJson(['result' => 'success']);
    }

    #[Test]
    public function info()
    {
        $response = $this->postJson('/airr/v1/info');
        $response->assertStatus(200);

        $response->assertJsonStructure([
            'title',
            'version',
        ]);
    }

    #[Test]
    public function swagger()
    {
        $response = $this->postJson('/airr/v1/swagger');
        $response->assertStatus(200);
    }
}
