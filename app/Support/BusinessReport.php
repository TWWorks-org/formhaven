<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The operator's internal business report: money, the signup funnel and paid cohorts, as counts,
 * amounts and dates only. Nothing here returns a name, an address, a domain or anything a visitor
 * wrote. Outside accounts only: the owner's own accounts (OWNER_EMAILS) never pay and would make
 * every count look busier, the same rule as AdminStats.
 */
class BusinessReport
{
    /** Subscription states that never took a payment. Every other state was paid at least once. */
    private const UNPAID_STATES = ['incomplete', 'incomplete_expired'];

    /** The user agent the dashboard's "Send a test submission" button stores (resources/views/livewire/forms/show.blade.php). */
    private const DASHBOARD_TEST_AGENT = 'FormHaven dashboard test';

    /** @var list<string> */
    private array $notes = [];

    /** @var list<int> */
    private array $ownerIds = [];

    public function __construct(private StripePayments $stripe) {}

    public function build(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $this->notes = [];
        $this->ownerIds = $this->ownerIds();
        $hosted = Mode::hosted();

        if (! $hosted) {
            $this->notes[] = 'Self-hosted install: there is no billing, so every money field is null and nobody pays.';
        }

        $firstPaid = $hosted ? $this->firstPaid() : collect();
        $steps = $this->steps($start, $end, $firstPaid);
        $money = $this->money($start, $end, $firstPaid, $hosted);

        $this->notes[] = 'Paid means a subscription that left the incomplete state (Stripe took the first payment); the first such subscription dates the first payment. A 100% promotion code also counts as paid.';
        $this->notes[] = 'mrr is the list price of the units each paying subscription carries now (yearly / 12), before discounts and without the extra-submission charges.';
        $this->notes[] = 'Cohort activity reads subscription start and end dates only: a plan that was past due on day 30 or 90 but not yet ended counts as active.';
        $this->notes[] = 'acquisition is null: no referrer, utm source or landing page is stored at signup.';

        return [
            'version' => 1,
            'site' => 'fh',
            'currency' => 'EUR',
            'generatedAt' => (int) now()->getTimestampMs(),
            'range' => ['start' => (int) $start->getTimestampMs(), 'end' => (int) $end->getTimestampMs()],
            'money' => $money['money'],
            'steps' => $steps['steps'],
            'activation' => $steps['activation'],
            'paidCohorts' => $hosted ? $this->cohorts($firstPaid) : [],
            'revenuePerCustomer' => $money['revenuePerCustomer'],
            'acquisition' => null,
            'cancelReasons' => $hosted ? $this->cancelReasons($start, $end) : [],
            'notes' => $this->notes,
        ];
    }

    /**
     * When each outside account first paid: the created_at of its first subscription that is not
     * incomplete or incomplete_expired. Checkout creates the subscription when the first payment
     * succeeds, so that moment is the first payment. Read from the local Cashier table.
     *
     * @return Collection<int, CarbonImmutable> user id => first paid at
     */
    private function firstPaid(): Collection
    {
        return DB::table('subscriptions')
            ->whereNotIn('stripe_status', self::UNPAID_STATES)
            ->whereNotIn('user_id', $this->ownerIds)
            ->groupBy('user_id')
            ->selectRaw('user_id, min(created_at) as first_paid')
            ->pluck('first_paid', 'user_id')
            ->map(fn ($at) => CarbonImmutable::parse($at));
    }

