<?php

namespace App\Support;

use Laravel\Cashier\Cashier;
use RuntimeException;

/**
 * Money actually taken, read from Stripe: this install keeps no copy of charges or refunds (Cashier
 * stores subscriptions only). Used by the internal report alone, and its own class so tests can
 * swap it for a fake.
 *
 * Read per customer, never by listing the whole Stripe account: an account that also serves other
 * products would make every request page through rows that are not ours. Refunds are listed per
 * charge, and only for charges with amount_refunded above 0, so each refund keeps its own date.
 * (Since API version 2022-11-15 a charge no longer carries its refunds unless expanded, and an
 * expanded list holds only the first 10; listing per charge has neither limit.)
 */
class StripePayments
{
    /** Stop after this many of our own charges and refunds, or this many seconds: the report has to answer fast. */
    public const MAX_ROWS = 5000;

    public const MAX_SECONDS = 12;

    /**
     * Every succeeded charge and refund of these customers, all time, amounts in cents.
     * Null when no Stripe key is set. Throws when Stripe fails or the caps are hit.
     *
     * @param  list<string>  $customers  Stripe customer ids
     * @return array{payments: list<array{customer: string, cents: int, currency: string, at: int}>, refunds: list<array{customer: string, cents: int, currency: string, at: int}>}|null
     */
    public function read(array $customers): ?array
    {
        if (blank(config('cashier.secret'))) {
            return null;
        }

        $stripe = Cashier::stripe();
        $deadline = microtime(true) + self::MAX_SECONDS;
        $payments = [];
        $refunds = [];
        $rows = 0;

        foreach (array_unique($customers) as $customer) {
            foreach ($stripe->charges->all(['customer' => $customer, 'limit' => 100])->autoPagingIterator() as $charge) {
                $this->guard(++$rows, $deadline);

                if ($charge->status === 'succeeded' && $charge->paid) {
                    $payments[] = ['customer' => $customer, 'cents' => (int) ($charge->amount_captured ?? $charge->amount), 'currency' => strtolower((string) $charge->currency), 'at' => (int) $charge->created];
                }

                if ((int) ($charge->amount_refunded ?? 0) <= 0) {
                    continue;
                }

                foreach ($stripe->refunds->all(['charge' => $charge->id, 'limit' => 100])->autoPagingIterator() as $refund) {
                    $this->guard(++$rows, $deadline);

                    if ($refund->status === 'succeeded') {
                        $refunds[] = ['customer' => $customer, 'cents' => (int) $refund->amount, 'currency' => strtolower((string) $refund->currency), 'at' => (int) $refund->created];
                    }
                }
            }
        }

        return ['payments' => $payments, 'refunds' => $refunds];
    }

    private function guard(int $rows, float $deadline): void
    {
        if ($rows > self::MAX_ROWS || microtime(true) > $deadline) {
            throw new RuntimeException('This install\'s customers have more charges and refunds at Stripe than the report reads in one go.');
        }
    }
}
