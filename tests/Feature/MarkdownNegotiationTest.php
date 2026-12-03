<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarkdownNegotiationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_html_pages_return_markdown_when_requested(): void
    {
        $response = $this->get('/legal/subprocessors', ['Accept' => 'text/markdown']);

        $response->assertOk();
        $this->assertStringStartsWith('text/markdown', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Accept', (string) $response->headers->get('Vary'));
        $this->assertGreaterThan(0, (int) $response->headers->get('X-Markdown-Tokens'));
        $this->assertStringContainsString('Scaleway SAS', $response->getContent());
        $this->assertStringContainsString('BunnyWay d.o.o.', $response->getContent());
        $this->assertStringNotContainsString('<!DOCTYPE html>', $response->getContent());
    }

    public function test_browsers_still_get_html_by_default(): void
    {
        $response = $this->get('/legal/subprocessors', ['Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8']);

        $response->assertOk();
        $this->assertStringStartsWith('text/html', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('<!DOCTYPE html>', $response->getContent());
    }

    public function test_api_json_routes_are_untouched_by_markdown_negotiation(): void
    {
        $response = $this->get('/api', ['Accept' => 'text/markdown']);

        $response->assertOk();
        $this->assertStringStartsWith('application/json', (string) $response->headers->get('Content-Type'));
    }
}
