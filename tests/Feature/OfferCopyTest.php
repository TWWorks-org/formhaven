<?php

namespace Tests\Feature;

use App\Support\Bill;
use Tests\TestCase;

/**
 * The offer: a form check for the client sites a freelancer or agency runs. The first screen states
 * what happens to a lead an inbox refuses, the pages answer the buyer's four doubts (do I need it,
 * who pays, what do I charge for, what can go wrong), every price in those answers comes from
 * config/billing.php, and no line promises to notice mail the code cannot see: the mail transport
 * detects a refused send, never a message sitting in a spam folder or unread.
 */
class OfferCopyTest extends TestCase
{
    private function text(string $html): string
    {
        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }

    private function mainOf(string $path): string
    {
        preg_match('#<main\b[^>]*>(.*)</main>#s', $this->get($path)->assertOk()->getContent(), $m);

        return $this->text($m[1] ?? '');
    }

    /** The hero is the first section in <main>: what a visitor reads before scrolling. */
    private function heroOf(string $path): string
    {
        preg_match('#<main\b[^>]*>\s*<section\b.*?</section>#s', $this->get($path)->assertOk()->getContent(), $m);
        $this->assertNotEmpty($m, "{$path} has no hero section");

        return $this->text($m[0]);
    }

    public function test_the_first_screen_names_the_buyer_the_alert_and_the_care_plan_price(): void
    {
        $hero = $this->heroOf('/');
        $one = Bill::format(config('billing.per_form.monthly_eur'));

        $this->assertStringContainsString('For freelancers and agencies with client sites', $hero);
        $this->assertStringContainsString('The EU form backend your AI agent sets up.', $hero);
        $this->assertStringContainsString("you hear it when a client's inbox refuses a message.", $hero);
        $this->assertStringContainsString('Put it in your care plan as the form check, at '.$one.' per form a month.', $hero);
    }

    public function test_the_first_screen_says_what_happens_to_a_refused_lead(): void
    {
        $hero = $this->heroOf('/');

        $this->assertStringContainsString("A lead your client's inbox refuses stays saved.", $hero);
        $this->assertStringContainsString('Send again delivers it once the inbox works.', $hero);
    }

    public function test_the_pages_answer_need_budget_authority_and_fear(): void
    {
        $home = $this->mainOf('/');
        $pricing = $this->mainOf('/pricing');
        $p = config('billing.per_form');
        $country = trim(explode(',', config('legal.hosting.place.en'))[1]);

        // Need: why pay instead of wiring a handler for free.
        $this->assertStringContainsString('Why not wire up a form handler myself?', $home);
        // Budget: the client pays nothing of their own; the price is read from config.
        $this->assertStringContainsString('My client will not pay for another subscription.', $pricing);
        $this->assertStringContainsString('Each client form adds '.Bill::format($p['monthly_eur']).' to your bill, or '.Bill::format($p['lower_monthly_eur']).' from the '.Bill::firstLowerForm().' form, above the minimum of '.$p['min_forms'].' forms.', $pricing);
        // Authority: what the agency can tell the client it is charging for.
        $this->assertStringContainsString('What do I tell my client they are paying for?', $pricing);
        $this->assertStringContainsString('Their messages are saved in '.$country.' and sent under your name', $pricing);
        // Fear: what happens to a refused message, and the one case the code cannot see.
        $this->assertStringContainsString("What happens if a client's inbox refuses a message?", $home);
        $this->assertStringContainsString('Does FormHaven see a message that lands in a spam folder?', $home);
    }

    public function test_no_selling_page_promises_to_notice_mail_it_cannot_see(): void
    {
        $promises = '/does not arrive|doesn\'t arrive|not getting through|does not get through|stops? working|never (?:lose|miss)|no lead is lost|nothing is ever lost|lands? in (?:the|their|your) inbox/i';

        foreach (['/', '/pricing', '/llms.txt'] as $path) {
            $text = $path === '/llms.txt' ? $this->get($path)->getContent() : $this->mainOf($path);
            $this->assertDoesNotMatchRegularExpression($promises, $text, "{$path} promises to notice something the mail transport cannot detect");
        }
        // The German page: "if a message does not arrive, we write to you" was the same overpromise.
        $this->assertDoesNotMatchRegularExpression('/nicht an, schreiben wir/u', $this->mainOf('/guides/kontaktformular-dsgvo'));
    }

    public function test_the_shared_descriptions_name_the_client_sites_and_the_refused_message(): void
    {
        // The home page carries both: Organization is on every page, SoftwareApplication on the home page only.
        $html = $this->get('/')->assertOk()->getContent();
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $ld);
        $descriptions = collect($ld[1])->map(fn ($json) => json_decode($json, true))->filter(fn ($s) => in_array($s['@type'] ?? null, ['Organization', 'SoftwareApplication'], true))->pluck('description');

        $this->assertCount(2, $descriptions);
        foreach ($descriptions as $description) {
            $this->assertMatchesRegularExpression('/client sites/', $description);
            $this->assertMatchesRegularExpression('/inbox refuses one/', $description);
        }
        $this->assertStringContainsString('you hear it when an inbox refuses one.', $this->text(preg_replace('#^.*<footer\b#s', '<footer', $html)));
        $this->assertStringContainsString('running static or AI-built client sites', $this->get('/llms.txt')->getContent());
    }
}
