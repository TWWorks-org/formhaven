<?php

namespace Tests\Feature;

use App\Jobs\SyncFormQuantity;
use App\Models\CancellationFeedback;
use App\Models\Form;
use App\Models\User;
use App\Support\CancellationFeedbackCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Laravel\Cashier\Events\WebhookHandled;
use Laravel\Cashier\Subscription;
use Livewire\Volt\Volt;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

class CancellationFeedbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cashier.secret' => 'sk_test_x',
            'billing.per_form.price_monthly' => 'price_form_m',
            'billing.per_form.price_yearly' => 'price_form_y',
            'billing.per_form.price_extra' => 'price_extra',
        ]);
        Bus::fake([SyncFormQuantity::class]);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function subscribe(User $user, string $price = 'price_form_m', string $status = 'active', ?string $endsAt = null, ?string $trialEndsAt = null, ?string $createdAt = null): Subscription
    {
        $created = $createdAt ? CarbonImmutable::parse($createdAt) : now()->subDays(12);
        $sub = $user->subscriptions()->forceCreate([
            'type' => 'default',
            'stripe_id' => 'sub_test_'.$user->id,
            'stripe_status' => $status,
            'stripe_price' => $price,
            'quantity' => $user->formUnits(),
            'trial_ends_at' => $trialEndsAt,
            'ends_at' => $endsAt,
            'created_at' => $created,
            'updated_at' => $created,
        ]);

        $sub->items()->create([
            'stripe_id' => 'si_test_'.$user->id,
            'stripe_product' => 'prod_x',
            'stripe_price' => $price,
            'quantity' => $user->formUnits(),
        ]);

        return $sub->fresh('items');
    }

    /**
     * Fake Stripe's HTTP client so Cashier's cancel(), resume(), and updateStripeSubscription()
     * run end-to-end without network calls, while recording every request sent to Stripe.
     */
    private function fakeStripeClient(bool $failUpdates = false): \ArrayObject
    {
        $requests = new \ArrayObject;
        $periodEnd = now()->addDays(18)->getTimestamp();

        $http = new class($requests, $periodEnd, $failUpdates) implements ClientInterface
        {
            public function __construct(
                private \ArrayObject $requests,
                private int $periodEnd,
                private bool $failUpdates,
            ) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $path = (string) parse_url($absUrl, PHP_URL_PATH);
                $this->requests->append(['method' => strtoupper($method), 'path' => $path, 'params' => $params]);

                if (str_starts_with($path, '/v1/subscription_items/')) {
                    return [json_encode([
                        'object' => 'subscription_item',
                        'id' => basename($path),
                        'current_period_end' => $this->periodEnd,
                    ]), 200, []];
                }

                if ($this->failUpdates && str_starts_with($path, '/v1/subscriptions/') && strtoupper($method) === 'POST') {
                    return [json_encode(['error' => ['message' => 'Stripe temporarily unavailable', 'type' => 'api_error']]), 500, []];
                }

                if (str_starts_with($path, '/v1/subscriptions/')) {
                    return [json_encode([
                        'object' => 'subscription',
                        'id' => basename($path),
                        'status' => 'active',
                        'cancel_at_period_end' => (bool) ($params['cancel_at_period_end'] ?? false),
                    ]), 200, []];
                }

                return [json_encode(['object' => 'list', 'data' => []]), 200, []];
            }
        };

        ApiRequestor::setHttpClient($http);

        return $requests;
    }

    public function test_in_app_one_click_cancel_reveals_two_step_feedback_card_and_resume_works(): void
    {
        $requests = $this->fakeStripeClient();
        $user = User::factory()->create(['trial_ends_at' => now()->subDay()]);
        Form::factory()->count(2)->for($user)->create();
        $sub = $this->subscribe($user);

        $this->actingAs($user)->get(route('billing'))
            ->assertOk()
            ->assertSeeText('Card & invoices')
            ->assertSeeText('Cancel subscription')
            ->assertDontSeeText('Card, invoices or cancel')
            ->assertDontSeeText('Resume subscription');

        $component = Volt::test('billing')
            ->call('cancelSubscription')
            ->assertSet('showFeedbackCard', true)
            ->assertSet('feedbackStep', 1)
            ->assertSeeText('Subscription canceled')
            ->assertSeeText('Missing a feature I need')
            ->assertSeeText('Too expensive')
            ->assertSeeText('Not using it enough')
            ->assertSeeText('Hard to set up or connect forms')
            ->assertSeeText('Switched to another form backend')
            ->assertSeeText('Finished my client project')
            ->assertSeeText('Resume subscription')
            ->assertDontSeeText('Cancel subscription');

        $sub->refresh();
        $this->assertTrue($sub->onGracePeriod());
        $this->assertNotNull($sub->ends_at);

        // First Stripe call: POST /v1/subscriptions/{id} with cancel_at_period_end = true.
        $cancelReq = collect($requests)->first(fn ($r) => $r['method'] === 'POST' && $r['path'] === '/v1/subscriptions/'.$sub->stripe_id);
        $this->assertNotNull($cancelReq);
        $this->assertTrue((bool) ($cancelReq['params']['cancel_at_period_end'] ?? false));

        // Resume clears grace period and closes the feedback card.
        $component->call('resumeSubscription')
            ->assertSet('showFeedbackCard', false)
            ->assertSeeText('Cancel subscription')
            ->assertDontSeeText('Resume subscription');

        $sub->refresh();
        $this->assertFalse($sub->onGracePeriod());
        $this->assertNull($sub->ends_at);
    }

    public function test_step_one_saves_reason_and_metadata_immediately_and_syncs_to_stripe(): void
    {
        $requests = $this->fakeStripeClient();
        $user = User::factory()->create(['trial_ends_at' => now()->subDay()]);
        Form::factory()->count(3)->for($user)->create();
        $sub = $this->subscribe($user, 'price_form_y', createdAt: now()->subDays(20)->toDateTimeString());

        $this->actingAs($user);

        $component = Volt::test('billing')
            ->call('cancelSubscription')
            ->call('selectReason', 'too_expensive')
            ->assertHasNoErrors()
            ->assertSet('feedbackStep', 2)
            ->assertSet('selectedReason', 'too_expensive')
            ->assertSeeText('What price or plan would have felt fair?')
            ->assertSeeText('We read every response. Be specific: it shapes what we fix next.')
            ->assertSeeText('0 / 40 minimum');

        $row = CancellationFeedback::where('user_id', $user->id)->first();
        $this->assertNotNull($row);
        $this->assertSame($sub->stripe_id, $row->stripe_subscription_id);
        $this->assertSame('too_expensive', $row->reason_code);
        $this->assertNull($row->comment);
        $this->assertSame('yearly', $row->plan);
        $this->assertFalse($row->was_trial);
        $this->assertSame(20, $row->tenure_days);
        $this->assertSame(3, $row->activation_count);
        $this->assertSame('in_app', $row->source);

        $stripeSync = collect($requests)->last(fn ($r) => $r['method'] === 'POST' && $r['path'] === '/v1/subscriptions/'.$sub->stripe_id);
        $this->assertSame('too_expensive', $stripeSync['params']['cancellation_details']['feedback'] ?? null);

        // Going back to Step 1 and picking a different chip updates the same row rather than creating a duplicate.
        $component->call('backToReasons')
            ->assertSet('feedbackStep', 1)
            ->call('selectReason', 'hard_to_use')
            ->assertSet('feedbackStep', 2)
            ->assertSeeText('Where did you get stuck?');

        $this->assertSame(1, CancellationFeedback::where('user_id', $user->id)->count());
        $this->assertSame('hard_to_use', $row->fresh()->reason_code);

        $stripeSync2 = collect($requests)->last(fn ($r) => $r['method'] === 'POST' && $r['path'] === '/v1/subscriptions/'.$sub->stripe_id);
        $this->assertSame('too_complex', $stripeSync2['params']['cancellation_details']['feedback'] ?? null);
    }

    public function test_step_one_rejects_invalid_reason_code(): void
    {
        $this->fakeStripeClient();
        $user = User::factory()->create(['trial_ends_at' => now()->subDay()]);
        $this->subscribe($user, endsAt: now()->addDays(10)->toDateTimeString());

        $this->actingAs($user);

        Volt::test('billing')
            ->call('selectReason', 'not_a_real_reason')
            ->assertHasErrors('reason');

        $this->assertSame(0, CancellationFeedback::count());
    }

    public function test_step_two_validates_minimum_length_updates_same_row_and_fails_soft_on_stripe_error(): void
    {
        $this->fakeStripeClient();
        $user = User::factory()->create(['trial_ends_at' => now()->subDay()]);
        Form::factory()->count(1)->for($user)->create();
        $sub = $this->subscribe($user);

        $this->actingAs($user);

        $component = Volt::test('billing')
            ->call('cancelSubscription')
            ->call('selectReason', 'missing_feature');

        $row = CancellationFeedback::where('user_id', $user->id)->firstOrFail();

        // Whitespace-only padding >= 40 chars must be rejected.
        $component->set('comment', str_repeat(' ', 50))
            ->call('submitFeedback')
            ->assertHasErrors('comment');
        $this->assertNull($row->fresh()->comment);

        // 39 chars padded with whitespace must be rejected.
        $component->set('comment', '   '.str_repeat('a', 39).'   ')
            ->call('submitFeedback')
            ->assertHasErrors('comment');
        $this->assertNull($row->fresh()->comment);

        // Now simulate Stripe failing on Step 2 update: DB row must still save cleanly (fail-soft).
        $requests = $this->fakeStripeClient(failUpdates: true);
        $validComment = 'We need native HubSpot field mapping and multi-step form support.';

        $component->set('comment', '  '.$validComment.'  ')
            ->call('submitFeedback')
            ->assertHasNoErrors()
            ->assertSet('feedbackSubmitted', true)
            ->assertSet('showFeedbackCard', false)
            ->assertSeeText('Thanks for the feedback');

        $this->assertSame(1, CancellationFeedback::where('user_id', $user->id)->count());
        $this->assertSame($validComment, $row->fresh()->comment);
        $this->assertGreaterThanOrEqual(1, count($requests));
    }

    public function test_step_one_fails_soft_when_stripe_feedback_sync_throws(): void
    {
        $user = User::factory()->create(['trial_ends_at' => now()->subDay()]);
        $this->subscribe($user, endsAt: now()->addDays(10)->toDateTimeString());
        $this->fakeStripeClient(failUpdates: true);

        $this->actingAs($user);

        Volt::test('billing')
            ->call('selectReason', 'finished')
            ->assertHasNoErrors()
            ->assertSet('feedbackStep', 2);

        $this->assertDatabaseHas('cancellation_feedback', [
            'user_id' => $user->id,
            'reason_code' => 'finished',
            'source' => 'in_app',
        ]);
    }

    public function test_step_two_and_step_one_enforce_ownership(): void
    {
        $this->fakeStripeClient();

        $owner = User::factory()->create(['trial_ends_at' => now()->subDay()]);
        $this->subscribe($owner, endsAt: now()->addDays(10)->toDateTimeString());
        $ownersFeedback = CancellationFeedback::create([
            'user_id' => $owner->id,
            'stripe_subscription_id' => 'sub_test_'.$owner->id,
            'reason_code' => 'too_expensive',
            'plan' => 'monthly',
            'was_trial' => false,
            'tenure_days' => 5,
            'activation_count' => 1,
            'source' => 'in_app',
            'canceled_at' => now(),
        ]);

        $attacker = User::factory()->create(['trial_ends_at' => now()->subDay()]);
        $this->subscribe($attacker, endsAt: now()->addDays(10)->toDateTimeString());

        $this->actingAs($attacker);

        Volt::test('billing')
            ->set('feedbackId', $ownersFeedback->id)
            ->set('comment', 'Trying to overwrite another user feedback entry with forty plus chars.')
            ->call('submitFeedback')
            ->assertForbidden();

        Volt::test('billing')
            ->set('feedbackId', $ownersFeedback->id)
            ->call('selectReason', 'finished')
            ->assertForbidden();

        $this->assertSame('too_expensive', $ownersFeedback->fresh()->reason_code);
        $this->assertNull($ownersFeedback->fresh()->comment);
    }

    public function test_skip_dismisses_feedback_card_without_saving(): void
    {
        $this->fakeStripeClient();
        $user = User::factory()->create(['trial_ends_at' => now()->subDay()]);
        $this->subscribe($user);

        $this->actingAs($user);

        Volt::test('billing')
            ->call('cancelSubscription')
            ->assertSet('showFeedbackCard', true)
            ->call('dismissFeedback')
            ->assertSet('showFeedbackCard', false)
            ->assertDontSeeText('Optional: what made you cancel?');

        $this->assertSame(0, CancellationFeedback::count());
    }

    public function test_stripe_portal_webhook_records_fallback_and_never_overwrites_in_app_feedback(): void
    {
        $user = User::factory()->create([
            'stripe_id' => 'cus_portal_1',
            'trial_ends_at' => now()->subDay(),
        ]);
        Form::factory()->count(4)->for($user)->create();
        $sub = $this->subscribe($user, 'price_form_m', createdAt: now()->subDays(15)->toDateTimeString());
        $canceledAt = CarbonImmutable::parse('2026-11-28 12:00:00', 'UTC');

        // 1. Non-cancellation_requested reason or empty feedback/comment is ignored.
        WebhookHandled::dispatch([
            'type' => 'customer.subscription.updated',
            'data' => [
                'object' => [
                    'id' => $sub->stripe_id,
                    'customer' => 'cus_portal_1',
                    'cancellation_details' => [
                        'reason' => 'payment_failed',
                        'feedback' => 'too_expensive',
                        'comment' => 'Ignored',
                    ],
                ],
            ],
        ]);
        WebhookHandled::dispatch([
            'type' => 'customer.subscription.updated',
            'data' => [
                'object' => [
                    'id' => $sub->stripe_id,
                    'customer' => 'cus_portal_1',
                    'cancellation_details' => [
                        'reason' => 'cancellation_requested',
                        'feedback' => null,
                        'comment' => '   ',
                    ],
                ],
            ],
        ]);
        $this->assertSame(0, CancellationFeedback::count());

        // 2. Valid Stripe Portal cancellation records stripe_portal row.
        WebhookHandled::dispatch([
            'type' => 'customer.subscription.updated',
            'data' => [
                'object' => [
                    'id' => $sub->stripe_id,
                    'customer' => 'cus_portal_1',
                    'status' => 'active',
                    'canceled_at' => $canceledAt->getTimestamp(),
                    'items' => ['data' => [['price' => ['id' => 'price_form_m']]]],
                    'cancellation_details' => [
                        'reason' => 'cancellation_requested',
                        'feedback' => 'switched_service',
                        'comment' => 'Switched via Stripe portal.',
                    ],
                ],
            ],
        ]);

        $this->assertSame(1, CancellationFeedback::count());
        $portalRow = CancellationFeedback::first();
        $this->assertSame($user->id, $portalRow->user_id);
        $this->assertSame('switched', $portalRow->reason_code);
        $this->assertSame('Switched via Stripe portal.', $portalRow->comment);
        $this->assertSame('monthly', $portalRow->plan);
        $this->assertFalse($portalRow->was_trial);
        $this->assertSame(4, $portalRow->activation_count);
        $this->assertSame('stripe_portal', $portalRow->source);
        $this->assertSame($canceledAt->getTimestamp(), $portalRow->canceled_at->getTimestamp());

        // 3. Subsequent subscription.deleted webhook updates the stripe_portal row without duplicating.
        WebhookHandled::dispatch([
            'type' => 'customer.subscription.deleted',
            'data' => [
                'object' => [
                    'id' => $sub->stripe_id,
                    'customer' => 'cus_portal_1',
                    'status' => 'canceled',
                    'canceled_at' => $canceledAt->getTimestamp(),
                    'cancellation_details' => [
                        'reason' => 'cancellation_requested',
                        'feedback' => 'switched_service',
                        'comment' => 'Switched via Stripe portal.',
                    ],
                ],
            ],
        ]);
        $this->assertSame(1, CancellationFeedback::count());

        // 4. When an in_app row already exists for a subscription, Stripe webhook never overwrites or duplicates it.
        $inAppUser = User::factory()->create(['stripe_id' => 'cus_inapp_1']);
        $inAppSub = $this->subscribe($inAppUser);
        CancellationFeedback::create([
            'user_id' => $inAppUser->id,
            'stripe_subscription_id' => $inAppSub->stripe_id,
            'reason_code' => 'missing_feature',
            'comment' => 'In-app detailed feedback that must stay intact.',
            'plan' => 'monthly',
            'was_trial' => false,
            'tenure_days' => 12,
            'activation_count' => 2,
            'source' => 'in_app',
            'canceled_at' => now(),
        ]);

        WebhookHandled::dispatch([
            'type' => 'customer.subscription.updated',
            'data' => [
                'object' => [
                    'id' => $inAppSub->stripe_id,
                    'customer' => 'cus_inapp_1',
                    'cancellation_details' => [
                        'reason' => 'cancellation_requested',
                        'feedback' => 'other',
                        'comment' => 'Portal echo',
                    ],
                ],
            ],
        ]);

        $inAppRows = CancellationFeedback::where('stripe_subscription_id', $inAppSub->stripe_id)->get();
        $this->assertCount(1, $inAppRows);
        $this->assertSame('in_app', $inAppRows->first()->source);
        $this->assertSame('missing_feature', $inAppRows->first()->reason_code);
        $this->assertSame('In-app detailed feedback that must stay intact.', $inAppRows->first()->comment);
    }

    public function test_catalog_reasons_cover_all_six_formhaven_codes(): void
    {
        $this->assertSame(
            ['missing_feature', 'too_expensive', 'not_using', 'hard_to_use', 'switched', 'finished'],
            CancellationFeedbackCatalog::codes(),
        );
    }
}
