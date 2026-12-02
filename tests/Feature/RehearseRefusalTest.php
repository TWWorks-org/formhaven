<?php

namespace Tests\Feature;

use App\Actions\RehearseRefusal;
use App\Actions\RetryDeliveries;
use App\Jobs\DeliverWebhook;
use App\Jobs\SendMonitorHeartbeat;
use App\Mail\DeliveryProblem;
use App\Mail\DeliveryRefused;
use App\Mail\RecipientSummary;
use App\Mail\SubmissionReceived;
use App\Mail\WeeklyDigest;
use App\Mcp\Servers\FormHavenServer;
use App\Mcp\Tools\ListSubmissionsTool;
use App\Models\DeliveryFailure;
use App\Models\Form;
use App\Models\FormRecipient;
use App\Models\Submission;
use App\Models\User;
use App\Support\AdminStats;
use App\Support\BusinessReport;
use App\Support\MonthlyReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * The owner rehearses a refused message: a flagged sample, a refusal for a placeholder client
 * address, the real alert to the owner, Send again to the owner. The axis is what else is on the
 * form (nothing, a real failure, real messages) and who looks (owner, client, agent, operator):
 * the rehearsal must show to the owner and to nothing that counts or reports real activity.
 */
class RehearseRefusalTest extends TestCase
{
    use RefreshDatabase;

