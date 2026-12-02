<?php

namespace Tests\Feature;

use App\Jobs\SyncFormQuantity;
use App\Models\Form;
use App\Models\FormClaim;
use App\Models\MonthlyUsage;
use App\Models\User;
use App\Support\StripePayments;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

/** The operator's internal business report: hidden without its token, read-only, counts and amounts only. */
class InternalReportTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-report-token-0123456789abcdef';

    private const URL = '/api/internal/hq-report/business';

    /** @var list<list<string>> the customer lists the fake Stripe was asked about */
    private array $askedFor = [];

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-25 12:00:00');
        Carbon::setTestNow('2026-11-25 12:00:00');

        config([
            'services.internal_report.token' => self::TOKEN,
            'billing.per_form.price_monthly' => 'price_form_m',
            'billing.per_form.price_yearly' => 'price_form_y',
            'billing.owner_emails' => ['owner@example.com'],
        ]);
        Bus::fake([SyncFormQuantity::class]);
    }

    private function ms(string $at): int
    {
        return (int) CarbonImmutable::parse($at, 'UTC')->getTimestampMs();
    }

    private function report(array $query = [], ?string $token = self::TOKEN)
    {
        return $this->withHeaders($token === null ? [] : ['Authorization' => 'Bearer '.$token])
            ->getJson(self::URL.($query ? '?'.http_build_query($query) : ''));
    }

    /** Stripe as a fixed list of charges and refunds, so no request leaves the test. */
    private function fakeStripe(array $payments, array $refunds = []): void
    {
        $test = $this;
        $this->app->instance(StripePayments::class, new class($test, $payments, $refunds) extends StripePayments
        {
            public function __construct(private $test, private array $payments, private array $refunds) {}

            public function read(array $customers): ?array
            {
                $this->test->recordAsked($customers);
                $mine = fn ($row) => in_array($row['customer'], $customers, true);

                return ['payments' => array_values(array_filter($this->payments, $mine)), 'refunds' => array_values(array_filter($this->refunds, $mine))];
            }
        });
    }

    public function recordAsked(array $customers): void
    {
        $this->askedFor[] = $customers;
    }

    private function user(string $signedUp, array $attributes = []): User
    {
        return User::factory()->create(['created_at' => $signedUp] + $attributes);
    }

    private function subscribe(User $user, string $at, string $price = 'price_form_m', int $quantity = 5, string $status = 'active', ?string $endsAt = null): void
    {
        $user->subscriptions()->forceCreate([
            'type' => 'default',
            'stripe_id' => 'sub_'.$user->id.'_'.str_replace([' ', ':', '-'], '', $at),
            'stripe_status' => $status,
            'stripe_price' => $price,
            'quantity' => $quantity,
            'ends_at' => $endsAt,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    private function message(Form $form, string $at, string $agent = 'Mozilla/5.0', bool $spam = false): void
    {
        $form->submissions()->forceCreate(['data' => [], 'spam' => $spam, 'user_agent' => $agent, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function payment(string $customer, int $cents, string $at, string $currency = 'eur'): array
    {
        return ['customer' => $customer, 'cents' => $cents, 'currency' => $currency, 'at' => CarbonImmutable::parse($at, 'UTC')->getTimestamp()];
    }

    public function test_without_a_configured_token_it_answers_like_an_unknown_api_path(): void
    {
        config(['services.internal_report.token' => null]);
        $unknown = $this->getJson('/api/no-such-path')->assertNotFound()->json();

        $this->report()->assertNotFound()->assertExactJson($unknown);
        $this->report(token: null)->assertNotFound()->assertExactJson($unknown);
    }

    public function test_a_missing_or_wrong_token_answers_like_an_unknown_api_path(): void
    {
        $unknown = $this->getJson('/api/no-such-path')->json();

        $this->report(token: null)->assertNotFound()->assertExactJson($unknown);
        $this->report(token: 'wrong')->assertNotFound()->assertExactJson($unknown);
        $this->report(token: self::TOKEN.'x')->assertNotFound()->assertExactJson($unknown);
    }

    public function test_a_bad_range_is_refused_with_json(): void
    {
        $now = $this->ms('2026-11-25 12:00:00');

        $this->report(['start' => $now, 'end' => $now])->assertStatus(422)->assertJsonPath('code', 'INVALID_RANGE');
        $this->report(['start' => $now, 'end' => $now - 1])->assertStatus(422);
        $this->report(['start' => $now - 401 * 86_400_000, 'end' => $now])->assertStatus(422)->assertJsonPath('message', 'The range may be at most 400 days.');
        $this->report(['start' => 'yesterday'])->assertStatus(422);
        $this->report(['start' => $now - 400 * 86_400_000, 'end' => $now])->assertOk();
    }

    public function test_a_good_token_on_an_empty_database_returns_the_full_shape_with_zeros(): void
    {
        $response = $this->report()->assertOk();

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response
            ->assertJsonPath('version', 1)
            ->assertJsonPath('site', 'fh')
            ->assertJsonPath('currency', 'EUR')
            ->assertJsonPath('generatedAt', $this->ms('2026-11-25 12:00:00'))
            ->assertJsonPath('range.end', $this->ms('2026-11-25 12:00:00'))
            ->assertJsonPath('range.start', $this->ms('2026-10-26 12:00:00'))
            ->assertJsonPath('money.revenue', 0)
            ->assertJsonPath('money.revenuePrev', 0)
            ->assertJsonPath('money.mrr', 0)
            ->assertJsonPath('money.payingCustomers', 0)
            ->assertJsonPath('money.newPaying', 0)
            ->assertJsonPath('money.churned', 0)
            ->assertJsonPath('money.source', 'stripe, database')
            ->assertJsonPath('steps', [
                ['key' => 'signup', 'label' => 'Signed up', 'count' => 0],
                ['key' => 'verified', 'label' => 'Confirmed their email', 'count' => 0],
                ['key' => 'form', 'label' => 'Made or activated a form', 'count' => 0],
                ['key' => 'activated', 'label' => 'Got a first real message', 'count' => 0],
                ['key' => 'paid', 'label' => 'Paid', 'count' => 0],
            ])
            ->assertJsonPath('activation', ['label' => 'Got a first real message', 'medianHours' => null])
            ->assertJsonPath('paidCohorts', [])
            ->assertJsonPath('revenuePerCustomer', null)
            ->assertJsonPath('acquisition', null)
            ->assertJsonPath('cancelReasons', []);

        $this->assertIsArray($response->json('notes'));
        $this->assertSame([], $this->askedFor, 'no customers, so Stripe is not asked');
    }

    public function test_seeded_accounts_fill_every_step_cohort_and_amount(): void
    {
        $range = ['start' => $this->ms('2026-11-01 00:00:00'), 'end' => $this->ms('2026-11-25 00:00:00')];

        // The owner's own account: in range, paying, with messages. It must count nowhere.
        $owner = $this->user('2026-11-02 08:00:00', ['email' => 'owner@example.com', 'stripe_id' => 'cus_owner']);
        $ownerForm = Form::factory()->for($owner)->create(['messages_total' => 1]);
        $this->message($ownerForm, '2026-11-02 09:00:00');
        $this->subscribe($owner, '2026-11-03 08:00:00');

        // Signed up only (address never confirmed).
        $this->user('2026-11-02 10:00:00', ['email_verified_at' => null]);
        // Confirmed, no form.
        $this->user('2026-11-03 10:00:00');
        // Confirmed, checkout never completed: incomplete is not paid.
        $this->subscribe($this->user('2026-11-03 11:00:00', ['stripe_id' => 'cus_incomplete']), '2026-11-04 10:00:00', status: 'incomplete');
        // A form, but only the dashboard test button and spam: not a first real use.
        $quiet = Form::factory()->for($this->user('2026-11-04 10:00:00'))->create();
        $this->message($quiet, '2026-11-04 11:00:00', 'FormHaven dashboard test');
        $this->message($quiet, '2026-11-04 12:00:00', spam: true);

        // A form an agent reserved and the owner activated; first message 5 hours after signup.
        $agentUser = $this->user('2026-11-05 00:00:00');
        $agentForm = Form::factory()->for($agentUser)->create(['public_id' => 'agentstarted0001', 'messages_total' => 1]);
        FormClaim::forceCreate(['public_id' => 'agentstarted0001', 'name' => 'Contact', 'claim_token_hash' => str_repeat('a', 64), 'setup_key_hash' => str_repeat('b', 64), 'user_id' => $agentUser->id, 'claimed_at' => '2026-11-05 01:00:00']);
        $this->message($agentForm, '2026-11-05 05:00:00');
        MonthlyUsage::create(['user_id' => $agentUser->id, 'month' => '2026-11', 'submissions' => 1]);

        // Monthly plan from 11-10, first message 10 hours after signup.
        $monthly = $this->user('2026-11-06 00:00:00', ['stripe_id' => 'cus_monthly']);
        $form = Form::factory()->for($monthly)->create(['messages_total' => 2]);
        $this->message($form, '2026-11-06 10:00:00');
        $this->message($form, '2026-11-07 10:00:00');
        $this->subscribe($monthly, '2026-11-10 09:00:00', quantity: 5);

        // Yearly plan of 12 forms from 11-12, first message 20 hours after signup.
        $yearly = $this->user('2026-11-07 00:00:00', ['stripe_id' => 'cus_yearly']);
        $form = Form::factory()->for($yearly)->create(['messages_total' => 1]);
        $this->message($form, '2026-11-07 20:00:00');
        $this->subscribe($yearly, '2026-11-12 09:00:00', 'price_form_y', 12);

        // Paid on 11-05, cancelled, ended 11-20, refunded 11-21. Its first message was pruned: 3 counted, 1 stored.
        $cancelled = $this->user('2026-11-01 06:00:00', ['stripe_id' => 'cus_cancelled']);
        $form = Form::factory()->for($cancelled)->create(['messages_total' => 3]);
        $this->message($form, '2026-11-15 10:00:00');
        MonthlyUsage::create(['user_id' => $cancelled->id, 'month' => '2026-11', 'submissions' => 3]);
        $this->subscribe($cancelled, '2026-11-05 09:00:00', status: 'canceled', endsAt: '2026-11-20 09:00:00');

        // Older accounts for the cohorts: one paying since July, one that ended in August.
        $july = $this->user('2026-07-01 00:00:00', ['stripe_id' => 'cus_july']);
        $this->subscribe($july, '2026-07-10 09:00:00');
        $august = $this->user('2026-08-01 00:00:00', ['stripe_id' => 'cus_august']);
        $this->subscribe($august, '2026-08-03 09:00:00', status: 'canceled', endsAt: '2026-08-20 09:00:00');

        $this->fakeStripe([
            $this->payment('cus_monthly', 500, '2026-11-10 09:00:00'),
            $this->payment('cus_monthly', 700, '2026-11-11 09:00:00', 'usd'),
            $this->payment('cus_yearly', 11000, '2026-11-12 09:00:00'),
            $this->payment('cus_cancelled', 500, '2026-11-05 09:00:00'),
            ...array_map(fn ($m) => $this->payment('cus_july', 500, "2026-{$m}-10 09:00:00"), ['07', '08', '09', '10', '11']),
            $this->payment('cus_august', 500, '2026-08-03 09:00:00'),
            $this->payment('cus_owner', 9900, '2026-11-03 08:00:00'),
        ], [
            $this->payment('cus_cancelled', 500, '2026-11-21 09:00:00'),
        ]);

        $response = $this->report($range)->assertOk();

        $response->assertJsonPath('steps', [
            ['key' => 'signup', 'label' => 'Signed up', 'count' => 8],
            ['key' => 'verified', 'label' => 'Confirmed their email', 'count' => 7],
            ['key' => 'form', 'label' => 'Made or activated a form', 'count' => 5],
            ['key' => 'activated', 'label' => 'Got a first real message', 'count' => 4],
            ['key' => 'paid', 'label' => 'Paid', 'count' => 3],
        ]);
        // 5, 10 and 20 hours known; the cancelled account's first message is gone, so it is left out.
        $response->assertJsonPath('activation.medianHours', 10);

        $response
            ->assertJsonPath('money.payingCustomers', 3)
            // EUR 5 monthly + EUR 110 a year / 12 + EUR 5 monthly.
            ->assertJsonPath('money.mrr', 19.17)
            ->assertJsonPath('money.newPaying', 3)
            ->assertJsonPath('money.churned', 1)
            // In range: 5 + 110 + 5 + 5 (July account's November charge) - 5 refunded. The USD charge is left out.
            ->assertJsonPath('money.revenue', 120)
            // 2026-10-08 to 2026-11-01: the July account's October charge.
            ->assertJsonPath('money.revenuePrev', 5)
            // All time 150 - 5 refunded, over the 5 accounts that ever paid.
            ->assertJsonPath('revenuePerCustomer', 29);

        $response->assertJsonPath('paidCohorts', [
            ['month' => '2026-11', 'started' => 3, 'activeAfter30d' => null, 'activeAfter90d' => null],
            ['month' => '2026-08', 'started' => 1, 'activeAfter30d' => 0, 'activeAfter90d' => 0],
            ['month' => '2026-07', 'started' => 1, 'activeAfter30d' => 1, 'activeAfter90d' => 1],
        ]);

        $this->assertNotContains('cus_owner', $this->askedFor[0]);
        // Only customers with a subscription row (any state) are asked about.
        $this->assertEqualsCanonicalizing(['cus_incomplete', 'cus_monthly', 'cus_yearly', 'cus_cancelled', 'cus_july', 'cus_august'], $this->askedFor[0]);
        $notes = implode("\n", $response->json('notes'));
        $this->assertStringContainsString('leaves out 1 activated account', $notes);
        $this->assertStringContainsString('1 Stripe charge(s) or refund(s) in a currency other than EUR', $notes);

        // Nothing that names a person or a customer's site.
        $body = $response->getContent();
        foreach (User::pluck('email') as $email) {
            $this->assertStringNotContainsString($email, $body);
        }
        $this->assertStringNotContainsString('cus_', $body);
        $this->assertDoesNotMatchRegularExpression('/[\x{2013}\x{2014}]/u', $body);
    }

    public function test_the_report_writes_nothing(): void
    {
        $this->subscribe($this->user('2026-11-02 10:00:00', ['stripe_id' => 'cus_one']), '2026-11-03 10:00:00');
        $this->fakeStripe([$this->payment('cus_one', 500, '2026-11-03 10:00:00')]);

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $this->report()->assertOk()->assertJsonPath('money.revenue', 5);

        foreach ($queries as $sql) {
            $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql, "The report ran a write: {$sql}");
        }
    }

    public function test_a_stripe_failure_leaves_the_amounts_null_and_says_why(): void
    {
        $this->subscribe($this->user('2026-11-02 10:00:00', ['stripe_id' => 'cus_one']), '2026-11-03 10:00:00');
        $this->app->instance(StripePayments::class, new class extends StripePayments
        {
            public function read(array $customers): ?array
            {
                throw new \RuntimeException('Stripe is down');
            }
        });

        $response = $this->report()->assertOk()
            ->assertJsonPath('money.revenue', null)
            ->assertJsonPath('money.revenuePrev', null)
            ->assertJsonPath('revenuePerCustomer', null)
            ->assertJsonPath('money.payingCustomers', 1);

        $this->assertStringContainsString('reading this install\'s charges from Stripe failed', implode("\n", $response->json('notes')));
    }

    /**
     * The real reader against a stand-in for Stripe's HTTP API: charges are listed per customer,
     * refunds only for a charge that has some refunded, and a partial refund counts in the period it
     * happened, not the period of its charge.
     */
    public function test_stripe_is_read_per_customer_and_a_later_partial_refund_counts_when_it_happened(): void
    {
        config(['cashier.secret' => 'sk_test_x']);
        $this->subscribe($this->user('2026-10-01 10:00:00', ['stripe_id' => 'cus_one']), '2026-10-10 09:00:00');
        // A stripe_id but no subscription: a checkout opened and left. Never asked about.
        $this->user('2026-11-02 10:00:00', ['stripe_id' => 'cus_left']);

        $at = fn (string $when) => CarbonImmutable::parse($when, 'UTC')->getTimestamp();
        $list = fn (array $data, string $url) => json_encode(['object' => 'list', 'data' => $data, 'has_more' => false, 'url' => $url]);
        $requests = [];

        $http = new class($requests, $list, $at) implements ClientInterface
        {
            public function __construct(private array &$requests, private $list, private $at) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $path = parse_url($absUrl, PHP_URL_PATH);
                parse_str((string) parse_url($absUrl, PHP_URL_QUERY), $query);
                $query += (array) $params;
                $this->requests[] = [$path, $query];
                $at = $this->at;

                $body = match (true) {
                    $path === '/v1/charges' && ($query['customer'] ?? null) === 'cus_one' => ($this->list)([
                        ['object' => 'charge', 'id' => 'ch_october', 'customer' => 'cus_one', 'status' => 'succeeded', 'paid' => true, 'amount' => 2000, 'amount_captured' => 2000, 'amount_refunded' => 500, 'currency' => 'eur', 'created' => $at('2026-10-10 09:00:00')],
                        ['object' => 'charge', 'id' => 'ch_november', 'customer' => 'cus_one', 'status' => 'succeeded', 'paid' => true, 'amount' => 1000, 'amount_captured' => 1000, 'amount_refunded' => 0, 'currency' => 'eur', 'created' => $at('2026-11-10 09:00:00')],
                        ['object' => 'charge', 'id' => 'ch_failed', 'customer' => 'cus_one', 'status' => 'failed', 'paid' => false, 'amount' => 1000, 'amount_captured' => 0, 'amount_refunded' => 0, 'currency' => 'eur', 'created' => $at('2026-11-11 09:00:00')],
                    ], '/v1/charges'),
                    $path === '/v1/refunds' && ($query['charge'] ?? null) === 'ch_october' => ($this->list)([
                        ['object' => 'refund', 'id' => 're_partial', 'charge' => 'ch_october', 'status' => 'succeeded', 'amount' => 500, 'currency' => 'eur', 'created' => $at('2026-11-15 09:00:00')],
                    ], '/v1/refunds'),
                    default => ($this->list)([], $path),
                };

                return [$body, 200, []];
            }
        };

        ApiRequestor::setHttpClient($http);

        try {
            $this->report(['start' => $this->ms('2026-11-01 00:00:00'), 'end' => $this->ms('2026-11-25 00:00:00')])->assertOk()
                // November: the 10.00 charge minus the 5.00 refunded on 11-15 from the October charge.
                ->assertJsonPath('money.revenue', 5)
                // 2026-10-08 to 2026-11-01: the October charge in full; its refund came later.
                ->assertJsonPath('money.revenuePrev', 20)
                ->assertJsonPath('revenuePerCustomer', 25);
        } finally {
            ApiRequestor::setHttpClient(null);
        }

        $charges = array_values(array_filter($requests, fn ($r) => $r[0] === '/v1/charges'));
        $refunds = array_values(array_filter($requests, fn ($r) => $r[0] === '/v1/refunds'));

        $this->assertSame(['cus_one'], array_map(fn ($r) => $r[1]['customer'] ?? null, $charges), 'one charge listing, for the one customer with a subscription');
        $this->assertSame(['ch_october'], array_map(fn ($r) => $r[1]['charge'] ?? null, $refunds), 'refunds only for the charge with amount_refunded above 0');
        $this->assertCount(2, $requests, 'no account-wide listing');
    }

    public function test_without_a_stripe_key_the_amounts_are_null(): void
    {
        config(['cashier.secret' => null]);
        $this->subscribe($this->user('2026-11-02 10:00:00', ['stripe_id' => 'cus_one']), '2026-11-03 10:00:00');

        $response = $this->report()->assertOk()->assertJsonPath('money.revenue', null)->assertJsonPath('money.mrr', 5);
        $this->assertStringContainsString('no Stripe key is set', implode("\n", $response->json('notes')));
    }

    public function test_cancel_reasons_return_contract_shape_strip_pii_respect_range_and_exclude_owners(): void
    {
        $owner = $this->user('2026-11-01 08:00:00', ['email' => 'owner@example.com']);
        $customer = $this->user('2026-11-01 09:00:00');
        $trialUser = $this->user('2026-11-05 09:00:00');

        // Owner cancellation must be excluded.
        \App\Models\CancellationFeedback::create([
            'user_id' => $owner->id,
            'stripe_subscription_id' => 'sub_owner',
            'reason_code' => 'too_expensive',
            'comment' => 'Owner test cancellation should never appear in the report.',
            'plan' => 'monthly',
            'was_trial' => false,
            'tenure_days' => 5,
            'activation_count' => 2,
            'source' => 'in_app',
            'canceled_at' => '2026-11-15 10:00:00',
        ]);

        // Outside [start, end) range (before start, and equal to end which is exclusive).
        \App\Models\CancellationFeedback::create([
            'user_id' => $customer->id,
            'stripe_subscription_id' => 'sub_old',
            'reason_code' => 'not_using',
            'comment' => 'Before range window.',
            'plan' => 'monthly',
            'was_trial' => false,
            'tenure_days' => 10,
            'activation_count' => 1,
            'source' => 'in_app',
            'canceled_at' => '2026-10-31 23:59:59',
        ]);
        \App\Models\CancellationFeedback::create([
            'user_id' => $customer->id,
            'stripe_subscription_id' => 'sub_end',
            'reason_code' => 'not_using',
            'comment' => 'At exact end timestamp (exclusive).',
            'plan' => 'monthly',
            'was_trial' => false,
            'tenure_days' => 10,
            'activation_count' => 1,
            'source' => 'in_app',
            'canceled_at' => '2026-11-25 00:00:00',
        ]);

        // Older in-range trial cancel with email & URL in comment that must be stripped.
        \App\Models\CancellationFeedback::create([
            'user_id' => $trialUser->id,
            'stripe_subscription_id' => 'sub_trial_1',
            'reason_code' => 'hard_to_use',
            'comment' => 'Mail me at person@agency.example about https://agency.example/form setup.',
            'plan' => 'monthly',
            'was_trial' => true,
            'tenure_days' => 3,
            'activation_count' => 1,
            'source' => 'in_app',
            'canceled_at' => '2026-11-12 08:30:00',
        ]);

        // Newer in-range paid cancel, including a deleted-user row (user_id null).
        \App\Models\CancellationFeedback::create([
            'user_id' => null,
            'stripe_subscription_id' => 'sub_paid_2',
            'reason_code' => 'switched',
            'comment' => 'Moved to another backend with built-in CRM sync at www.other.test.',
            'plan' => 'yearly',
            'was_trial' => false,
            'tenure_days' => 42,
            'activation_count' => 7,
            'source' => 'stripe_portal',
            'canceled_at' => '2026-11-20 14:00:00',
        ]);

        $response = $this->report([
            'start' => $this->ms('2026-11-01 00:00:00'),
            'end' => $this->ms('2026-11-25 00:00:00'),
        ])->assertOk();

        $reasons = $response->json('cancelReasons');
        $this->assertCount(2, $reasons);

        $this->assertSame([
            'at' => $this->ms('2026-11-20 14:00:00'),
            'kind' => 'cancel',
            'reason' => '[switched | paid, day 42, yearly, 7 forms] Moved to another backend with built-in CRM sync at [url]',
            'reasonCode' => 'switched',
            'plan' => 'yearly',
            'wasTrial' => false,
            'tenureDays' => 42,
            'activationCount' => 7,
            'source' => 'stripe_portal',
        ], $reasons[0]);

        $this->assertSame([
            'at' => $this->ms('2026-11-12 08:30:00'),
            'kind' => 'trial_cancel',
            'reason' => '[hard_to_use | trial, day 3, monthly, 1 form] Mail me at [address] about [url] setup.',
            'reasonCode' => 'hard_to_use',
            'plan' => 'monthly',
            'wasTrial' => true,
            'tenureDays' => 3,
            'activationCount' => 1,
            'source' => 'in_app',
        ], $reasons[1]);

        $body = $response->getContent();
        $this->assertStringNotContainsString('person@agency.example', $body);
        $this->assertStringNotContainsString('https://agency.example/form', $body);
        $this->assertStringNotContainsString('www.other.test', $body);
        $this->assertStringNotContainsString('cancelReasons is null', $body);
    }

    public function test_cancel_reasons_caps_at_50_newest_first(): void
    {
        $user = $this->user('2026-11-01 00:00:00');

        foreach (range(1, 55) as $i) {
            \App\Models\CancellationFeedback::create([
                'user_id' => $user->id,
                'stripe_subscription_id' => 'sub_cap_'.$i,
                'reason_code' => 'finished',
                'comment' => 'Finished project number '.$i.' with plenty of details for the team.',
                'plan' => 'monthly',
                'was_trial' => false,
                'tenure_days' => $i,
                'activation_count' => 2,
                'source' => 'in_app',
                'canceled_at' => CarbonImmutable::parse('2026-11-02 00:00:00', 'UTC')->addHours($i),
            ]);
        }

        $reasons = $this->report([
            'start' => $this->ms('2026-11-01 00:00:00'),
            'end' => $this->ms('2026-11-25 00:00:00'),
        ])->assertOk()->json('cancelReasons');

        $this->assertCount(50, $reasons);
        $this->assertSame(55, $reasons[0]['tenureDays']);
        $this->assertSame(6, $reasons[49]['tenureDays']);
    }
}