    /**
     * Accounts that signed up in range and how far each got. Each step counts only accounts that
     * also passed every step before it, so each is a subset of the one before.
     *
     * - signup: users.created_at in range (outside accounts).
     * - verified: confirmed the address once (first_verified_at, else email_verified_at).
     * - form: has a form now, or activated a form an agent reserved through POST /api/v1/start
     *   (form_claims.claimed_at). Activating creates the form on the account, and the claimed row
     *   stays when the form is deleted later, so agent-started forms are never lost here.
     * - activated, first real use: the first real visitor message. Real means not spam and not the
     *   dashboard's test button. Read from the counters that survive retention pruning: a month with
     *   monthly_usage.submissions above 0, or a form with messages_total above 0. Both skip spam and
     *   dashboard tests (ReceiveSubmission). A deleted form takes its messages_total along, the
     *   monthly counter stays.
     * - paid: has a first payment (firstPaid()), at any time up to now.
     */
    private function steps(CarbonImmutable $start, CarbonImmutable $end, Collection $firstPaid): array
    {
        $signups = DB::table('users')
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->whereNotIn('id', $this->ownerIds)
            ->get(['id', 'created_at', 'email_verified_at', 'first_verified_at'])
            ->keyBy('id');

        $ids = $signups->keys()->all();
        $inRange = fn ($query) => $query->whereIn('user_id', DB::table('users')->select('id')
            ->where('created_at', '>=', $start)->where('created_at', '<', $end));

        $verified = $signups->filter(fn ($u) => $u->first_verified_at || $u->email_verified_at)->keys()->flip();
        $withForm = $inRange(DB::table('forms'))->distinct()->pluck('user_id')
            ->merge($inRange(DB::table('form_claims'))->whereNotNull('claimed_at')->distinct()->pluck('user_id'))
            ->flip();
        $withMessage = $inRange(DB::table('monthly_usage'))->where('submissions', '>', 0)->distinct()->pluck('user_id')
            ->merge($inRange(DB::table('forms'))->where('messages_total', '>', 0)->distinct()->pluck('user_id'))
            ->flip();

        $reached = collect($ids);
        $counts = ['signup' => $reached->count()];
        $reached = $reached->filter(fn ($id) => $verified->has($id));
        $counts['verified'] = $reached->count();
        $reached = $reached->filter(fn ($id) => $withForm->has($id));
        $counts['form'] = $reached->count();
        $reached = $reached->filter(fn ($id) => $withMessage->has($id));
        $counts['activated'] = $reached->count();
        $activated = $reached->values();
        $reached = $reached->filter(fn ($id) => $firstPaid->has($id));
        $counts['paid'] = $reached->count();

        $label = 'Got a first real message';
        $labels = [
            'signup' => 'Signed up',
            'verified' => 'Confirmed their email',
            'form' => 'Made or activated a form',
            'activated' => $label,
            'paid' => 'Paid',
        ];

        return [
            'steps' => collect($labels)->map(fn ($text, $key) => ['key' => $key, 'label' => $text, 'count' => $counts[$key]])->values()->all(),
            'activation' => ['label' => $label, 'medianHours' => $this->medianHoursToFirstMessage($activated, $signups)],
        ];
    }

    /**
     * Median hours from signup to the first real message, among activated accounts whose first
     * message is still stored. The counters above say whether a message came, not when; the time
     * comes from the stored rows, which retention prunes. So an account counts only when every real
     * message its forms counted (messages_total) is still stored: then the earliest stored row is
     * its first. Null under 3 such accounts.
     */
    private function medianHoursToFirstMessage(Collection $activated, Collection $signups): ?float
    {
        $hours = [];
        $unknown = 0;

        foreach ($activated->chunk(500) as $chunk) {
            $totals = DB::table('forms')->whereIn('user_id', $chunk->all())
                ->groupBy('user_id')->selectRaw('user_id, sum(messages_total) as total')->pluck('total', 'user_id');

            $stored = DB::table('submissions')
                ->join('forms', 'forms.id', '=', 'submissions.form_id')
                ->whereIn('forms.user_id', $chunk->all())
                ->where('submissions.spam', false)
                // A raw query skips the model's scope, so the owner's rehearsal is left out by hand.
                ->where('submissions.rehearsal', false)
                ->where(fn ($q) => $q->whereNull('submissions.user_agent')->orWhere('submissions.user_agent', '!=', self::DASHBOARD_TEST_AGENT))
                ->groupBy('forms.user_id')
                ->selectRaw('forms.user_id as user_id, count(*) as n, min(submissions.created_at) as first_at')
                ->get()->keyBy('user_id');

            foreach ($chunk as $id) {
                $row = $stored->get($id);
                $total = (int) ($totals[$id] ?? 0);

                if ($row === null || $total === 0 || (int) $row->n !== $total) {
                    $unknown++;

                    continue;
                }

                $signedUp = CarbonImmutable::parse($signups[$id]->created_at);
                $hours[] = max(0, $signedUp->diffInSeconds(CarbonImmutable::parse($row->first_at))) / 3600;
            }
        }

        if ($unknown > 0) {
            $this->notes[] = "activation.medianHours leaves out {$unknown} activated account(s) whose first message is no longer stored (retention pruned it, or the form was deleted).";
        }

        if (count($hours) < 3) {
            return null;
        }

        sort($hours);
        $mid = intdiv(count($hours), 2);
        $median = count($hours) % 2 ? $hours[$mid] : ($hours[$mid - 1] + $hours[$mid]) / 2;

        return round($median, 1);
    }

