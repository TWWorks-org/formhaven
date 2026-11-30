<?php

namespace Tests\Feature;

use App\Http\Controllers\ContentController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Section views and button clicks on the public pages. The script in
 * resources/views/partials/analytics.blade.php sends view:<section> for each
 * [data-section] block and the value of data-click="click:<section>:<label>"
 * (App\Support\Umami::click) for a marked button or link. It uses our own
 * attribute, not the tracker's data-umami-event: the tracker holds a marked link
 * back until its request has finished, and a button must never wait for
 * analytics. Everything is in the event name,
 * so the names must keep one shape on every page: short lowercase slugs, at most
 * 50 characters in all, and a section slug only once per page.
 * Analytics is set up from config here with invented values, as in AnalyticsScriptTest.
 */
class PageDesignTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const SCRIPT = 'https://analytics.example.test/script.js';

    /** A line only the section script holds. */
    private const SECTION_SCRIPT = "send('view:' + slug)";

    private const MAX_EVENT_NAME = 50;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://forms.example.test',
            'services.umami.website_id' => '00000000-0000-4000-8000-000000000001',
            'services.umami.script_url' => self::SCRIPT,
        ]);
    }

    /**
     * The pages that sell: each needs a hero section and a marked action of its own.
     *
     * @return list<string>
     */
    private static function moneyPages(): array
    {
        return array_merge(
            ['/', '/pricing', '/guides', '/templates'],
            array_map(fn ($slug) => "/alternatives/{$slug}", array_keys(ContentController::alternatives())),
            array_map(fn ($slug) => "/guides/{$slug}", array_keys(ContentController::guides())),
            array_map(fn ($slug) => "/templates/{$slug}", array_keys(ContentController::templates())),
        );
    }

    /** @return list<string> every public page type that loads the tracker */
    private static function publicPages(): array
    {
        return array_merge(self::moneyPages(), ['/legal/privacy', '/legal/terms', '/report', '/login', '/register']);
    }

    /** @return list<string> */
    private static function attributeValues(string $html, string $attribute): array
    {
        preg_match_all('/\s'.preg_quote($attribute, '/').'="([^"]*)"/', $html, $m);

        return $m[1];
    }

    public function test_every_public_page_type_sends_well_formed_event_names(): void
    {
        $pages = self::publicPages();
        $this->assertGreaterThan(20, count($pages), 'the content lists were read');

        foreach ($pages as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertStringContainsString(self::SCRIPT, $html, "{$path} loads the tracker");
            $this->assertStringContainsString(self::SECTION_SCRIPT, $html, "{$path} loads the section script next to the tracker");

            $sections = self::attributeValues($html, 'data-section');
            foreach ($sections as $slug) {
                $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $slug, "{$path}: section slug {$slug}");
                $this->assertLessThanOrEqual(self::MAX_EVENT_NAME, strlen('view:'.$slug), "{$path}: view:{$slug} is too long");
                $this->assertNotContains($slug, ['nav', 'footer'], "{$path}: {$slug} is a click-only section");
            }
            $this->assertSame($sections, array_values(array_unique($sections)), "{$path} uses a section slug twice");

            foreach (self::attributeValues($html, 'data-click') as $event) {
                $this->assertMatchesRegularExpression('/^click:[a-z0-9-]+:[a-z0-9-]+$/', $event, "{$path}: click event {$event}");
                $this->assertLessThanOrEqual(self::MAX_EVENT_NAME, strlen($event), "{$path}: {$event} is too long");
                // A click is placed by its section: the navigation, the footer, or a section this page marks.
                $this->assertContains(explode(':', $event)[1], array_merge(['nav', 'footer'], $sections), "{$path}: {$event} names a section the page does not mark");
            }

            // The tracker's own click attribute would hold the link back until its request has finished.
            $this->assertDoesNotMatchRegularExpression('/data-umami-event\s*=\s*["\']?click:/i', $html, "{$path} marks a click with the tracker's attribute");
            $this->assertStringNotContainsString('data-umami-event', $html, "{$path} carries the tracker's click attribute");
        }
    }

    public function test_each_money_page_marks_its_hero_and_an_action_of_its_own(): void
    {
        foreach (self::moneyPages() as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertContains('hero', self::attributeValues($html, 'data-section'), "{$path} has no hero section");
            $this->assertContains('final-cta', self::attributeValues($html, 'data-section'), "{$path} has no closing call to action section");

            $events = self::attributeValues($html, 'data-click');
            $own = array_filter($events, fn ($event) => ! in_array(explode(':', $event)[1], ['nav', 'footer'], true));
            $this->assertNotEmpty($own, "{$path} marks no action outside the navigation and footer");
            $this->assertContains('click:final-cta:signup', $events, "{$path}: the closing action is not marked");
            $this->assertContains('click:nav:signup', $events, "{$path}: the navigation's trial button is not marked");
            $this->assertContains('click:nav:pricing', $events, "{$path}: the navigation's pricing link is not marked");
            $this->assertContains('click:footer:signup', $events, "{$path}: the footer's trial link is not marked");
        }
    }

    public function test_the_landing_and_pricing_pages_mark_the_sections_and_actions_they_are_judged_on(): void
    {
        $home = $this->get('/')->assertOk()->getContent();
        foreach (['hero', 'how-it-works', 'features', 'pricing', 'faq', 'final-cta'] as $slug) {
            $this->assertContains($slug, self::attributeValues($home, 'data-section'), "the landing page has no {$slug} section");
        }
        foreach (['click:hero:signup', 'click:hero:demo', 'click:how-it-works:demo', 'click:pricing:signup', 'click:pricing:pricing'] as $event) {
            $this->assertContains($event, self::attributeValues($home, 'data-click'), "the landing page does not mark {$event}");
        }

        $pricing = $this->get('/pricing')->assertOk()->getContent();
        foreach (['hero', 'calculator', 'price-list', 'faq', 'final-cta'] as $slug) {
            $this->assertContains($slug, self::attributeValues($pricing, 'data-section'), "the pricing page has no {$slug} section");
        }
        $this->assertContains('click:calculator:signup', self::attributeValues($pricing, 'data-click'));
    }

    public function test_the_not_found_page_keeps_the_same_event_shape(): void
    {
        $html = $this->get('/no-such-page')->assertNotFound()->getContent();

        $this->assertStringContainsString(self::SECTION_SCRIPT, $html);
        $this->assertSame(['not-found'], self::attributeValues($html, 'data-section'));
        $this->assertContains('click:not-found:pricing', self::attributeValues($html, 'data-click'));
    }

    public function test_a_signed_in_visitor_gets_no_section_script(): void
    {
        $user = User::factory()->create();

        foreach (['/', '/pricing', '/guides'] as $path) {
            $html = $this->actingAs($user)->get($path)->assertOk()->getContent();

            $this->assertStringContainsString('</head>', $html);
            $this->assertStringContainsString('data-section="hero"', $html, "{$path} rendered its page");
            $this->assertStringNotContainsString(self::SCRIPT, $html);
            $this->assertStringNotContainsString("'view:'", $html, "{$path} sends section views while signed in");
        }
    }

    public function test_a_page_with_a_one_time_value_in_its_address_gets_no_section_script(): void
    {
        $html = $this->get('/reset-password/one-time-token-123?email=someone%40example.com')->assertOk()->getContent();

        $this->assertStringContainsString('</head>', $html);
        $this->assertStringNotContainsString("'view:'", $html);
    }

    public function test_an_install_with_no_analytics_renders_no_section_script_and_no_click_marker(): void
    {
        config(['services.umami.website_id' => null]);

        foreach (['/', '/pricing', '/login'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertStringContainsString('</head>', $html);
            $this->assertStringNotContainsString("'view:'", $html, "{$path} holds the section script");
            $this->assertStringNotContainsString('data-click', $html, "{$path} holds a click marker");
            $this->assertStringNotContainsString('data-umami-event', $html, "{$path} holds a click marker");
            $this->assertDoesNotMatchRegularExpression('/umami/i', $html, "{$path} names the tracker");
        }
    }

    public function test_the_section_script_reads_the_slug_only_and_stores_nothing(): void
    {
        $script = $this->sectionScript();

        $this->assertStringContainsString("rootMargin: '0px 0px -50% 0px', threshold: 0", $script);
        $this->assertStringContainsString("getAttribute('data-section')", $script);
        $this->assertStringContainsString('observer.unobserve(entry.target)', $script);
        $this->assertStringContainsString('window.umami.track(name)', $script);
        foreach (['cookie', 'localStorage', 'sessionStorage', 'indexedDB', 'textContent', 'innerText', 'innerHTML', 'fetch(', 'XMLHttpRequest'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $script, "the section script uses {$forbidden}");
        }
    }

    public function test_a_marked_click_is_read_and_never_held_back(): void
    {
        $script = $this->sectionScript();

        $this->assertMatchesRegularExpression("/document\.addEventListener\('click', function \(e\) \{.*?\}, true\);/s", $script, 'one capture-phase click listener');
        $this->assertSame(1, substr_count($script, "addEventListener('click'"));
        $this->assertStringContainsString("e.target.closest('[data-click]')", $script);
        $this->assertStringContainsString("send(el.getAttribute('data-click'))", $script);
        // The listener sits above the IntersectionObserver check, so a browser without one still counts clicks.
        $this->assertLessThan(strpos($script, "!('IntersectionObserver' in window)"), strpos($script, "addEventListener('click'"));
        foreach (['preventDefault', 'stopPropagation', 'stopImmediatePropagation', 'location', '.href', 'window.open', 'submit('] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $script, "the section script uses {$forbidden}");
        }
    }

    /** The inline script that holds the section observer and the click listener, as the home page renders it. */
    private function sectionScript(): string
    {
        $html = $this->get('/')->assertOk()->getContent();
        $at = strpos($html, self::SECTION_SCRIPT);
        $this->assertNotFalse($at);
        $from = strrpos(substr($html, 0, $at), '<script>');
        $this->assertNotFalse($from);

        return substr($html, $from, strpos($html, '</script>', $at) - $from);
    }
}
