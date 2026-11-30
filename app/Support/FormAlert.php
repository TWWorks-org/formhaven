<?php

namespace App\Support;

use App\Jobs\DeliverAlert;
use App\Models\DeliveryFailure;
use App\Models\Form;

/**
 * Alerts to a form's alert address, a channel besides email: when the email that failed is the
 * owner's own, email cannot tell them. Each body says what happened and what to do, in the same
 * sentences the dashboard and the API use, and never carries anything a visitor wrote. It names
 * the address that failed, as the alert email to the owner does.
 *
 * Body: {"event", "test", "form": {"id", "name"}, "message", "fix", "dashboard_url", "sent_at"},
 * plus "address", "own_address", "confirmation" and "waiting" for delivery.failed, and
 * "days_quiet" and "usual_gap" for form.quiet.
 */
class FormAlert
{
    public const DELIVERY_FAILED = 'delivery.failed';

    public const FORM_QUIET = 'form.quiet';

    /** An email to one of the form's addresses did not arrive. $waiting: the messages for that address waiting in the dashboard. */
    public static function deliveryFailed(DeliveryFailure $failure, int $waiting): void
    {
        $form = $failure->form;

        if (! $form->alert_url) {
            return;
        }

        $confirmation = $failure->submission_id === null;
        $own = $failure->isOwners();

        $message = match (true) {
            $confirmation => 'The confirmation email to '.$failure->email.' did not arrive. '.$failure->explain().' Until the address confirms, it gets no messages from this form.',
            $own => 'A message did not reach your own address, '.$failure->email.'. '.$failure->explain().' The message is saved in your dashboard, so nothing is lost.',
            default => 'A message did not reach '.$failure->email.'. '.$failure->explain().' The message is saved in your dashboard, so nothing is lost.',
        };

        self::send($form, self::body($form, self::DELIVERY_FAILED, $message, $confirmation ? Form::CONFIRMATION_FIX : $failure->fix(), [
            'address' => $failure->email,
            'own_address' => $own,
            'confirmation' => $confirmation,
            'waiting' => $waiting,
        ]));
    }

    /** The form went quiet: no real message for $days days, unusual for it. */
    public static function quiet(Form $form, int $days): void
    {
        if (! $form->alert_url) {
            return;
        }

        $problem = $form->quietProblem($days);

        self::send($form, self::body($form, self::FORM_QUIET, $problem['message'], $problem['fix'], [
            'days_quiet' => $days,
            'usual_gap' => $form->typicalGap(),
        ]));
    }

    /** The dashboard's test alert: the shape of a quiet alert, with "test": true. */
    public static function testBody(Form $form): string
    {
        return self::body($form, self::FORM_QUIET, 'This is a test alert from your FormHaven dashboard. Real alerts come here when an email from this form did not arrive or the form goes quiet.', 'Nothing to do: the alert address works.', [
            'days_quiet' => null,
            'usual_gap' => null,
        ], test: true);
    }

    private static function body(Form $form, string $event, string $message, string $fix, array $extra, bool $test = false): string
    {
        return json_encode([
            'event' => $event,
            'test' => $test,
            'form' => ['id' => $form->public_id, 'name' => $form->name],
            'message' => $message,
            'fix' => $fix,
            'dashboard_url' => route('forms.show', $form),
            'sent_at' => now()->toIso8601String(),
            ...$extra,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    private static function send(Form $form, string $body): void
    {
        // An alert problem is reported, never allowed to stop the email alert that follows it.
        try {
            DeliverAlert::dispatch($form->id, $body);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