    private function money(CarbonImmutable $start, CarbonImmutable $end, Collection $firstPaid, bool $hosted): array
    {
        if (! $hosted) {
            return [
                'money' => ['revenue' => null, 'revenuePrev' => null, 'mrr' => null, 'payingCustomers' => 0, 'newPaying' => 0, 'churned' => 0, 'source' => 'none'],
                'revenuePerCustomer' => null,
            ];
        }

        // Paying now: User::isPaying(), the same test every limit reads (a valid subscription on the per-form price).
        $paying = User::with('subscriptions')
            ->whereIn('id', DB::table('subscriptions')->select('user_id'))
            ->whereNotIn('id', $this->ownerIds)
            ->get()
            ->filter->isPaying();
        $stats = new AdminStats;
        $mrr = round($paying->sum(fn (User $user) => $stats->monthlyEuros($user)), 2);

        // newPaying: accounts whose first payment (firstPaid()) falls in range.
        $newPaying = $firstPaid->filter(fn (CarbonImmutable $at) => $at->gte($start) && $at->lt($end))->count();

        // churned: subscriptions that were paid and whose ends_at falls in range and has passed, so the
        // plan really ended. A cancel at period end sets ends_at ahead and counts once that day passes.
        $churned = DB::table('subscriptions')
            ->whereNotIn('stripe_status', self::UNPAID_STATES)
            ->whereNotIn('user_id', $this->ownerIds)
            ->whereNotNull('ends_at')
            ->where('ends_at', '>=', $start)->where('ends_at', '<', $end)
            ->where('ends_at', '<=', now())
            ->count();

        [$revenue, $revenuePrev, $perCustomer] = $this->revenue($start, $end, $firstPaid->count());

        return [
            'money' => [
                'revenue' => $revenue,
                'revenuePrev' => $revenuePrev,
                'mrr' => $mrr,
                'payingCustomers' => $paying->count(),
                'newPaying' => $newPaying,
                'churned' => $churned,
                'source' => 'stripe, database',
            ],
            'revenuePerCustomer' => $perCustomer,
        ];
    }

    /**
     * Revenue: succeeded charges created in the range minus succeeded refunds created in the range,
     * in euros, for the Stripe customers of outside accounts that still exist. Read live from Stripe
     * on each request, because no charge or refund is stored here, and only for customers that can
     * have been charged: every charge here (the plan and the extra submissions on it) belongs to a
     * subscription, so an account with a stripe_id but no subscription row (a checkout opened and
     * left) is never asked about.
     *
     * @return array{0: ?float, 1: ?float, 2: ?float} revenue, revenuePrev, revenuePerCustomer
     */
    private function revenue(CarbonImmutable $start, CarbonImmutable $end, int $everPaid): array
    {
        $customers = DB::table('users')
            ->whereNotNull('stripe_id')
            ->whereNotIn('id', $this->ownerIds)
            ->whereIn('id', DB::table('subscriptions')->select('user_id'))
            ->pluck('stripe_id')->all();

        try {
            $ledger = $customers === [] ? ['payments' => [], 'refunds' => []] : $this->stripe->read($customers);
        } catch (\Throwable $e) {
            report($e);
            $this->notes[] = 'revenue, revenuePrev and revenuePerCustomer are null: reading this install\'s charges from Stripe failed, or took longer or held more rows than one request reads.';

            return [null, null, null];
        }

        if ($ledger === null) {
            $this->notes[] = 'revenue, revenuePrev and revenuePerCustomer are null: no Stripe key is set on this install.';

            return [null, null, null];
        }

        $this->notes[] = 'revenue is read live from Stripe on each request, customer by customer (charges minus refunds, both dated when they happened), for accounts that still exist and have a subscription: a deleted account\'s payments are not counted.';

        $other = collect($ledger['payments'])->merge($ledger['refunds'])->reject(fn ($row) => $row['currency'] === 'eur')->count();
        if ($other > 0) {
            $this->notes[] = "{$other} Stripe charge(s) or refund(s) in a currency other than EUR are left out of every amount.";
        }

        $net = function (?int $from, ?int $to) use ($ledger): float {
            $in = fn ($row) => $row['currency'] === 'eur' && ($from === null || $row['at'] >= $from) && ($to === null || $row['at'] < $to);

            return round((collect($ledger['payments'])->filter($in)->sum('cents') - collect($ledger['refunds'])->filter($in)->sum('cents')) / 100, 2);
        };

        $length = $end->getTimestamp() - $start->getTimestamp();

        return [
            $net($start->getTimestamp(), $end->getTimestamp()),
            $net($start->getTimestamp() - $length, $start->getTimestamp()),
            // revenuePerCustomer: all-time net revenue over every outside account that ever paid (firstPaid()).
            $everPaid > 0 ? round($net(null, null) / $everPaid, 2) : null,
        ];
    }

