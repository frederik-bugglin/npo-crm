<?php

namespace Tests\Feature;

use Tests\TestCase;

class OrtschaftenRouteTest extends TestCase
{
    public function test_directory_is_public_compact_and_cacheable(): void
    {
        $antwort = $this->getJson('/ortschaften.json')->assertOk()->assertJsonPath('quelle', '©swisstopo');

        $this->assertContains(['9490', 'Vaduz', 'LI'], $antwort->json('ortschaften'));
        $this->assertStringContainsString('max-age=86400', $antwort->headers->get('Cache-Control'));

        $this->get('/ortschaften.json', ['If-None-Match' => $antwort->headers->get('ETag')])->assertStatus(304);
    }
}
