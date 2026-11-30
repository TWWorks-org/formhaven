<?php

namespace App\Actions;

use App\Mail\DeliveryProblem;
use App\Models\DeliveryFailure;
use App\Support\FormAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Tells the account owner that an email did not arrive, at most once a day per form and address,
 * so one closed mailbox on a busy form cannot flood them or eat the shared daily mail quota.
 * The form's alert address, when it has one, hears of every such failure under the same daily rule,
 * the owner's own address included. The owner's own address failing gets no email (mailing a dead
 * address again hurts the sending reputation): the alert address, the dashboard and the API show it.
 */
class ReportDeliveryFailure
{
    public function handle(DeliveryFailure $failure): void
    {
        $form = $failure->form;

        // Never the visitor's answers: only which form, what kind and what the provider said.
        Log::warning('Email not delivered', [
            'form' => $form->public_id,
            'kind' => $failure->kind,
            'owner_address' => $failure->isOwners(),
            'rehearsal' => (bool) $failure->rehearsal,
            // The provider names the address in its error ("permanently bounced: a@b.example"); logs need the reason, not the person.
            'error' => preg_replace('/[^\s<>,;:"]+@[^\s<>,;:"]+/', '[address]', $failure->error),
        ]);

        $owner = $form->user;

        // A rehearsal is asked for by the owner and limited per day on its own, so it always gets its
        // email. It shows the email path only: no client's inbox refused anything, so the alert address is left alone.
        if ($failure->rehearsal) {
            if ($owner->hasVerifiedEmail()) {
                Mail::to($owner->email)->queue($this->mail($failure, 1));
            }

            return;
        }

        if (! Cache::add('delivery-alert:'.$failure->form_id.':'.sha1($failure->email), 1, now()->addDay())) {
            return;
        }

        $waiting = $failure->submission_id === null
            ? 0
            : $form->deliveryFailures()->where('email', $failure->email)->whereNotNull('submission_id')->count();

        FormAlert::deliveryFailed($failure, $waiting);

        if ($failure->isOwners() || ! $owner->hasVerifiedEmail()) {
            return;
        }

        Mail::to($owner->email)->queue($this->mail($failure, $waiting));
    }

    private function mail(DeliveryFailure $failure, int $waiting): DeliveryProblem
    {
        $form = $failure->form;

        return new DeliveryProblem(
            formName: $form->name,
            formUrl: route('forms.show', $form),
            email: $failure->email,
            explain: $failure->explain(),
            fix: $failure->fix(),
            // A rehearsal waits with its one sample only: real failures for other addresses are never added to it.
            waiting: $failure->submission_id === null ? 0 : $waiting,
            confirmation: $failure->submission_id === null,
            rehearsal: (bool) $failure->rehearsal,
        );
    }
}