    /**
     * One row per month in which accounts first paid, newest first, at most 12. activeAfter30d/90d:
     * of those accounts, how many had a paid subscription running (started, not yet ended) 30 / 90
     * days after their first payment. Null until that day has passed for every account in the row.
     */
    private function cohorts(Collection $firstPaid): array
    {
        if ($firstPaid->isEmpty()) {
            return [];
        }

        $periods = DB::table('subscriptions')
            ->whereNotIn('stripe_status', self::UNPAID_STATES)
            ->whereIn('user_id', $firstPaid->keys()->all())
            ->get(['user_id', 'created_at', 'ends_at'])
            ->groupBy('user_id');

        $activeAt = fn (int $userId, CarbonImmutable $at) => $periods->get($userId, collect())->contains(
            fn ($p) => CarbonImmutable::parse($p->created_at)->lte($at) && ($p->ends_at === null || CarbonImmutable::parse($p->ends_at)->gt($at))
        );

        $after = function (Collection $members, int $days) use ($activeAt): ?int {
            if ($members->max()->addDays($days)->isFuture()) {
                return null;
            }

            return $members->filter(fn (CarbonImmutable $first, int $id) => $activeAt($id, $first->addDays($days)))->count();
        };

        return $firstPaid
            ->groupBy(fn (CarbonImmutable $at) => $at->format('Y-m'), preserveKeys: true)
            ->sortKeysDesc()
            ->take(12)
            ->map(fn (Collection $members, string $month) => [
                'month' => $month,
                'started' => $members->count(),
                'activeAfter30d' => $after($members, 30),
                'activeAfter90d' => $after($members, 90),
            ])
            ->values()
            ->all();
    }

    /**
     * Up to 50 cancellation feedback entries whose canceled_at falls in [start, end), newest first.
     * Owner accounts are left out and emails/URLs are stripped from comments.
     */
    private function cancelReasons(CarbonImmutable $start, CarbonImmutable $end): array
    {
        return DB::table('cancellation_feedback')
            ->where('canceled_at', '>=', $start)
            ->where('canceled_at', '<', $end)
            ->when($this->ownerIds !== [], fn ($q) => $q->where(fn ($q) => $q
                ->whereNull('user_id')
                ->orWhereNotIn('user_id', $this->ownerIds)))
            ->orderByDesc('canceled_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(function (object $row): array {
                $wasTrial = (bool) $row->was_trial;
                $tenureDays = $row->tenure_days !== null ? (int) $row->tenure_days : null;
                $activationCount = $row->activation_count !== null ? (int) $row->activation_count : null;
                $plan = $row->plan !== null && $row->plan !== '' ? (string) $row->plan : null;

                $meta = array_values(array_filter([
                    $wasTrial ? 'trial' : 'paid',
                    $tenureDays !== null ? 'day '.$tenureDays : null,
                    $plan,
                    $activationCount !== null ? $activationCount.' '.($activationCount === 1 ? 'form' : 'forms') : null,
                ], fn ($part) => $part !== null));

                $prefix = '['.$row->reason_code.' | '.implode(', ', $meta).']';
                $comment = $this->sanitizeComment($row->comment);

                return [
                    'at' => (int) CarbonImmutable::parse($row->canceled_at, 'UTC')->getTimestampMs(),
                    'kind' => $wasTrial ? 'trial_cancel' : 'cancel',
                    'reason' => $comment !== '' ? $prefix.' '.$comment : $prefix,
                    'reasonCode' => (string) $row->reason_code,
                    'plan' => $plan,
                    'wasTrial' => $wasTrial,
                    'tenureDays' => $tenureDays,
                    'activationCount' => $activationCount,
                    'source' => (string) $row->source,
                ];
            })
            ->values()
            ->all();
    }

    private function sanitizeComment(?string $comment): string
    {
        if ($comment === null || trim($comment) === '') {
            return '';
        }

        $clean = preg_replace('/[^\s<>,;:"]+@[^\s<>,;:"]+/', '[address]', $comment);
        $clean = preg_replace('#https?://[^\s<>"\']+|www\.[^\s<>"\']+#i', '[url]', (string) $clean);
        $clean = preg_replace('/[\x{2013}\x{2014}]/u', '-', (string) $clean);

        return trim((string) preg_replace('/\s+/', ' ', (string) $clean));
    }

    /** @return list<int> the same accounts AdminStats leaves out (User::isOwner()) */
    private function ownerIds(): array
    {
        $emails = config('billing.owner_emails');

        return $emails ? User::whereIn(DB::raw('lower(email)'), $emails)->get()->filter->isOwner()->pluck('id')->all() : [];
    }
}
