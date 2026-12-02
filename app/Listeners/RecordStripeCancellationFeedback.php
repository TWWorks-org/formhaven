<?php

namespace App\Listeners;

use App\Models\CancellationFeedback;
use App\Models\User;
use App\Support\CancellationFeedbackCatalog;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookHandled;

/**
 * Fallback for cancellations that happen in the Stripe Billing Portal rather than in-app.
 * Never overwrites or duplicates feedback already recorded through the in-app flow.
 */
class RecordStripeCancellationFeedback
{
    public function handle(WebhookHandled $event): void
    {
        $type = $event->payload['type'] ?? null;

        if (! in_array($type, ['customer.subscription.updated', 'customer.subscription.deleted'], true)) {
            return;
        }

        $object = $event->payload['data']['object'] ?? null;
        if (! is_array($object)) {
            return;
        }

        $details = $object['cancellation_details'] ?? null;
        if (! is_array($details) || ($details['reason'] ?? null) !== 'cancellation_requested') {
            return;
        }

        $feedback = is_string($details['feedback'] ?? null) ? trim($details['feedback']) : '';
        $comment = is_string($details['comment'] ?? null) ? trim($details['comment']) : '';

        if ($feedback === '' && $comment === '') {
            return;
        }

        $stripeSubId = is_string($object['id'] ?? null) && $object['id'] !== '' ? $object['id'] : null;

        if ($stripeSubId !== null && CancellationFeedback::where('stripe_subscription_id', $stripeSubId)->where('source', 'in_app')->exists()) {
            return;
        }

        $customerId = is_string($object['customer'] ?? null) && $object['customer'] !== '' ? $object['customer'] : null;
        $user = $customerId !== null ? Cashier::findBillable($customerId) : null;
        $subscription = ($user instanceof User && $stripeSubId !== null)
            ? $user->subscriptions()->where('stripe_id', $stripeSubId)->first()
            : null;

        $canceledAt = isset($object['canceled_at']) && is_numeric($object['canceled_at'])
            ? Carbon::createFromTimestamp((int) $object['canceled_at'])
            : now();

        $items = $object['items']['data'] ?? [];
        $stripePrice = is_array($items) && count($items) === 1 ? ($items[0]['price']['id'] ?? null) : null;
        $stripeStatus = is_string($object['status'] ?? null) ? $object['status'] : null;
        $trialEndsAt = isset($object['trial_end']) && is_numeric($object['trial_end'])
            ? Carbon::createFromTimestamp((int) $object['trial_end'])
            : null;

        if ($user instanceof User) {
            $context = CancellationFeedbackCatalog::contextFor(
                $user,
                $subscription,
                $canceledAt,
                is_string($stripePrice) ? $stripePrice : null,
                $stripeStatus,
                $trialEndsAt,
            );
        } else {
            $perForm = config('billing.per_form');
            $plan = match (true) {
                is_string($stripePrice) && $stripePrice === ($perForm['price_yearly'] ?? null) => 'yearly',
                is_string($stripePrice) && $stripePrice === ($perForm['price_monthly'] ?? null) => 'monthly',
                is_string($stripePrice) && $stripePrice !== '' => mb_substr($stripePrice, 0, 60),
                default => null,
            };
            $context = [
                'plan' => $plan,
                'was_trial' => $stripeStatus === 'trialing' || ($trialEndsAt !== null && $trialEndsAt->gt($canceledAt)),
                'tenure_days' => null,
                'activation_count' => null,
            ];
        }

        $attributes = [
            'user_id' => $user instanceof User ? $user->id : null,
            'reason_code' => CancellationFeedbackCatalog::fromStripeFeedback($feedback !== '' ? $feedback : null),
            'comment' => $comment !== '' ? $comment : null,
            'plan' => $context['plan'],
            'was_trial' => $context['was_trial'],
            'tenure_days' => $context['tenure_days'],
            'activation_count' => $context['activation_count'],
            'canceled_at' => $canceledAt,
        ];

        if ($stripeSubId !== null) {
            CancellationFeedback::updateOrCreate(
                ['stripe_subscription_id' => $stripeSubId, 'source' => 'stripe_portal'],
                $attributes,
            );
        } else {
            CancellationFeedback::create($attributes + ['stripe_subscription_id' => null, 'source' => 'stripe_portal']);
        }
    }
}