    private function useCloudflare(): void
    {
        config([
            'mail.default' => 'cloudflare',
            'mail.from.address' => 'hello@forms.example.test',
            'mail.from.name' => 'FormHaven',
            'services.cloudflare_email.account_id' => 'acc123',
            'services.cloudflare_email.token' => 'tok',
        ]);
        Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true, 'result' => []])]);
    }

    private function recipient(Form $form, string $email = 'client@example.net'): FormRecipient
    {
        $recipient = $form->recipients()->create(['email' => $email]);
        $recipient->forceFill(['confirmed_at' => now()])->save();

        return $recipient;
    }

    private function rehearse(Form $form): DeliveryFailure
    {
        return app(RehearseRefusal::class)->handle($form);
    }

    private function refusal(callable $run): ValidationException
    {
        try {
            $run();
        } catch (ValidationException $e) {
            return $e;
        }

        $this->fail('The rehearsal was not refused.');
    }

    public function test_a_rehearsal_saves_a_flagged_message_and_refusal_and_alerts_only_the_owner(): void
    {
        Mail::fake();
        $form = Form::factory()->create();

        $this->rehearse($form);

        $message = Submission::rehearsals()->sole();
        $this->assertSame($form->id, $message->form_id);
        $this->assertStringContainsString('rehearsal message you started', $message->data['message']);
        $this->assertStringContainsString('No visitor sent it', $message->data['message']);

        $failure = DeliveryFailure::rehearsals()->sole();
        $this->assertSame([RehearseRefusal::ADDRESS, DeliveryRefused::BOUNCED, $message->id], [$failure->email, $failure->kind, $failure->submission_id]);
        $this->assertStringEndsWith('.example', RehearseRefusal::ADDRESS, 'A reserved domain that can never receive mail');

        Mail::assertQueued(DeliveryProblem::class, fn (DeliveryProblem $mail) => $mail->hasTo($form->user->email)
            && $mail->rehearsal && $mail->email === RehearseRefusal::ADDRESS && $mail->waiting === 1 && ! $mail->confirmation);
        Mail::assertQueuedCount(1);
        Mail::assertNotQueued(SubmissionReceived::class);
        $this->assertEmpty(Mail::queued(DeliveryProblem::class, fn ($mail) => $mail->hasTo(RehearseRefusal::ADDRESS)), 'Nothing goes to the placeholder');
    }

    public function test_the_alert_says_rehearsal_in_its_subject_and_first_line_and_is_otherwise_the_real_alert(): void
    {
        $failure = (new DeliveryFailure(['kind' => DeliveryRefused::BOUNCED]));
        $real = new DeliveryProblem('Contact form', 'https://formhaven.test/forms/1', RehearseRefusal::ADDRESS, $failure->explain(), $failure->fix(), 1, false);
        $rehearsal = new DeliveryProblem('Contact form', 'https://formhaven.test/forms/1', RehearseRefusal::ADDRESS, $failure->explain(), $failure->fix(), 1, false, rehearsal: true);

        $rehearsal->assertHasSubject('Rehearsal: Messages from Contact form are not reaching '.RehearseRefusal::ADDRESS);
        $real->assertHasSubject('Messages from Contact form are not reaching '.RehearseRefusal::ADDRESS);

        $html = html_entity_decode($rehearsal->render());
        $first = strpos($html, 'You started this from your dashboard, so no inbox refused anything.');
        $this->assertNotFalse($first);
        $this->assertLessThan(strpos($html, 'Contact form'), $first, 'The rehearsal line comes before anything else in the body');
        $this->assertStringNotContainsString('Rehearsal', $real->render());

        // The rest is the real alert.
        foreach (['A message did not reach '.RehearseRefusal::ADDRESS, $failure->explain(), '1 message for this address is waiting there.', $failure->fix()] as $line) {
            $this->assertStringContainsString($line, $html);
        }

        $text = view('mail.delivery-problem-text', ['formName' => 'Contact form', 'formUrl' => 'https://formhaven.test/forms/1', 'email' => RehearseRefusal::ADDRESS, 'explain' => 'x', 'fix' => 'y', 'waiting' => 1, 'confirmation' => false, 'rehearsal' => true])->render();
        $this->assertStringStartsWith('Rehearsal. You started this from your dashboard', trim($text));

        // A rehearsal skips the once-a-day limit, so its footer must not claim it; the real alert keeps it.
        $realText = view('mail.delivery-problem-text', ['formName' => 'Contact form', 'formUrl' => 'https://formhaven.test/forms/1', 'email' => RehearseRefusal::ADDRESS, 'explain' => 'x', 'fix' => 'y', 'waiting' => 1, 'confirmation' => false, 'rehearsal' => false])->render();
        $footer = 'You started this rehearsal yourself, so it skips the one-alert-a-day limit that real alerts have.';
        foreach (['rehearsal html' => $html, 'rehearsal text' => $text] as $what => $body) {
            $this->assertStringNotContainsString('at most once a day', $body, $what);
            $this->assertStringContainsString($footer, $body, $what);
        }
        foreach (['real html' => html_entity_decode($real->render()), 'real text' => $realText] as $what => $body) {
            $this->assertStringContainsString('We send this at most once a day per address.', $body, $what);
            $this->assertStringNotContainsString($footer, $body, $what);
        }
    }

    public function test_send_again_sends_the_sample_to_the_owner_labelled_and_removes_the_rehearsal(): void
    {
        $this->useCloudflare();
        $form = Form::factory()->create();
        $this->rehearse($form);

        $result = app(RetryDeliveries::class)->handle($form);

        $this->assertSame(['queued' => 0, 'dropped' => 0, 'left' => 0, 'limit_reached' => null, 'rehearsal' => 'sent'], $result);
        $this->assertSame('Sent the rehearsal message to your own address. In real use, Send again delivers the message to the address that refused it, once that inbox works.', RetryDeliveries::summary($result));
        $this->assertSame(0, Submission::rehearsals()->count(), 'Removed once its email left');
        $this->assertSame(0, DeliveryFailure::rehearsals()->count());

        Http::assertSent(fn ($request) => $request['to'] === [$form->user->email] && str_starts_with($request['subject'], 'Rehearsal: New submission: ')
            && str_contains($request['html'], 'Rehearsal message.') && ! str_contains($request['html'], 'Block this sender'));
        Http::assertNotSent(fn ($request) => in_array(RehearseRefusal::ADDRESS, (array) $request['to'], true));
    }

    public function test_send_again_with_a_real_failure_and_a_rehearsal_handles_both(): void
    {
        Mail::fake();
        $form = Form::factory()->create();
        $client = $this->recipient($form);
        $real = $form->submissions()->create(['data' => ['name' => 'Anna', 'message' => 'Hoi']]);
        DeliveryFailure::record($form, $real, $client, $client->email, new DeliveryRefused('bounced', DeliveryRefused::BOUNCED));
        $this->rehearse($form);

        $result = app(RetryDeliveries::class)->handle($form);

        $this->assertSame(['queued' => 1, 'dropped' => 0, 'left' => 0, 'limit_reached' => null, 'rehearsal' => 'sent'], $result);
        $this->assertSame('Sent 1 message again. Sent the rehearsal message to your own address. In real use, Send again delivers the message to the address that refused it, once that inbox works.', RetryDeliveries::summary($result));
        Mail::assertQueued(SubmissionReceived::class, fn ($mail) => $mail->hasTo('client@example.net') && $mail->submission->is($real) && $mail->retryOf !== null);
        Mail::assertQueued(SubmissionReceived::class, fn ($mail) => $mail->hasTo($form->user->email) && $mail->submission->rehearsal && $mail->retryOf === null);
        $this->assertSame(0, DeliveryFailure::withoutGlobalScopes()->count());
    }

    public function test_send_again_at_the_daily_email_limit_leaves_the_rehearsal_waiting_and_says_so(): void
    {
        Mail::fake();
        $form = Form::factory()->create();
        $this->rehearse($form);
        config(['mail.budget.per_form_per_day' => 1]);

        $result = app(RetryDeliveries::class)->handle($form);

        $this->assertSame('waiting', $result['rehearsal']);
        $this->assertSame('This form reached its limit of 1 emails a day. Press Send again after 00:00 UTC, when the limit starts over. The rehearsal message waits.', RetryDeliveries::summary($result));
        $this->assertSame(1, DeliveryFailure::rehearsals()->count());
    }

    public function test_it_is_not_counted_billed_or_reported_in_the_monthly_report(): void
    {
        $this->useCloudflare();
        $form = Form::factory()->create();
        $before = MonthlyReport::recent($form)['this_month'];

        $this->rehearse($form);
        $open = MonthlyReport::recent($form)['this_month'];
        app(RetryDeliveries::class)->handle($form);
        $after = MonthlyReport::recent($form->fresh())['this_month'];

        $this->assertSame(0, $open['counts']['emails_waiting'], 'the report does not say the rehearsal waits');
        $this->assertSame($before['counts'], $open['counts'], 'monthly report while the rehearsal is open');
        $this->assertSame($before['counts'], $after['counts'], 'monthly report after Send again: nothing sent, sent again or refused');
        $this->assertSame($before['line'], $after['line']);
        $this->assertSame(0, $form->user->fresh()->submissionsThisMonth(), 'usage and billing');
    }

    public function test_it_leaves_the_quiet_numbers_health_and_status_alone(): void
    {
        Mail::fake();
        $form = Form::factory()->create();
        $this->rehearse($form);
        $form = $form->fresh();

        $this->assertSame(0, $form->messages_total, 'messages_total');
        $this->assertNull($form->last_message_at, 'last_message_at');
        $this->assertNull($form->quietDays(), 'quiet');
        $this->assertSame(['status' => 'ok', 'problems' => []], $form->health(), 'health');
        $this->assertSame('waiting', $form->dashboardStatus(null), 'the status badge still waits for a first real message');
        $this->assertSame(0, $form->submissions()->count(), 'the form\'s messages');
        $this->assertSame(0, $form->deliveryFailures()->count(), 'the form\'s failures');
    }

    public function test_no_webhook_and_no_monitor_report_go_out(): void
    {
        Mail::fake();
        Bus::fake([DeliverWebhook::class, SendMonitorHeartbeat::class]);
        $form = Form::factory()->create(['webhook_url' => 'https://hooks.example.com/in']);
        $form->forceFill(['monitor_key' => 'on'])->save();

        $this->rehearse($form);
        $mail = Mail::queued(DeliveryProblem::class)->first();
        app(RetryDeliveries::class)->handle($form);
        $sample = Mail::queued(SubmissionReceived::class)->first();
        $sample->send(app('mailer'));

        Bus::assertNotDispatched(DeliverWebhook::class);
        Bus::assertNotDispatched(SendMonitorHeartbeat::class);
        $this->assertNotNull($mail);
    }

    public function test_the_weekly_digest_and_the_clients_summary_and_page_leave_it_out(): void
    {
        Mail::fake();
        $form = Form::factory()->create(['recipients_can_view' => true]);
        $client = $this->recipient($form);
        $client->forceFill(['confirmed_at' => now()->subDays(10)])->save();
        $this->rehearse($form);

        $figures = (new WeeklyDigest($form->user))->figures();
        $this->assertSame(0, $figures['week'], 'weekly digest count');
        $this->assertSame([], $figures['problems'], 'weekly digest problems');

        $this->travel(7)->days();
        $this->artisan('digest:recipients')->assertSuccessful();
        Mail::assertNotQueued(RecipientSummary::class);

        $this->get($client->messagesUrl())->assertOk()->assertDontSee('Rehearsal message')->assertDontSee('rehearsal message you started');
    }

    public function test_rest_mcp_search_export_and_the_operator_pages_leave_it_out(): void
    {
        Mail::fake();
        $form = Form::factory()->create();
        $this->rehearse($form);
        $headers = ['Authorization' => 'Bearer '.$form->user->createToken('t')->plainTextToken];

        $this->getJson("/api/v1/forms/{$form->public_id}/submissions", $headers)->assertOk()->assertJsonPath('total', 0);
        $this->getJson("/api/v1/forms/{$form->public_id}", $headers)->assertOk()
            ->assertJsonPath('data.submissions', 0)->assertJsonPath('data.health.status', 'ok');
        $this->getJson('/api/v1/forms', $headers)->assertJsonPath('data.0.submissions', 0);
        FormHavenServer::actingAs($form->user)->tool(ListSubmissionsTool::class, ['form_id' => $form->public_id])
            ->assertOk()->assertDontSee('Rehearsal message');

        $this->actingAs($form->user);
        Volt::test('forms.show', ['form' => $form])->set('search', 'rehearsal')->assertSee('Nothing matches "rehearsal".');
        $this->get(route('forms.export', $form))->assertDontSee('Rehearsal message');

        $stats = app(AdminStats::class);
        $this->assertSame(0, $stats->accounts()->firstWhere('user.id', $form->user_id)->failures_28d, 'admin failures');
        $this->assertNull($stats->accounts()->firstWhere('user.id', $form->user_id)->last_message_at, 'admin last message');
        $this->assertCount(0, $stats->deliveryFailures(), 'admin failure list');
    }

    public function test_the_business_reports_first_message_timing_ignores_a_rehearsal(): void
    {
        Mail::fake();
        $signups = collect();
        foreach (range(1, 3) as $i) {
            $user = User::factory()->create(['created_at' => now()->subHours(10)]);
            $form = Form::factory()->for($user)->create();
            $form->submissions()->create(['data' => ['name' => 'Anna']]);
            $form->forceFill(['messages_total' => 1])->save();
            $signups[$user->id] = (object) ['created_at' => $user->created_at->toDateTimeString()];
        }
        $this->rehearse($form);

        $median = (new \ReflectionMethod(BusinessReport::class, 'medianHoursToFirstMessage'))
            ->invoke(app(BusinessReport::class), $signups->keys(), $signups);

        $this->assertNotNull($median, 'A rehearsal row made one account\'s stored count disagree with messages_total');
    }

    public function test_one_open_rehearsal_per_form(): void
    {
        Mail::fake();
        $form = Form::factory()->create();
        $this->rehearse($form);

        $e = $this->refusal(fn () => $this->rehearse($form));

        $this->assertSame(422, $e->status);
        $this->assertSame('A rehearsal is already open on this form. Press Send again or remove it first.', $e->validator->errors()->first('rehearsal'));
        $this->assertSame(1, Submission::rehearsals()->count());
    }

    public function test_two_a_day_per_form_and_five_per_account(): void
    {
        Mail::fake();
        $form = Form::factory()->create();
        $remove = fn (Form $f) => app(RehearseRefusal::class)->remove($f);

        foreach (range(1, RehearseRefusal::PER_FORM_PER_DAY) as $run) {
            $this->rehearse($form);
            $remove($form);
        }
        Mail::assertQueued(DeliveryProblem::class, RehearseRefusal::PER_FORM_PER_DAY);
        $e = $this->refusal(fn () => $this->rehearse($form));
        $this->assertSame(429, $e->status);
        $this->assertSame('You rehearsed 2 times on this form today. Try again in 24 hours.', $e->validator->errors()->first('rehearsal'));

        $others = Form::factory()->count(2)->for($form->user)->create();
        foreach ($others as $other) {
            $this->rehearse($other);
            $remove($other);
        }
        $this->rehearse($last = Form::factory()->for($form->user)->create());
        $remove($last);
        $e = $this->refusal(fn () => $this->rehearse(Form::factory()->for($form->user)->create()));
        $this->assertSame(429, $e->status);
        $this->assertSame('You rehearsed 5 times on your account today. Try again in 24 hours.', $e->validator->errors()->first('rehearsal'));

        $this->travel(25)->hours();
        $this->rehearse($form);
        $this->assertSame(1, Submission::rehearsals()->count(), 'a new day');
    }

    public function test_an_unverified_owner_gets_nothing_started_and_is_told_why(): void
    {
        Mail::fake();
        $form = Form::factory()->for(User::factory()->unverified())->create();

        $e = $this->refusal(fn () => $this->rehearse($form));

        $this->assertSame('Verify your email address first: the rehearsal sends its alert there.', $e->validator->errors()->first('rehearsal'));
        $this->assertSame(0, Submission::rehearsals()->count());
        Mail::assertNothingQueued();
    }

    public function test_a_spent_mail_budget_is_said_and_starts_nothing(): void
    {
        Mail::fake();
        config(['mail.budget.per_form_per_day' => 0]);
        $form = Form::factory()->create();

        $e = $this->refusal(fn () => $this->rehearse($form));

        $this->assertSame(429, $e->status);
        $this->assertSame('This form has sent its 0 emails for today, so the rehearsal alert cannot go out. Try again after 00:00 UTC.', $e->validator->errors()->first('rehearsal'));
        $this->assertSame(0, Submission::rehearsals()->count());
        Mail::assertNotQueued(DeliveryProblem::class);
    }

    public function test_it_works_on_a_trial_and_on_a_paid_account_and_not_on_a_paused_form(): void
    {
        Mail::fake();
        $trial = Form::factory()->create();
        $this->assertSame('trial', $trial->user->planKey());
        $this->rehearse($trial);

        config(['billing.per_form.price_monthly' => 'price_form_m']);
        $paid = Form::factory()->create();
        $paid->user->forceFill(['trial_ends_at' => now()->subDay()])->save();
        $paid->user->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_test', 'stripe_status' => 'active', 'stripe_price' => 'price_form_m', 'quantity' => 5]);
        $this->assertSame('paid', $paid->user->fresh()->planKey());
        $this->rehearse($paid->fresh());

        $ended = Form::factory()->create();
        $ended->user->forceFill(['trial_ends_at' => now()->subDay()])->save();
        $e = $this->refusal(fn () => $this->rehearse($ended->fresh()));
        $this->assertSame('This form is paused, so it sends no emails and a rehearsal cannot run.', $e->validator->errors()->first('rehearsal'));

        $this->assertSame(2, Submission::rehearsals()->count());
    }

    public function test_the_owner_can_remove_it_and_the_prune_removes_one_older_than_a_day(): void
    {
        Mail::fake();
        $removed = Form::factory()->create();
        $this->rehearse($removed);
        $this->assertTrue(app(RehearseRefusal::class)->remove($removed));
        $this->assertSame(0, Submission::rehearsals()->count());
        $this->assertSame(0, DeliveryFailure::rehearsals()->count(), 'the refusal goes with its message');

        $old = Form::factory()->create();
        $this->rehearse($old);
        $this->travel(RehearseRefusal::KEPT_HOURS + 1)->hours();
        $young = Form::factory()->create();
        $this->rehearse($young);
        // A real message far younger than its form's retention must stay.
        $real = $old->submissions()->create(['data' => ['name' => 'Anna']]);

        $this->artisan('submissions:prune')->expectsOutput('Deleted 1 old rehearsals.')->assertSuccessful();

        $this->assertSame([$young->id], Submission::rehearsals()->pluck('form_id')->all());
        $this->assertTrue($real->exists && Submission::whereKey($real->id)->exists());
    }

    public function test_rest_starts_it_and_answers_each_refusal_in_the_error_shape(): void
    {
        Mail::fake();
        $form = Form::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$form->user->createToken('t')->plainTextToken];
        $url = "/api/v1/forms/{$form->public_id}/deliveries/rehearsal";

        $this->postJson($url, [], $headers)->assertCreated()
            ->assertJsonPath('data.refused_address', RehearseRefusal::ADDRESS)
            ->assertJsonPath('data.alert_to', $form->user->email)
            ->assertJsonPath('next', RehearseRefusal::summary($form, api: true));
        $this->assertStringContainsString('deliveries/retry (Send again) sends it to '.$form->user->email, RehearseRefusal::summary($form, api: true));

        $this->postJson($url, [], $headers)->assertStatus(422)
            ->assertJsonPath('errors.rehearsal.0', 'A rehearsal is already open on this form. Press Send again or remove it first.');

        app(RehearseRefusal::class)->remove($form);
        $this->postJson($url, [], $headers)->assertCreated();
        app(RehearseRefusal::class)->remove($form);
        $this->postJson($url, [], $headers)->assertStatus(429)->assertJsonPath('errors.rehearsal.0', 'You rehearsed 2 times on this form today. Try again in 24 hours.');

        $budget = Form::factory()->for($form->user)->create();
        config(['mail.budget.per_form_per_day' => 0]);
        $this->postJson("/api/v1/forms/{$budget->public_id}/deliveries/rehearsal", [], $headers)->assertStatus(429)
            ->assertJsonPath('message', 'This form has sent its 0 emails for today, so the rehearsal alert cannot go out. Try again after 00:00 UTC.');

        // Each key below is another account: the guard must not keep the first one.
        $unverified = Form::factory()->for(User::factory()->unverified())->create();
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/forms/{$unverified->public_id}/deliveries/rehearsal", [], ['Authorization' => 'Bearer '.$unverified->user->createToken('t')->plainTextToken])
            ->assertStatus(422)->assertJsonPath('errors.rehearsal.0', 'Verify your email address first: the rehearsal sends its alert there.');

        $stranger = User::factory()->create();
        $this->app['auth']->forgetGuards();
        $this->postJson($url, [], ['Authorization' => 'Bearer '.$stranger->createToken('t')->plainTextToken])->assertNotFound();
    }

    public function test_the_dashboard_starts_it_shows_the_labelled_failure_and_send_again_clears_it(): void
    {
        $this->useCloudflare();
        $form = Form::factory()->create();
        $this->actingAs($form->user);
        $reportLine = MonthlyReport::recent($form)['this_month']['line'];

        $page = Volt::test('forms.show', ['form' => $form])
            ->assertSee('Rehearse a refused message')
            ->assertSee('We save a sample message as if a client\'s inbox refused it', false)
            ->assertDontSee('data-rehearsal-failure', false)
            ->call('rehearseRefusal')
            ->assertSee('Rehearsal started. The alert email a refused message gets is on its way to '.$form->user->email.'.')
            ->assertSee('data-rehearsal-failure', false)
            ->assertSee('1 message did not reach '.RehearseRefusal::ADDRESS)
            ->assertSee('You started this rehearsal, so no inbox refused anything.')
            ->assertSee('The rehearsal message is saved here until you press Send again.')
            ->assertSee('Waiting for first message')
            ->assertDontSee('Needs attention');

        $page->call('retryDeliveries')
            ->assertSee('Sent the rehearsal message to your own address.')
            ->assertDontSee('Rehearsal started.')
            ->assertDontSee('data-rehearsal-failure', false)
            ->assertSee('Start a rehearsal')
            ->assertSee($reportLine);

        $this->assertSame($reportLine, MonthlyReport::recent($form->fresh())['this_month']['line']);
    }

    public function test_the_dashboard_shows_a_rehearsal_next_to_a_real_failure_and_removes_it(): void
    {
        Mail::fake();
        $form = Form::factory()->create();
        $client = $this->recipient($form);
        DeliveryFailure::record($form, $form->submissions()->create(['data' => ['name' => 'Anna']]), $client, $client->email, new DeliveryRefused('bounced', DeliveryRefused::BOUNCED));
        $this->rehearse($form);
        $this->actingAs($form->user);

        Volt::test('forms.show', ['form' => $form])
            ->assertSee('2 things need a look')
            ->assertSee('1 message did not reach client@example.net')
            ->assertSee('1 message did not reach '.RehearseRefusal::ADDRESS)
            ->assertSee('The messages are saved below, so nothing is lost.')
            ->assertSee('Needs attention')
            ->call('removeRehearsal')
            ->assertSee('Rehearsal removed.')
            ->assertSee('One thing needs a look')
            ->assertDontSee(RehearseRefusal::ADDRESS);
    }
}
