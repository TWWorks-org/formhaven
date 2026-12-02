<?php

use App\Models\CancellationFeedback;
use App\Support\Bill;
use App\Support\CancellationFeedbackCatalog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

new class extends Component {
    public bool $showFeedbackCard = false;

    public int $feedbackStep = 1;

    public bool $feedbackSubmitted = false;

    public ?int $feedbackId = null;

    public ?string $selectedReason = null;

    public string $comment = '';

    /** One price per form (config/billing.php): the quantity is the account's form units, kept in step by SyncFormQuantity. */
    public function subscribe(string $interval): void
    {
        $priceId = config('billing.per_form.price_'.($interval === 'yearly' ? 'yearly' : 'monthly'));

        abort_if(blank($priceId), 404);

        $options = [
            'success_url' => route('billing').'?subscribed=1',
            'cancel_url' => route('billing'),
            // Cards only: later automatic charges (form changes, extra usage) need a method that
            // can be charged without the customer present.
            'payment_method_types' => ['card'],
        ];

        if (config('billing.automatic_tax')) {
            $options += [
                'automatic_tax' => ['enabled' => true],
                'customer_update' => ['address' => 'auto'],
                'billing_address_collection' => 'required',
            ];
        }

        $user = Auth::user();
        $checkout = $user
            ->newSubscription('default', $priceId)
            ->quantity($user->formUnits())
            ->allowPromotionCodes()
            ->checkout($options);

        $this->redirect($checkout->url);
    }

    public function manage(): void
    {
        $this->redirect(Auth::user()->billingPortalUrl(route('billing')));
    }

    /** EU Directive 2023/2673: immediate 1-click cancellation at period end with no pre-cancel gate. */
    public function cancelSubscription(): void
    {
        $user = Auth::user();
        $subscription = $user->subscription('default');

        if (! $user->isPaying() || $subscription === null || $subscription->onGracePeriod()) {
            return;
        }

        $subscription->cancel();
        $user->unsetRelation('subscriptions');

        $this->resetErrorBag();
        $this->showFeedbackCard = true;
        $this->feedbackStep = 1;
        $this->feedbackSubmitted = false;
        $this->feedbackId = null;
        $this->selectedReason = null;
        $this->comment = '';
    }

    public function resumeSubscription(): void
    {
        $user = Auth::user();
        $subscription = $user->subscription('default');

        if ($subscription === null || ! $subscription->onGracePeriod()) {
            return;
        }

        $subscription->resume();
        $user->unsetRelation('subscriptions');

        $this->resetErrorBag();
        $this->showFeedbackCard = false;
        $this->feedbackStep = 1;
        $this->feedbackSubmitted = false;
        $this->feedbackId = null;
        $this->selectedReason = null;
        $this->comment = '';
    }

    public function selectReason(string $reason): void
    {
        $this->resetErrorBag();

        Validator::make(
            ['reason' => $reason],
            ['reason' => ['required', 'string', Rule::in(CancellationFeedbackCatalog::codes())]],
        )->validate();

        $user = Auth::user();
        $subscription = $user->subscription('default');

        abort_unless($subscription !== null && $subscription->canceled(), 403);

        if ($this->feedbackId !== null) {
            $feedback = CancellationFeedback::find($this->feedbackId);
            abort_unless($feedback !== null && $feedback->user_id === $user->id, 403);
            $feedback->forceFill(['reason_code' => $reason])->save();
        } else {
            $canceledAt = now();
            $context = CancellationFeedbackCatalog::contextFor($user, $subscription, $canceledAt);

            $feedback = CancellationFeedback::create([
                'user_id' => $user->id,
                'stripe_subscription_id' => $subscription->stripe_id,
                'reason_code' => $reason,
                'plan' => $context['plan'],
                'was_trial' => $context['was_trial'],
                'tenure_days' => $context['tenure_days'],
                'activation_count' => $context['activation_count'],
                'source' => 'in_app',
                'canceled_at' => $canceledAt,
            ]);

            $this->feedbackId = $feedback->id;
        }

        try {
            $stripeFeedback = CancellationFeedbackCatalog::stripeFeedback($reason);
            if ($stripeFeedback !== null && filled($subscription->stripe_id)) {
                $subscription->updateStripeSubscription([
                    'cancellation_details' => ['feedback' => $stripeFeedback],
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $this->selectedReason = $reason;
        $this->feedbackStep = 2;
        $this->showFeedbackCard = true;
    }

    public function backToReasons(): void
    {
        $this->resetErrorBag('comment');
        $this->feedbackStep = 1;
    }

    public function dismissFeedback(): void
    {
        $this->resetErrorBag();
        $this->showFeedbackCard = false;
    }

    public function submitFeedback(): void
    {
        $this->resetErrorBag('comment');

        $user = Auth::user();
        abort_if($this->feedbackId === null, 403);

        $feedback = CancellationFeedback::find($this->feedbackId);
        abort_unless($feedback !== null && $feedback->user_id === $user->id, 403);

        $trimmed = trim($this->comment);

        Validator::make(
            ['comment' => $trimmed],
            ['comment' => [
                'required',
                'string',
                'min:'.CancellationFeedbackCatalog::MIN_COMMENT_LENGTH,
                'max:'.CancellationFeedbackCatalog::MAX_COMMENT_LENGTH,
            ]],
            [
                'comment.required' => 'Please write at least '.CancellationFeedbackCatalog::MIN_COMMENT_LENGTH.' characters so we can act on your feedback.',
                'comment.min' => 'Please write at least '.CancellationFeedbackCatalog::MIN_COMMENT_LENGTH.' characters so we can act on your feedback.',
            ],
        )->validate();

        $feedback->forceFill(['comment' => $trimmed])->save();

        $subscription = $user->subscription('default');

        try {
            if ($subscription !== null && filled($subscription->stripe_id)) {
                $details = ['comment' => $trimmed];
                if ($stripeFeedback = CancellationFeedbackCatalog::stripeFeedback($feedback->reason_code)) {
                    $details['feedback'] = $stripeFeedback;
                }
                $subscription->updateStripeSubscription([
                    'cancellation_details' => $details,
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $this->comment = $trimmed;
        $this->feedbackSubmitted = true;
        $this->showFeedbackCard = false;
    }

    public function with(): array
    {
        $user = Auth::user();
        $price = config('billing.per_form');
        $units = $user->formUnits();
        $subscription = $user->subscription('default');
        $paying = $user->isPaying();
        $onGracePeriod = $paying && $subscription !== null && $subscription->onGracePeriod();

        return [
            'user' => $user,
            'plan' => $user->plan(),
            'price' => $price,
            'paying' => $paying,
            'subscription' => $subscription,
            'onGracePeriod' => $onGracePeriod,
            'yearlyPlan' => $subscription?->stripe_price === $price['price_yearly'],
            'formsUsed' => $user->forms()->count(),
            'units' => $units,
            'monthlyBill' => Bill::format(Bill::monthly($units)),
            'yearlyBill' => Bill::format(Bill::yearly($units)),
            'submissionsUsed' => $user->submissionsThisMonth(),
            'extraSoFar' => $user->extraUnits($user->submissionsThisMonth()),
            'reasons' => CancellationFeedbackCatalog::all(),
            'selectedReasonMeta' => CancellationFeedbackCatalog::get($this->selectedReason),
        ];
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Billing</flux:heading>
        <flux:subheading>{{ \App\Support\Bill::format($price['monthly_eur']) }} per form a month, {{ \App\Support\Bill::format($price['lower_monthly_eur']) }} from the {{ \App\Support\Bill::firstLowerForm() }} form, every feature included. Submissions are stored in Germany and a data processing agreement comes with it.</flux:subheading>
    </div>

    @if (request('subscribed'))
        <div class="rounded-xl border border-zinc-200 bg-white p-4 text-sm dark:border-zinc-700 dark:bg-zinc-900">
            Thanks. Your subscription is active as soon as Stripe confirms the payment, usually within a minute.
        </div>
    @endif

    <x-plan-status />

    @if ($plan)
        <section class="flex flex-wrap items-start gap-6 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex-[1_1_260px]">
                <flux:heading size="lg" level="2">
                    @if ($plan['key'] === 'owner') Owner account
                    @elseif ($paying) {{ $yearlyPlan ? $yearlyBill : $monthlyBill }} {{ $yearlyPlan ? 'a year' : 'a month' }}
                    @else Free trial
                    @endif
                </flux:heading>
                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                    @if ($plan['key'] === 'owner')
                        No bill: this account runs the business's own sites.
                    @elseif ($paying)
                        {{ $units }} form {{ $units === 1 ? 'unit' : 'units' }}: {{ $formsUsed }} {{ $formsUsed === 1 ? 'form' : 'forms' }}{{ $formsUsed < $price['min_forms'] ? ', billed as the minimum of '.$price['min_forms'] : '' }}. Adding or deleting a form changes the bill from that day.
                    @else
                        {{ max(1, (int) ceil(now()->diffInDays($user->trial_ends_at))) }} days left. Subscribe any time to keep your forms running after that.
                    @endif
                </p>
                @if ($onGracePeriod)
                    <p class="mt-2 text-sm text-amber-700 dark:text-amber-300">
                        Subscription canceled: your forms stay active until {{ $subscription->ends_at->format('j M Y') }}.
                    </p>
                @endif
                @if ($paying)
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <flux:button variant="primary" wire:click="manage">Card &amp; invoices</flux:button>
                        @if ($onGracePeriod)
                            <flux:button wire:click="resumeSubscription">Resume subscription</flux:button>
                        @else
                            <flux:button wire:click="cancelSubscription">Cancel subscription</flux:button>
                        @endif
                    </div>
                @endif
            </div>
            <div class="grid flex-[2_1_420px] gap-5 sm:grid-cols-2">
                <div>
                    <div class="flex justify-between gap-2 text-sm"><span class="text-zinc-600 dark:text-zinc-400">Forms</span><span class="tabular-nums">{{ $formsUsed }}{{ $plan['forms'] ? ' of '.$plan['forms'] : '' }}</span></div>
                    @if ($plan['forms'])
                        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800" aria-hidden="true"><div class="h-full rounded-full bg-zinc-900 dark:bg-white" style="width: {{ min(100, round($formsUsed / $plan['forms'] * 100)) }}%"></div></div>
                    @endif
                </div>
                <div>
                    <div class="flex justify-between gap-2 text-sm"><span class="text-zinc-600 dark:text-zinc-400">Submissions this month</span><span class="tabular-nums">{{ number_format($submissionsUsed) }} of {{ number_format($plan['submissions']) }} included</span></div>
                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800" aria-hidden="true"><div class="h-full rounded-full bg-zinc-900 dark:bg-white" style="width: {{ min(100, round($submissionsUsed / max(1, $plan['submissions']) * 100)) }}%"></div></div>
                    @if ($paying && $extraSoFar > 0)
                        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">{{ number_format($extraSoFar * $price['submissions']) }} extra so far: {{ \App\Support\Bill::format($extraSoFar * $price['extra_eur']) }}, added to your next invoice once the month ends.</p>
                    @endif
                </div>
            </div>
        </section>
    @endif

    @if ($showFeedbackCard)
        <section class="rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900" aria-labelledby="cancel-feedback-heading">
            <div class="flex items-start justify-between gap-4">
                <div class="flex items-start gap-2">
                    @if ($feedbackStep === 2)
                        <flux:button size="sm" variant="ghost" wire:click="backToReasons" aria-label="Back to reasons" class="-ml-2">&lt;</flux:button>
                    @endif
                    <div>
                        <flux:heading size="md" level="2" id="cancel-feedback-heading">
                            {{ $feedbackStep === 2 && $selectedReasonMeta ? $selectedReasonMeta['question'] : 'Subscription canceled' }}
                        </flux:heading>
                        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                            @if ($feedbackStep === 2)
                                We read every response. Be specific: it shapes what we fix next.
                            @else
                                Your forms stay active until {{ $subscription?->ends_at?->format('j M Y') ?? 'the end of your billing period' }}. Optional: what made you cancel?
                            @endif
                        </p>
                    </div>
                </div>
                <div class="flex shrink-0 items-center gap-1">
                    <flux:button size="sm" variant="ghost" wire:click="dismissFeedback">Skip</flux:button>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="dismissFeedback" aria-label="Close" />
                </div>
            </div>

            @if ($feedbackStep === 1)
                <div class="mt-4 flex flex-wrap gap-2">
                    @foreach ($reasons as $code => $reason)
                        <button
                            type="button"
                            wire:key="reason-{{ $code }}"
                            wire:click="selectReason('{{ $code }}')"
                            class="min-h-9 cursor-pointer rounded-lg border px-3.5 py-2 text-left text-sm font-medium transition-colors {{ $selectedReason === $code ? 'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' : 'border-zinc-200 bg-zinc-50 text-zinc-800 hover:border-zinc-400 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:border-zinc-500 dark:hover:bg-zinc-700' }}"
                        >
                            {{ $reason['label'] }}
                        </button>
                    @endforeach
                </div>
            @elseif ($feedbackStep === 2 && $selectedReasonMeta)
                <form
                    wire:submit="submitFeedback"
                    class="mt-4 flex flex-col gap-3"
                    x-data="{ text: @js($comment) }"
                >
                    <div>
                        <flux:textarea
                            wire:model="comment"
                            x-on:input="text = $event.target.value"
                            rows="4"
                            maxlength="{{ \App\Support\CancellationFeedbackCatalog::MAX_COMMENT_LENGTH }}"
                            placeholder="{{ $selectedReasonMeta['placeholder'] }}"
                            aria-label="{{ $selectedReasonMeta['question'] }}"
                        />
                        <flux:error name="comment" />
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs tabular-nums text-zinc-500 dark:text-zinc-400">
                            <span x-text="text.trim().length">{{ mb_strlen(trim($comment)) }}</span> / {{ \App\Support\CancellationFeedbackCatalog::MIN_COMMENT_LENGTH }} minimum
                        </p>
                        <div class="flex items-center gap-2">
                            <flux:button type="button" variant="ghost" wire:click="dismissFeedback">Skip</flux:button>
                            <flux:button
                                type="submit"
                                variant="primary"
                                x-bind:disabled="text.trim().length < {{ \App\Support\CancellationFeedbackCatalog::MIN_COMMENT_LENGTH }}"
                            >Submit</flux:button>
                        </div>
                    </div>
                </form>
            @endif
        </section>
    @elseif ($feedbackSubmitted)
        <div class="rounded-xl border border-zinc-200 bg-white p-4 text-sm text-zinc-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300" role="status">
            Thanks for the feedback. We read every response.
        </div>
    @endif

    @unless ($paying || $user->isOwner())
        <section class="flex flex-col gap-4 rounded-xl border-2 border-zinc-900 bg-white p-6 dark:border-white dark:bg-zinc-900" x-data="{ yearly: true }">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:heading size="lg" level="2">Subscribe</flux:heading>
                <div class="inline-flex rounded-lg bg-zinc-100 p-[3px] dark:bg-zinc-800" role="group" aria-label="Billing period">
                    <button type="button" x-on:click="yearly = true" x-bind:aria-pressed="yearly" x-bind:class="yearly ? 'bg-white text-zinc-900 shadow-xs dark:bg-zinc-700 dark:text-white' : 'text-zinc-600 dark:text-zinc-400'" class="min-h-8 rounded-md px-3 text-sm font-medium">Yearly (2 months free)</button>
                    <button type="button" x-on:click="yearly = false" x-bind:aria-pressed="! yearly" x-bind:class="! yearly ? 'bg-white text-zinc-900 shadow-xs dark:bg-zinc-700 dark:text-white' : 'text-zinc-600 dark:text-zinc-400'" class="min-h-8 rounded-md px-3 text-sm font-medium">Monthly</button>
                </div>
            </div>
            <div>
                <p x-show="yearly"><span class="text-3xl font-semibold tracking-tight">{{ $yearlyBill }}</span> <span class="text-sm text-zinc-500">a year for your {{ $formsUsed }} {{ $formsUsed === 1 ? 'form' : 'forms' }}{{ $formsUsed < $price['min_forms'] ? ', billed as the minimum of '.$price['min_forms'] : '' }}</span></p>
                <p x-show="! yearly" x-cloak><span class="text-3xl font-semibold tracking-tight">{{ $monthlyBill }}</span> <span class="text-sm text-zinc-500">a month for your {{ $formsUsed }} {{ $formsUsed === 1 ? 'form' : 'forms' }}{{ $formsUsed < $price['min_forms'] ? ', billed as the minimum of '.$price['min_forms'] : '' }}</span></p>
                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ \App\Support\Bill::format($price['monthly_eur']) }} per form a month or {{ \App\Support\Bill::format($price['yearly_eur']) }} per form a year, for at least {{ $price['min_forms'] }} forms. From the {{ \App\Support\Bill::firstLowerForm() }} form, {{ \App\Support\Bill::format($price['lower_monthly_eur']) }} per form a month or {{ \App\Support\Bill::format($price['lower_yearly_eur']) }} per form a year. Every form includes {{ number_format($price['submissions']) }} submissions a month, shared across your forms; each extra 1,000 is {{ \App\Support\Bill::format($price['extra_eur']) }}. Spam never counts.</p>
            </div>
            <ul class="grid gap-2 text-sm sm:grid-cols-2">
                <li class="flex gap-2"><flux:icon.check class="mt-0.5 size-4 flex-none" />Add or delete forms any time: the bill follows</li>
                <li class="flex gap-2"><flux:icon.check class="mt-0.5 size-4 flex-none" />Every message emailed, never cut off</li>
                <li class="flex gap-2"><flux:icon.check class="mt-0.5 size-4 flex-none" />Spam filter, webhooks, client copies, Monday summary</li>
                <li class="flex gap-2"><flux:icon.check class="mt-0.5 size-4 flex-none" />Stored in Germany, DPA included</li>
            </ul>
            <div>
                <flux:button variant="primary" x-show="yearly" wire:click="subscribe('yearly')">Subscribe for {{ $yearlyBill }} a year</flux:button>
                <flux:button variant="primary" x-show="! yearly" x-cloak wire:click="subscribe('monthly')">Subscribe for {{ $monthlyBill }} a month</flux:button>
            </div>
            <p class="text-sm text-zinc-500">Payments run through Stripe. Change your card or see invoices in Stripe's billing portal, or cancel any time from this page.</p>
        </section>
    @endunless
</div>
