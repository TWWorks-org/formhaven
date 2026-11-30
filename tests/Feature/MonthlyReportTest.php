<?php

namespace Tests\Feature;

use App\Actions\BlockSender;
use App\Actions\DeleteForm;
use App\Actions\RetryDeliveries;
use App\Mcp\Servers\FormHavenServer;
use App\Mcp\Tools\ListFormsTool;
use App\Models\DeliveryFailure;
use App\Models\Form;
use App\Models\FormMonthlyCount;
use App\Support\MonthlyReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * The monthly proof line: one form, one month, counted when each thing happened, because failures
 * are deleted by Send again and messages are pruned. The axis is what happened to the emails
 * (nothing, refused, held, sent again, still waiting) and when counting started (part of a month,
 * a whole month, before it existed), so each case varies one of those.
 */
class MonthlyReportTest extends TestCase
{
    use RefreshDatabase;

    /** The same promises the selling pages may not make, plus the words a send cannot prove. */
    private const BANNED = '/does not arrive|doesn\'t arrive|not getting through|does not get through|stops? working|never (?:lose|miss)|no lead is lost|nothing is ever lost|lands? in (?:the|their|your) inbox/i';

    private const UNPROVABLE = '/arriv|deliver|landed|inbox|\bread\b|\bopened\b/i';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        Carbon::setTestNow('2026-11-25 10:00:00');
    }

    /** The real transport with a canned answer from the provider: [] is a clean send. */
    private function provider(array $result, bool $success = true): void
    {
        config([
            'mail.default' => 'cloudflare',
            'mail.from.address' => 'hello@forms.example.test',
            'services.cloudflare_email.account_id' => 'acc123',
            'services.cloudflare_email.token' => 'tok',
        ]);
        // A fresh fake each time: stubs add up, and the first one registered would keep answering.
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.cloudflare.com/*' => Http::response(['success' => $success, 'result' => $result, 'errors' => $success ? [] : [['code' => 1, 'message' => 'down']]])]);
    }

    private function submit(Form $form, array $fields = ['name' => 'Anna Example', 'email' => 'anna@example.org', 'message' => 'Can you call me back?']): void
    {
        // The sync queue rethrows a failed send after failed() ran; a visitor never sees that on a real queue.
        try {
            $this->postJson("/f/{$form->public_id}", $fields);
        } catch (\Throwable) {
        }
    }

    private function row(Form $form, string $month = '2026-11'): array
    {
        return FormMonthlyCount::where('form_id', $form->id)->where('month', $month)->first()?->only(FormMonthlyCount::COUNTERS) ?? [];
    }

    private function retry(Form $form): void
    {
        RateLimiter::clear('retry-deliveries:'.$form->id);

        app(RetryDeliveries::class)->handle($form);
    }

    private function line(Form $form, string $month = '2026-11'): ?string
    {
        return MonthlyReport::for($form, Carbon::parse($month.'-01'))['line'] ?? null;
    }

    public function test_receiving_counts_real_messages_spam_and_emails_accepted_for_sending(): void
    {
        $this->provider([]);
        $form = Form::factory()->create(['name' => 'Contact form']);

        $this->submit($form);
        $this->submit($form, ['message' => 'Buy links', '_gotcha' => 'filled by a bot']);

        $this->assertSame(['received' => 1, 'spam' => 1, 'sent' => 1, 'resent' => 0, 'refused' => 0, 'held' => 0], $this->row($form));
    }

    public function test_each_kind_of_failed_send_counts_as_refused(): void
    {
        $form = Form::factory()->create();

        $this->provider(['permanent_bounces' => [$form->user->email]]);
        $this->submit($form);
        $this->provider(['suppressed_recipients' => [$form->user->email]]);
        $this->submit($form);
        $this->provider([], success: false);
        $this->submit($form);

        $this->assertEqualsCanonicalizing(['bounced', 'suppressed', 'error'], DeliveryFailure::pluck('kind')->all());
        $this->assertSame(['received' => 3, 'spam' => 0, 'sent' => 0, 'resent' => 0, 'refused' => 3, 'held' => 0], $this->row($form));
    }

    public function test_an_email_held_by_the_daily_limit_counts_as_held_without_a_send(): void
    {
        $this->provider([]);
        config(['mail.budget.per_form_per_day' => 1]);
        $form = Form::factory()->create();

        $this->submit($form);
        $this->submit($form);

        $this->assertSame(1, DeliveryFailure::where('kind', DeliveryFailure::HELD_FORM)->count());
        $this->assertSame(['received' => 2, 'spam' => 0, 'sent' => 1, 'resent' => 0, 'refused' => 0, 'held' => 1], $this->row($form));
    }

    public function test_send_again_counts_in_the_month_of_the_failure_it_settles(): void
    {
        $form = Form::factory()->create(['name' => 'Contact form']);
        $this->provider(['permanent_bounces' => [$form->user->email]]);
        $this->submit($form);

        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->provider([]);
        $this->retry($form);

        $this->assertSame(['received' => 1, 'spam' => 0, 'sent' => 0, 'resent' => 1, 'refused' => 1, 'held' => 0], $this->row($form, '2026-11'));
        $this->assertSame(['received' => 0, 'spam' => 0, 'sent' => 1, 'resent' => 0, 'refused' => 0, 'held' => 0], $this->row($form, '2026-12'));
    }

    public function test_marking_spam_and_not_spam_moves_the_message_in_the_month_it_was_received(): void
    {
        $this->provider([]);
        $form = Form::factory()->create();
        $this->submit($form);
        $submission = $form->submissions()->sole();

        Carbon::setTestNow('2026-12-02 09:00:00');
        app(BlockSender::class)->block($submission, null);
        $this->assertSame([1, 0], [$this->row($form)['spam'], $this->row($form)['received']]);

        app(BlockSender::class)->unblock($submission->fresh());
        $this->assertSame([0, 1], [$this->row($form)['spam'], $this->row($form)['received']]);
        $this->assertSame([], $this->row($form, '2026-12'), 'A correction never makes a row for the month it was made in');
    }

    public function test_a_message_from_before_counting_started_is_not_corrected_into_a_month(): void
    {
        $form = Form::factory()->create();
        $old = $form->submissions()->create(['data' => ['message' => 'Hi']]);
        $old->forceFill(['created_at' => '2026-10-10 12:00:00'])->save();

        app(BlockSender::class)->block($old, null);

        $this->assertSame([], $this->row($form, '2026-10'));
    }

    public function test_the_line_for_a_month_with_no_failures(): void
    {
        $this->provider([]);
        $form = Form::factory()->create(['name' => 'Contact form']);
        $this->submit($form);
        $this->submit($form);
        $this->submit($form, ['message' => 'spam', '_gotcha' => 'x']);

        $this->assertSame('Contact form, 25 November 2026: 2 messages received, 1 spam message filtered out. 2 notification emails were accepted for sending by the mail provider.', $this->line($form));
    }

    public function test_the_line_when_a_refused_email_was_sent_again(): void
    {
        $form = Form::factory()->create(['name' => 'Contact form']);
        $this->provider(['permanent_bounces' => [$form->user->email]]);
        $this->submit($form);
        $this->provider([]);
        $this->retry($form);

        $this->assertSame('Contact form, 25 November 2026: 1 message received, no spam. 1 notification email was accepted for sending by the mail provider. 1 email could not be sent to its address. It was sent again later.', $this->line($form));
    }

    public function test_the_line_when_some_refused_emails_still_wait_and_it_stays_true_for_a_past_month(): void
    {
        $form = Form::factory()->create(['name' => 'Contact form']);
        $this->provider(['permanent_bounces' => [$form->user->email]]);
        $this->submit($form);
        $this->submit($form);
        $this->submit($form);
        // Send again: the first is accepted, the other two bounce once more.
        $bounce = ['success' => true, 'result' => ['permanent_bounces' => [$form->user->email]]];
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.cloudflare.com/*' => Http::sequence()->push(['success' => true, 'result' => []])->push($bounce)->push($bounce)]);
        $this->retry($form);

        Carbon::setTestNow('2026-12-03 09:00:00');
        $this->assertSame('Contact form, 25 to 30 November 2026: 3 messages received, no spam. 1 notification email was accepted for sending by the mail provider. 3 emails could not be sent to their addresses. 1 of them was sent again later. 2 still wait to be sent again, and the messages are saved.', $this->line($form));

        // Sent again in December: November's line no longer says they wait, because they do not.
        $this->provider([]);
        $this->retry($form);
        $this->assertSame('Contact form, 25 to 30 November 2026: 3 messages received, no spam. 1 notification email was accepted for sending by the mail provider. 3 emails could not be sent to their addresses. All 3 were sent again later.', $this->line($form));
        $this->assertSame('Contact form, 1 to 3 December 2026: no messages came in. 2 notification emails were accepted for sending by the mail provider.', $this->line($form, '2026-12'));
    }

    public function test_a_send_again_that_fails_again_still_waits_in_the_month_it_first_failed(): void
    {
        $form = Form::factory()->create(['name' => 'Contact form']);
        $this->provider(['permanent_bounces' => [$form->user->email]]);
        $this->submit($form);

        Carbon::setTestNow('2026-12-03 09:00:00');
        $this->retry($form);

        $this->assertSame(1, $this->row($form)['refused'], 'The same email failing again is not a second failed email');
        $this->assertSame('Contact form, 25 to 30 November 2026: 1 message received, no spam. 1 email could not be sent to its address. It still waits to be sent again, and the message is saved.', $this->line($form));
        $this->assertSame('Contact form, 1 to 3 December 2026: no messages came in.', $this->line($form, '2026-12'));
    }

    public function test_the_line_when_the_daily_limit_held_an_email(): void
    {
        $this->provider([]);
        config(['mail.budget.per_form_per_day' => 1]);
        $form = Form::factory()->create(['name' => 'Contact form']);
        $this->submit($form);
        $this->submit($form);

        $this->assertSame('Contact form, 25 November 2026: 2 messages received, no spam. 1 notification email was accepted for sending by the mail provider. 1 email was held back by the daily email limit. It still waits to be sent again, and the message is saved.', $this->line($form));
    }

    public function test_a_quiet_month_says_so_and_a_month_before_counting_has_no_report(): void
    {
        $form = Form::factory()->create(['name' => 'Contact form']);

        Carbon::setTestNow('2027-01-05 09:00:00');

        $this->assertSame('Contact form, December 2026: no messages came in.', $this->line($form, '2026-12'));
        $this->assertSame('Contact form, 1 to 5 January 2027: no messages came in.', $this->line($form, '2027-01'));
        $this->assertNull(MonthlyReport::for($form, Carbon::parse('2026-10-01')), 'Before counting started there is nothing to report, not zeros');
        $this->assertNull(MonthlyReport::for($form, Carbon::parse('2027-02-01')), 'A month that has not started has no report');
    }

    public function test_singular_and_spam_only_wording(): void
    {
        $c = fn (array $set) => [...['received' => 0, 'spam' => 0, 'emails_sent' => 0, 'emails_sent_again' => 0, 'emails_refused' => 0, 'emails_held' => 0, 'emails_waiting' => 0], ...$set];

        $this->assertSame('Quote form, October 2026: no real messages came in, and 1 spam message was filtered out.', MonthlyReport::line('Quote form', 'October 2026', $c(['spam' => 1])));
        $this->assertSame('Quote form, October 2026: 1 message received, no spam. No notification emails went out.', MonthlyReport::line('Quote form', 'October 2026', $c(['received' => 1])));
        $this->assertSame('Quote form, October 2026: 1,200 messages received, 2 spam messages filtered out. 1,200 notification emails were accepted for sending by the mail provider. 2 emails were held back by the daily email limit. 1 of them was sent again later. 1 still waits to be sent again, and the message is saved.',
            MonthlyReport::line('Quote form', 'October 2026', $c(['received' => 1200, 'spam' => 2, 'emails_sent' => 1200, 'emails_held' => 2, 'emails_sent_again' => 1, 'emails_waiting' => 1])));
    }

    public function test_no_line_promises_what_a_send_cannot_prove(): void
    {
        $c = ['received' => 0, 'spam' => 0, 'emails_sent' => 0, 'emails_sent_again' => 0, 'emails_refused' => 0, 'emails_held' => 0, 'emails_waiting' => 0];
        $cases = [$c, ['spam' => 3] + $c, ['received' => 1, 'emails_sent' => 1] + $c, ['received' => 5, 'emails_sent' => 4, 'emails_refused' => 1, 'emails_waiting' => 1] + $c,
            ['received' => 5, 'emails_sent' => 5, 'emails_refused' => 1, 'emails_sent_again' => 1] + $c, ['received' => 2, 'emails_sent' => 1, 'emails_held' => 1, 'emails_waiting' => 1] + $c,
            ['received' => 9, 'emails_refused' => 4, 'emails_held' => 5, 'emails_sent_again' => 2, 'emails_waiting' => 3] + $c];

        foreach ($cases as $counts) {
            $line = MonthlyReport::line('Contact form', 'October 2026', $counts);
            $this->assertDoesNotMatchRegularExpression(self::BANNED, $line);
            $this->assertDoesNotMatchRegularExpression(self::UNPROVABLE, $line);
            $this->assertDoesNotMatchRegularExpression('/[\x{2013}\x{2014}]/u', $line);
        }
    }

    public function test_rest_and_mcp_carry_the_report_block(): void
    {
        $this->provider([]);
        $form = Form::factory()->create(['name' => 'Contact form']);
        $this->submit($form);
        $headers = ['Authorization' => 'Bearer '.$form->user->createToken('t')->plainTextToken];

        $report = $this->getJson("/api/v1/forms/{$form->public_id}", $headers)->assertOk()->json('data.report');

        $this->assertNull($report['last_month']);
        $this->assertSame('2026-11', $report['this_month']['month']);
        $this->assertSame(1, $report['this_month']['counts']['received']);
        $this->assertSame(1, $report['this_month']['counts']['emails_sent']);
        $this->assertFalse($report['this_month']['complete']);
        $this->assertStringStartsWith('Contact form, 25 November 2026: 1 message received', $report['this_month']['line']);
        $this->assertSame($report, $this->getJson('/api/v1/forms', $headers)->json('data.0.report'));

        FormHavenServer::actingAs($form->user)->tool(ListFormsTool::class)->assertOk()->assertSee(['"report"', 'Contact form, 25 November 2026: 1 message received']);
    }

    public function test_the_form_page_shows_both_lines_with_a_copy_button(): void
    {
        $this->provider([]);
        $form = Form::factory()->create(['name' => 'Contact form']);
        $this->submit($form);
        Carbon::setTestNow('2026-12-03 09:00:00');
        $this->actingAs($form->user);

        Volt::test('forms.show', ['form' => $form])
            ->assertSee('Monthly report')
            // The visible paragraph, not only the copy button's text, which carries the same line.
            ->assertSeeHtml('<p class="text-sm">Contact form, 25 to 30 November 2026: 1 message received, no spam. 1 notification email was accepted for sending by the mail provider.</p>')
            ->assertSeeHtml('<p class="text-sm">Contact form, 1 to 3 December 2026: no messages came in.</p>')
            ->assertSee('Copy line');
    }

    public function test_deleting_a_form_deletes_its_counts(): void
    {
        $this->provider([]);
        $form = Form::factory()->create(['name' => 'Contact form']);
        $this->submit($form);
        $this->assertSame(1, FormMonthlyCount::count());

        app(DeleteForm::class)->handle($form, 'Contact form');

        $this->assertSame(0, FormMonthlyCount::count());
    }

    public function test_a_counting_failure_never_breaks_a_submission_or_its_email(): void
    {
        $this->provider([]);
        $form = Form::factory()->create();
        Schema::drop('form_monthly_counts');

        $this->postJson("/f/{$form->public_id}", ['message' => 'Hi'])->assertOk()->assertJson(['ok' => true]);

        $this->assertSame(1, $form->submissions()->count());
        Http::assertSentCount(1);
    }
}
