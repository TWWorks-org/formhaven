<?php

namespace Tests\Feature;

use App\Actions\ReceiveSubmission;
use App\Actions\ReportDeliveryFailure;
use App\Mail\DeliveryProblem;
use App\Mail\DeliveryRefused;
use App\Mail\FormQuiet;
use App\Mail\SubmissionReceived;
use App\Mcp\Servers\FormHavenServer;
use App\Mcp\Tools\UpdateFormTool;
use App\Models\DeliveryFailure;
use App\Models\Form;
use App\Models\FormRecipient;
use App\Models\User;
use App\Support\WebhookTarget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Alerts to a form's alert address, and the once-per-spell quiet alert. The delivery side varies
 * whose address fails (a recipient's, a confirmation link, the owner's own) and where the alert
 * goes (JSON or Slack). The quiet side varies how often the form usually gets mail (hourly, twice
 * a day, every ten days) around its limit, and which channels can reach the owner.
 */
class AlertTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Public test addresses, so no test depends on real DNS.
        WebhookTarget::$resolver = fn (string $host) => match ($host) {
            'hooks.example.com' => ['93.184.215.14'],
            'hooks.slack.com' => ['34.226.36.48'],
            'down.example.com' => ['93.184.215.14'],
            default => [],
        };
        Http::fake(['hooks.example.com/*' => Http::response('', 200), 'hooks.slack.com/*' => Http::response('ok', 200)]);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        WebhookTarget::$resolver = null;
        parent::tearDown();
    }

    private function alertedForm(array $attributes = []): Form
    {
        return Form::factory()->create(['alert_url' => 'https://hooks.example.com/alert', 'webhook_secret' => 'whsec_test', ...$attributes]);
    }

    private function recipient(Form $form, string $email = 'client@example.net'): FormRecipient
    {
        $recipient = $form->recipients()->create(['email' => $email]);
        $recipient->forceFill(['confirmed_at' => now()])->save();

        return $recipient;
    }

    /** The last attempt of a submission email to $to (null: the owner) failed with a bounce. */
    private function failEmail(Form $form, ?FormRecipient $to = null): void
    {
        $submission = $form->submissions()->create(['data' => ['name' => 'Anna Visitor', 'message' => 'Secret question about my order']]);
        $submission->forceFill(['emails_pending' => 1])->save();

        (new SubmissionReceived($submission, $to))->failed(new DeliveryRefused('bounced', DeliveryRefused::BOUNCED));
    }

    /** @return list<array> the JSON bodies posted to the alert address */
    private function alerts(): array
    {
        return collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/alert') || str_contains($pair[0]->url(), 'hooks.slack.com'))
            ->map(fn ($pair) => json_decode($pair[0]->body(), true))->values()->all();
    }

    private function verifies(Request $request, string $secret): bool
    {
        [$t, $v1] = array_map(fn ($p) => explode('=', $p, 2)[1], explode(',', $request->header('FormHaven-Signature')[0]));

        return hash_equals(hash_hmac('sha256', "{$t}.{$request->body()}", $secret), $v1) && abs(time() - (int) $t) < 5;
    }

    /** A form that got $count real messages, $gapHours apart, the last one $hoursAgo ago. */
    private function quietForm(int $count, int $gapHours, int $hoursAgo, array $attributes = []): Form
    {
        return $this->alertedForm($attributes + [
            'messages_total' => $count,
            'typical_gap_hours' => $gapHours,
            'last_message_at' => now()->subHours($hoursAgo),
        ]);
    }

    private function key(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    // Delivery failures

    public function test_a_recipient_failure_posts_a_signed_alert_without_the_answers_and_still_emails(): void
    {
        $form = $this->alertedForm(['name' => 'Quote form']);
        $this->failEmail($form, $this->recipient($form));

        Http::assertSent(fn (Request $request) => $request->url() === 'https://hooks.example.com/alert' && $this->verifies($request, 'whsec_test'));
        Http::assertSent(fn (Request $request) => ! str_contains($request->body(), 'Anna Visitor') && ! str_contains($request->body(), 'Secret question'));

        [$alert] = $this->alerts();
        $failure = DeliveryFailure::sole();
        $this->assertSame('delivery.failed', $alert['event']);
        $this->assertFalse($alert['test']);
        $this->assertSame(['id' => $form->public_id, 'name' => 'Quote form'], $alert['form']);
        $this->assertSame('client@example.net', $alert['address']);
        $this->assertFalse($alert['own_address']);
        $this->assertFalse($alert['confirmation']);
        $this->assertSame(1, $alert['waiting']);
        $this->assertSame('A message did not reach client@example.net. '.$failure->explain().' The message is saved in your dashboard, so nothing is lost.', $alert['message']);
        $this->assertSame($failure->fix(), $alert['fix']);
        $this->assertSame(route('forms.show', $form), $alert['dashboard_url']);

        Mail::assertQueued(DeliveryProblem::class, 1);
    }

    public function test_the_owners_own_address_failing_reaches_the_alert_address_and_still_gets_no_email(): void
    {
        $form = $this->alertedForm();
        $this->failEmail($form);

        [$alert] = $this->alerts();
        $this->assertTrue($alert['own_address']);
        $this->assertSame($form->user->email, $alert['address']);
        $this->assertStringStartsWith('A message did not reach your own address, '.$form->user->email.'.', $alert['message']);
        Mail::assertNothingQueued();
    }

    public function test_a_confirmation_link_that_bounced_alerts_with_the_confirmation_fix(): void
    {
        $form = $this->alertedForm();
        $recipient = $form->recipients()->create(['email' => 'clinet@example.net']);
        $failure = DeliveryFailure::record($form, null, $recipient, $recipient->email, new DeliveryRefused('bounced', DeliveryRefused::BOUNCED));

        app(ReportDeliveryFailure::class)->handle($failure);

        [$alert] = $this->alerts();
        $this->assertTrue($alert['confirmation']);
        $this->assertSame(0, $alert['waiting']);
        $this->assertSame(Form::CONFIRMATION_FIX, $alert['fix']);
        $this->assertStringStartsWith('The confirmation email to clinet@example.net did not arrive.', $alert['message']);
    }

    public function test_the_alert_address_hears_once_a_day_per_address_like_the_email(): void
    {
        $form = $this->alertedForm();
        $client = $this->recipient($form);
        $other = $this->recipient($form, 'other@example.net');

        $this->failEmail($form, $client);
        $this->failEmail($form, $client);
        $this->failEmail($form);
        $this->failEmail($form);
        $this->assertCount(2, $this->alerts(), 'one for the client, one for the owner, each once');

        $this->failEmail($form, $other);
        $this->assertCount(3, $this->alerts());

        $this->travel(25)->hours();
        $this->failEmail($form, $client);
        $this->failEmail($form);
        $this->assertCount(5, $this->alerts());
        $this->assertSame([3, 3], array_column(array_slice($this->alerts(), -2), 'waiting'), 'Each counts what waits for its own address');
    }

    public function test_a_rehearsal_emails_the_owner_and_leaves_the_alert_address_alone(): void
    {
        $form = $this->alertedForm();
        $submission = $form->submissions()->create(['data' => ['m' => 'sample']]);
        $failure = new DeliveryFailure(['email' => 'client@rehearsal.example', 'kind' => DeliveryRefused::BOUNCED, 'error' => 'Rehearsal']);
        $failure->forceFill(['rehearsal' => true])->form()->associate($form);
        $failure->submission()->associate($submission);
        $failure->save();

        app(ReportDeliveryFailure::class)->handle($failure);

        $this->assertSame([], $this->alerts());
        Mail::assertQueued(DeliveryProblem::class, fn (DeliveryProblem $mail) => $mail->rehearsal);
    }

    public function test_a_form_without_an_alert_address_posts_nothing(): void
    {
        $form = Form::factory()->create();
        $this->failEmail($form, $this->recipient($form));
        $this->failEmail($form);

        Http::assertNothingSent();
        Mail::assertQueued(DeliveryProblem::class, 1);
    }

    public function test_slack_gets_a_readable_message_with_typed_text_escaped(): void
    {
        $form = $this->alertedForm(['name' => '<!channel> Quotes & <b>', 'alert_url' => 'https://hooks.slack.com/services/T0/B0/xyz']);
        $this->failEmail($form, $this->recipient($form, 'sales&co@example.net'));

        $sent = collect(Http::recorded())->sole()[0];
        $this->assertTrue($this->verifies($sent, 'whsec_test'), 'Slack ignores it, but the header is the same');
        $payload = json_decode($sent->body(), true);
        $this->assertSame(['text'], array_keys($payload));

        $text = $payload['text'];
        $this->assertStringContainsString('*FormHaven alert: &lt;!channel&gt; Quotes &amp; &lt;b&gt;*', $text);
        $this->assertStringNotContainsString('<!channel>', $text);
        $this->assertStringContainsString('A message did not reach sales&amp;co@example.net.', $text);
        $this->assertStringContainsString('*What to do:* ', $text);
        $this->assertStringContainsString('<'.route('forms.show', $form).'|Open the form in FormHaven>', $text);
    }

    public function test_a_failing_alert_address_is_recorded_on_the_form(): void
    {
        Http::fake(['down.example.com/*' => Http::response('nope', 500)]);
        $form = $this->alertedForm(['alert_url' => 'https://down.example.com/alert']);

        $this->assertFalse($form->deliverAlert('{}'));
        $form->refresh();
        $this->assertSame(500, $form->alert_last_status);
        $this->assertStringContainsString('answered HTTP 500', $form->alert_last_error);
        $this->assertNull($form->webhook_last_at, 'The webhook\'s own record is left alone');
    }

    // The setting itself

    public function test_rest_and_mcp_set_read_and_clear_the_alert_address(): void
    {
        $form = Form::factory()->create();
        $headers = $this->key($form->user);

        $response = $this->patchJson("/api/v1/forms/{$form->public_id}", ['alert_url' => 'https://hooks.example.com/alert'], $headers)
            ->assertOk()->assertJsonPath('data.alert_url', 'https://hooks.example.com/alert');
        $secret = $form->fresh()->webhook_secret;
        $this->assertStringStartsWith('whsec_', $secret, 'An alert address alone gets a signing secret');
        $response->assertJsonPath('webhook_signing_secret', $secret);

        $this->getJson("/api/v1/forms/{$form->public_id}", $headers)->assertJsonPath('data.alert_url', 'https://hooks.example.com/alert');
        $this->getJson('/api/v1/forms', $headers)->assertJsonPath('data.0.alert_url', 'https://hooks.example.com/alert');

        FormHavenServer::actingAs($form->user)->tool(UpdateFormTool::class, ['form_id' => $form->public_id, 'alert_url' => 'https://hooks.slack.com/services/T0/B0/xyz'])
            ->assertOk()->assertSee('hooks.slack.com');
        $this->assertSame('https://hooks.slack.com/services/T0/B0/xyz', $form->fresh()->alert_url);
        $this->assertSame($secret, $form->fresh()->webhook_secret, 'The secret stays when the address changes');

        FormHavenServer::actingAs($form->user)->tool(UpdateFormTool::class, ['form_id' => $form->public_id, 'alert_url' => ''])->assertOk();
        $this->assertNull($form->fresh()->alert_url);
    }

    public function test_a_bad_alert_address_is_refused_the_same_way_by_rest_mcp_and_the_dashboard(): void
    {
        config(['app.url' => 'https://forms.example.net']);
        $form = Form::factory()->create();
        $headers = $this->key($form->user);

        foreach ([
            'http://hooks.example.com/alert' => 'URL',
            'https://127.0.0.1/alert' => 'The alert address points to a private or local network. Use a public https:// URL.',
            'https://169.254.169.254/latest' => 'private or local',
            'https://forms.example.net/f/abc' => 'The alert address points to FormHaven\'s own server. Use the address of the service that should receive the alerts.',
            'https://unknown.example.com/alert' => 'The alert host unknown.example.com could not be found.',
        ] as $url => $reason) {
            $error = $this->patchJson("/api/v1/forms/{$form->public_id}", ['alert_url' => $url], $headers)
                ->assertUnprocessable()->json('errors.alert_url.0');
            $this->assertStringContainsString($reason, $error, $url);

            FormHavenServer::actingAs($form->user)->tool(UpdateFormTool::class, ['form_id' => $form->public_id, 'alert_url' => $url])->assertHasErrors();
        }

        $this->actingAs($form->user);
        Volt::test('forms.show', ['form' => $form])->set('alert_url', 'https://127.0.0.1/alert')->call('saveSettings')->assertHasErrors('alert_url');

        $this->assertNull($form->fresh()->alert_url);
    }

    public function test_the_dashboard_saves_the_alert_address_and_sends_a_test_in_the_real_shape(): void
    {
        $form = Form::factory()->create();
        $this->actingAs($form->user);

        Volt::test('forms.show', ['form' => $form])
            ->set('alert_url', 'https://hooks.example.com/alert')
            ->call('saveSettings')
            ->assertHasNoErrors()
            ->call('sendTestAlert')
            ->assertSee('Test alert delivered: the address answered HTTP 200.')
            ->assertSee('Alerts go to');

        $this->assertNotNull($form->fresh()->webhook_secret);
        [$test] = $this->alerts();
        $this->assertTrue($test['test']);

        // The same keys as a real quiet alert.
        $quiet = $this->quietForm(20, 12, 10 * 24);
        $this->artisan('alerts:quiet')->assertSuccessful();
        $real = collect($this->alerts())->last();
        $this->assertSame(array_keys($real), array_keys($test));
    }

    // Quiet forms

    public function test_a_quiet_form_alerts_once_per_spell_and_again_after_a_new_message(): void
    {
        $form = $this->quietForm(20, 12, 7 * 24 + 2, ['name' => 'Contact']);

        $this->artisan('alerts:quiet')->expectsOutputToContain('Queued 1 quiet emails and 1 alerts to alert addresses.')->assertSuccessful();

        [$alert] = $this->alerts();
        $this->assertSame('form.quiet', $alert['event']);
        $this->assertSame(7, $alert['days_quiet']);
        $this->assertSame('12 hours', $alert['usual_gap']);
        $this->assertSame($form->quietProblem(7), ['message' => $alert['message'], 'fix' => $alert['fix']]);
        Http::assertSent(fn (Request $request) => $this->verifies($request, 'whsec_test'));
        Mail::assertQueued(FormQuiet::class, fn (FormQuiet $mail) => $mail->hasTo($form->user->email) && $mail->days === 7 && $mail->usualGap === '12 hours');

        // Still quiet the next day and the day after: no second alert.
        foreach ([1, 2] as $day) {
            $this->travel(1)->days();
            $this->artisan('alerts:quiet')->assertSuccessful();
        }
        $this->assertCount(1, $this->alerts());
        Mail::assertQueued(FormQuiet::class, 1);

        // A real message ends the spell; the next quiet spell alerts again.
        app(ReceiveSubmission::class)->handle($form->fresh(), ['message' => 'A real question']);
        $this->assertNull($form->fresh()->quiet_alerted_at);
        $this->artisan('alerts:quiet');
        $this->assertCount(1, $this->alerts(), 'Not quiet right after a message');

        $this->travel(10)->days(); // past the new limit (about 9 days), inside the 14-day trial
        $this->artisan('alerts:quiet');
        $this->assertCount(2, $this->alerts());
        Mail::assertQueued(FormQuiet::class, 2);
    }

    public function test_spam_a_dashboard_test_and_a_rehearsal_do_not_end_the_spell(): void
    {
        $form = $this->quietForm(20, 12, 10 * 24);
        $this->artisan('alerts:quiet');
        $marked = $form->fresh()->quiet_alerted_at;
        $this->assertNotNull($marked);

        $this->post("/f/{$form->public_id}", ['message' => 'Buy pills', '_gotcha' => 'x']);
        app(ReceiveSubmission::class)->handle($form->fresh(), ['message' => 'Test'], ['dashboard_test' => true]);

        $this->assertEquals($marked, $form->fresh()->quiet_alerted_at);
        $this->assertSame(20, $form->fresh()->messages_total);
    }

    /** The limit is max(7 days, 4 times the usual gap); each rhythm is tried an hour either side of it. */
    public function test_the_alert_follows_the_quiet_limit_for_each_rhythm(): void
    {
        $cases = [
            // [gap hours, limit hours]
            'hourly' => [1, 7 * 24],
            'twice a day' => [12, 7 * 24],
            'every two days' => [48, 8 * 24],
            'every ten days' => [240, 40 * 24],
        ];

        foreach ($cases as $label => [$gap, $limit]) {
            $under = $this->quietForm(20, $gap, $limit - 1, ['name' => "{$label} under"]);
            $over = $this->quietForm(20, $gap, $limit + 1, ['name' => "{$label} over"]);

            $this->artisan('alerts:quiet')->assertSuccessful();

            $this->assertNull($under->fresh()->quiet_alerted_at, "{$label}: an hour inside the limit");
            $this->assertNotNull($over->fresh()->quiet_alerted_at, "{$label}: an hour past the limit");
        }

        $names = collect($this->alerts())->pluck('form.name')->sort()->values()->all();
        $this->assertSame(['every ten days over', 'every two days over', 'hourly over', 'twice a day over'], $names);
    }

    public function test_a_form_under_the_minimum_message_count_never_alerts(): void
    {
        $this->quietForm(Form::QUIET_MIN_MESSAGES - 1, 12, 90 * 24);
        $this->quietForm(20, 12, 90 * 24, ['last_message_at' => null]);

        $this->artisan('alerts:quiet')->expectsOutputToContain('Queued 0 quiet emails and 0 alerts')->assertSuccessful();

        Http::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_a_paused_form_and_an_unverified_owner(): void
    {
        $paused = $this->quietForm(20, 12, 30 * 24, ['user_id' => User::factory()->create(['trial_ends_at' => now()->subDay()])->id]);
        $unverified = $this->quietForm(20, 12, 30 * 24, ['user_id' => User::factory()->unverified()->create()->id]);
        $unverifiedNoUrl = $this->quietForm(20, 12, 30 * 24, ['user_id' => User::factory()->unverified()->create()->id, 'alert_url' => null]);

        $this->artisan('alerts:quiet')->assertSuccessful();

        $this->assertNull($paused->fresh()->quiet_alerted_at);
        $this->assertSame([$unverified->public_id], collect($this->alerts())->pluck('form.id')->all(), 'An unverified owner still has the alert address');
        Mail::assertNothingQueued();
        $this->assertNull($unverifiedNoUrl->fresh()->quiet_alerted_at, 'Nobody was told, so it stays open');
    }

    public function test_with_the_mail_budget_spent_the_alert_still_goes_and_an_emailonly_form_waits(): void
    {
        config(['mail.budget.summaries_per_day' => 0]);
        $withUrl = $this->quietForm(20, 12, 10 * 24);
        $emailOnly = $this->quietForm(20, 12, 10 * 24, ['alert_url' => null]);

        $this->artisan('alerts:quiet')->expectsOutputToContain('2 emails over the cap')->assertSuccessful();

        $this->assertSame([$withUrl->public_id], collect($this->alerts())->pluck('form.id')->all());
        Mail::assertNothingQueued();
        $this->assertNotNull($withUrl->fresh()->quiet_alerted_at);
        $this->assertNull($emailOnly->fresh()->quiet_alerted_at, 'Nobody heard, so the next run tries again');

        config(['mail.budget.summaries_per_day' => 80]);
        $this->travel(1)->days();
        $this->artisan('alerts:quiet')->assertSuccessful();
        Mail::assertQueued(FormQuiet::class, 1);
        Mail::assertQueued(FormQuiet::class, fn (FormQuiet $mail) => $mail->hasTo($emailOnly->user->email));
    }

    public function test_dry_run_sends_and_marks_nothing(): void
    {
        $form = $this->quietForm(20, 12, 10 * 24);

        $this->artisan('alerts:quiet', ['--dry-run' => true])->expectsOutputToContain('Would send 1 quiet emails and 1 alerts')->assertSuccessful();

        Http::assertNothingSent();
        Mail::assertNothingQueued();
        $this->assertNull($form->fresh()->quiet_alerted_at);
    }

    public function test_the_quiet_email_says_what_is_true_and_what_to_check(): void
    {
        $mail = new FormQuiet('Contact <b>', 'https://formhaven.test/forms/1', 'https://formhaven.test/f/abc123', 9, '12 hours');

        $html = html_entity_decode($mail->render());
        $this->assertStringContainsString('No messages for 9 days', $html);
        $this->assertStringContainsString('usually gets a message every 12 hours', $html);
        $this->assertStringContainsString('slow week', $html);
        $this->assertStringContainsString('The site is up', $html);
        $this->assertStringContainsString('https://formhaven.test/f/abc123', $html);
        $this->assertStringNotContainsString('broken', $html, 'It never claims the form is broken');
        $this->assertStringNotContainsString('<b>', $mail->render(), 'A form name is shown as typed, never as markup');
        $mail->assertHasSubject('No messages from Contact <b> for 9 days');
    }

    public function test_the_quiet_alert_runs_every_day(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('alerts:quiet')->assertSuccessful();
    }
}
