<?php

namespace Tests\Feature;

use App\Http\Controllers\ContentController;
use Tests\TestCase;

class GuidesHubTest extends TestCase
{
    public function test_every_guide_sits_in_exactly_one_hub_section(): void
    {
        $grouped = array_merge(...array_values(ContentController::GUIDE_GROUPS));

        $this->assertSame([], array_diff(array_keys(ContentController::guides()), $grouped), 'A guide is missing from ContentController::GUIDE_GROUPS, so the hub would not list it');
        $this->assertSame([], array_diff($grouped, array_keys(ContentController::guides())), 'GUIDE_GROUPS names a guide that does not exist');
        $this->assertSame(count($grouped), count(array_unique($grouped)), 'A guide is listed in two hub sections');
    }

    public function test_the_hub_links_every_guide_and_is_linked_from_every_page(): void
    {
        $html = $this->get('/guides')->assertOk()->getContent();

        foreach (array_keys(ContentController::guides()) as $slug) {
            $this->assertStringContainsString('href="'.route('guides.show', $slug).'"', $html, "The hub does not link {$slug}");
        }

        foreach (['/', '/pricing', '/guides/astro-contact-form'] as $path) {
            $this->get($path)->assertSee('href="'.route('guides.index').'"', false);
        }

        $this->get('/llms.txt')->assertSee(route('guides.index'), false);
    }

    /** A guide that feeds one page links it beside the main button and as the first card, and never twice in the cards. */
    public function test_a_feeder_guide_links_its_page_in_the_first_screen_and_the_first_card(): void
    {
        $feeders = array_filter(ContentController::guides(), fn (array $guide) => isset($guide['secondary']));
        $this->assertNotEmpty($feeders);

        foreach ($feeders as $slug => $guide) {
            [$route, $target] = $guide['secondary'];
            $href = 'href="'.route($route, $target ?? []).'"';
            $html = $this->get("/guides/{$slug}")->assertOk()->getContent();

            preg_match('#<main\b[^>]*>.*?<section\b.*?</section>#s', $html, $hero);
            $this->assertStringContainsString($href, $hero[0] ?? '', "{$slug}: the hero does not link the page it feeds");

            preg_match('#<h2[^>]*>More to read</h2>(.*?)</section>#s', $html, $more);
            preg_match_all('#<a href="([^"]*)"#', $more[1] ?? '', $cards);
            $this->assertSame('href="'.($cards[1][0] ?? '').'"', $href, "{$slug}: the first card is not the page it feeds");
            $this->assertSame(count($cards[1]), count(array_unique($cards[1])), "{$slug}: a card is listed twice");
        }
    }
}
