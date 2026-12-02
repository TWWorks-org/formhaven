<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonInterface;
use Laravel\Cashier\Subscription;

/**
 * Post-cancel feedback reasons, Stripe feedback mappings, dynamic follow-up prompts,
 * and account context helpers shared by the billing page and Stripe webhook fallback.
 */
final class CancellationFeedbackCatalog
{
    public const MIN_COMMENT_LENGTH = 40;

    public const MAX_COMMENT_LENGTH = 2000;

    /**
     * @var array<string, array{label: string, stripe_feedback: string, question: string, placeholder: string}>
     */
    public const REASONS = [
        'missing_feature' => [
            'label' => 'Missing a feature I need',
            'stripe_feedback' => 'missing_features',
            'question' => 'Which feature would change your mind?',
            'placeholder' => 'Describe the feature you wish FormHaven had...',
        ],
        'too_expensive' => [
            'label' => 'Too expensive',
            'stripe_feedback' => 'too_expensive',
            'question' => 'What price or plan would have felt fair?',
            'placeholder' => 'Tell us what made the price feel too high for what you got...',
        ],
        'not_using' => [
            'label' => 'Not using it enough',
            'stripe_feedback' => 'unused',
            'question' => 'What kept you from using FormHaven more?',
            'placeholder' => 'Tell us what got in the way or why it did not fit your workflow...',
        ],
        'hard_to_use' => [
            'label' => 'Hard to set up or connect forms',
            'stripe_feedback' => 'too_complex',
            'question' => 'Where did you get stuck?',
            'placeholder' => 'Tell us which setup step felt confusing or broke...',
        ],
        'switched' => [
            'label' => 'Switched to another form backend',
            'stripe_feedback' => 'switched_service',
            'question' => 'Which tool did you switch to, and why?',
            'placeholder' => 'Name the form backend and what it did better for you...',
        ],
        'finished' => [
            'label' => 'Finished my client project',
            'stripe_feedback' => 'other',
            'question' => 'How did your project go?',
            'placeholder' => 'Anything we should improve before your next site?',
        ],
    ];

    /** @return array<string, array{label: string, stripe_feedback: string, question: string, placeholder: string}> */
    public static function all(): array
    {
        return self::REASONS;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::REASONS);
    }

    public static function isValid(string $code): bool
    {
        return array_key_exists($code, self::REASONS);
    }

    /** @return array{label: string, stripe_feedback: string, question: string, placeholder: string}|null */
    public static function get(?string $code): ?array
    {
        return $code !== null ? (self::REASONS[$code] ?? null) : null;
    }

    public static function stripeFeedback(string $code): ?string
    {
        return self::REASONS[$code]['stripe_feedback'] ?? null;
    }

    public static function fromStripeFeedback(?string $feedback): string
    {
        return match ($feedback) {
            'missing_features' => 'missing_feature',
            'too_expensive' => 'too_expensive',
            'unused' => 'not_using',
            'too_complex' => 'hard_to_use',
            'switched_service' => 'switched',
            'customer_service' => 'customer_service',
            'low_quality' => 'low_quality',
            default => 'other',
        };
    }

    /**
     * Snapshot the subscriber's plan, trial status, tenure and form count at cancel time.
     *
     * @return array{plan: ?string, was_trial: bool, tenure_days: ?int, activation_count: int}
     */
    public static function contextFor(
        User $user,
        ?Subscription $subscription = null,
        ?CarbonInterface $canceledAt = null,
        ?string $stripePrice = null,
        ?string $stripeStatus = null,
        ?CarbonInterface $trialEndsAt = null,
    ): array {
        $at = $canceledAt ?? now();
        $priceId = $subscription?->stripe_price ?? $stripePrice;
        $perForm = config('billing.per_form');

        $plan = match (true) {
            $priceId !== null && $priceId === ($perForm['price_yearly'] ?? null) => 'yearly',
            $priceId !== null && $priceId === ($perForm['price_monthly'] ?? null) => 'monthly',
            $priceId !== null && $priceId !== '' => $priceId,
            default => null,
        };

        $effectiveStatus = $subscription?->stripe_status ?? $stripeStatus;
        $effectiveTrialEnd = $subscription?->trial_ends_at ?? $trialEndsAt;

        $wasTrial = $effectiveStatus === 'trialing'
            || ($effectiveTrialEnd !== null && $effectiveTrialEnd->gt($at))
            || ($subscription === null && $user->trial_ends_at !== null && $user->trial_ends_at->gt($at));

        $origin = $subscription?->created_at ?? $user->created_at;
        $tenureDays = $origin !== null ? max(0, (int) floor($origin->diffInDays($at))) : null;

        return [
            'plan' => $plan !== null ? mb_substr($plan, 0, 60) : null,
            'was_trial' => $wasTrial,
            'tenure_days' => $tenureDays,
            'activation_count' => $user->forms()->count(),
        ];
    }
}
