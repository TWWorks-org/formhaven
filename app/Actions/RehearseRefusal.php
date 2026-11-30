<?php

namespace App\Actions;

use App\Mail\DeliveryRefused;
use App\Models\DeliveryFailure;
use App\Models\Form;
use App\Models\Submission;
use App\Support\MailBudget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * "Rehearse a refused message", for the dashboard and REST alike. A refusal is rare, so most
 * owners never see what happens when a client's inbox refuses a lead. This saves one sample
 * message, records it as refused by a client's address and sends the owner the real alert, so
 * they can watch the message wait and press Send again (RetryDeliveries sends it to them).
 *
 * The address is on a reserved domain that can never receive mail, and nothing is ever sent to
 * it. Both rows are flagged and hidden by the models' default scopes, so no count, bill, report,
 * webhook or list sees them. The rehearsal goes when its message is sent again, when the owner
 * removes it, or after a day (submissions:prune).
 */
class RehearseRefusal
{
    /** The .example top-level domain is reserved (RFC 2606) and never resolves, so no mail can reach it. */
    public const ADDRESS = 'client@rehearsal.example';

    public const PER_FORM_PER_DAY = 2;

    public const PER_ACCOUNT_PER_DAY = 5;

    /** Hours before submissions:prune removes a rehearsal nobody finished. */
    public const KEPT_HOURS = 24;

    /**
     * @throws ValidationException under the key "rehearsal": 422 when it cannot start, 429 at a daily limit
     */
    public function handle(Form $form): DeliveryFailure
    {
        $owner = $form->user;

        if (! $owner->hasVerifiedEmail()) {
            self::refuse('Verify your email address first: the rehearsal sends its alert there.');
        }

        if ($owner->plan() === null || ! $form->withinPlan()) {
            self::refuse('This form is paused, so it sends no emails and a rehearsal cannot run.');
        }

        if (self::openMessage($form)) {
            self::refuse('A rehearsal is already open on this form. Press Send again or remove it first.');
        }

        $formKey = 'rehearsal:form:'.$form->id;
        $accountKey = 'rehearsal:user:'.$owner->id;

        // Every rehearsal sends two real emails from a daily quota shared with every customer.
        if (RateLimiter::tooManyAttempts($formKey, self::PER_FORM_PER_DAY)) {
            self::refuse('You rehearsed '.self::PER_FORM_PER_DAY.' times on this form today. Try again in '.self::wait($formKey).'.', 429);
        }
        if (RateLimiter::tooManyAttempts($accountKey, self::PER_ACCOUNT_PER_DAY)) {
            self::refuse('You rehearsed '.self::PER_ACCOUNT_PER_DAY.' times on your account today. Try again in '.self::wait($accountKey).'.', 429);
        }

        // The alert is mail about this form, so it takes from the form's daily email limit.
        if ($held = MailBudget::takeForForm($form)) {
            self::refuse($held === DeliveryFailure::HELD_FORM
                ? 'This form has sent its '.MailBudget::perForm().' emails for today, so the rehearsal alert cannot go out. Try again after 00:00 UTC.'
                : 'FormHaven has sent all the emails it can today, so the rehearsal alert cannot go out. Try again after 00:00 UTC.', 429);
        }

        RateLimiter::hit($formKey, 86400);
        RateLimiter::hit($accountKey, 86400);

        $failure = DB::transaction(function () use ($form) {
            $submission = new Submission(['data' => [
                'name' => 'Rehearsal message',
                'message' => 'This is a rehearsal message you started from your FormHaven dashboard. No visitor sent it. It shows what happens when a client\'s inbox refuses a message.',
            ]]);
            $submission->forceFill(['rehearsal' => true, 'spam' => false, 'emails_pending' => 1]);
            $submission->form()->associate($form);
            $submission->save();

            $failure = new DeliveryFailure([
                'email' => self::ADDRESS,
                'kind' => DeliveryRefused::BOUNCED,
                'error' => 'Rehearsal started by the account owner. Nothing was sent to this address.',
            ]);
            $failure->forceFill(['rehearsal' => true]);
            $failure->form()->associate($form);
            $failure->submission()->associate($submission);
            $failure->save();

            return $failure;
        });

        // The same alert a real refusal sends, labelled as a rehearsal.
        app(ReportDeliveryFailure::class)->handle($failure->setRelation('form', $form));

        return $failure;
    }

    /** The owner's Remove: the message and its refusal go (the refusal cascades). */
    public function remove(Form $form): bool
    {
        return Submission::rehearsals()->where('form_id', $form->id)->delete() > 0;
    }

    /** The rehearsal message open on this form, with its refusal if Send again has not cleared it yet. */
    public static function openMessage(Form $form): ?Submission
    {
        return Submission::rehearsals()->where('form_id', $form->id)
            ->with(['deliveryFailures' => fn ($query) => $query->withoutGlobalScope(DeliveryFailure::NOT_REHEARSAL)])
            ->first();
    }

    /** The rehearsal refusal waiting on this form, with its message. */
    public static function openFailure(Form $form): ?DeliveryFailure
    {
        return DeliveryFailure::rehearsals()->where('form_id', $form->id)
            ->with(['submission' => fn ($query) => $query->withoutGlobalScope(Submission::NOT_REHEARSAL)])
            ->first();
    }

    /** The answer REST and the dashboard give once it started. */
    public static function summary(Form $form, bool $api = false): string
    {
        return 'Rehearsal started. The alert email a refused message gets is on its way to '.$form->user->email.'. '
            .($api
                ? 'The sample message waits on the form\'s page in the dashboard. POST /api/v1/forms/'.$form->public_id.'/deliveries/retry (Send again) sends it to '.$form->user->email.' and clears it.'
                : 'The sample message waits at the top of this page. Press Send again and it comes to you.');
    }

    private static function wait(string $key): string
    {
        $hours = (int) ceil(RateLimiter::availableIn($key) / 3600);

        return $hours.' '.($hours === 1 ? 'hour' : 'hours');
    }

    private static function refuse(string $message, int $status = 422): never
    {
        throw ValidationException::withMessages(['rehearsal' => $message])->status($status);
    }
}
