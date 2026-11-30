<?php

namespace App\Console\Commands;

use App\Mail\FormQuiet;
use App\Models\Form;
use App\Support\FormAlert;
use App\Support\MailBudget;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Alerts once per quiet spell when a form that usually gets mail has had none for longer than
 * usual (Form::quietDays()): to the form's alert address when it has one, and by email to the
 * verified owner. quiet_alerted_at marks the spell as told; the form's next real message clears
 * it. A form whose owner nobody could reach this run (no alert address, and no email because of
 * the cap or the day's mail budget) stays unmarked, so the next run tries again.
 */
class SendQuietAlerts extends Command
{
    /** Emails a run; the mail quota is shared with other sites. Alert addresses are not capped. */
    public const MAX_EMAILS_PER_RUN = 100;

    protected $signature = 'alerts:quiet {--dry-run : Count what would go out, send nothing}';

    protected $description = 'Alert owners once when a form has gone quiet';

    public function handle(): int
    {
        $alerts = $emails = $overCap = $leftForNextRun = 0;
        $dry = (bool) $this->option('dry-run');

        Form::query()
            ->with('user')
            ->whereNull('quiet_alerted_at')
            ->where('messages_total', '>=', Form::QUIET_MIN_MESSAGES)
            // Nothing quieter than this can be quiet yet; quietDays() decides the rest per form.
            ->where('last_message_at', '<', now()->subDays(Form::QUIET_MIN_DAYS))
            // By id, not by offset: marking a form drops it from this query while it runs.
            ->lazyById(200)
            ->each(function (Form $form) use ($dry, &$alerts, &$emails, &$overCap, &$leftForNextRun) {
                // Null for a form within its usual gap and for a paused form or an owner with no plan.
                if (! $days = $form->quietDays()) {
                    return;
                }

                $owner = $form->user;
                $toUrl = filled($form->alert_url);
                $toMail = $owner->hasVerifiedEmail() && $owner->plan() !== null;

                // The run's cap, then the day's summary mail budget (config mail.budget.summaries_per_day).
                if ($toMail && ($emails >= self::MAX_EMAILS_PER_RUN || (! $dry && ! MailBudget::tryTake(MailBudget::SUMMARIES)))) {
                    $toMail = false;
                    $overCap++;
                    $leftForNextRun += (int) ! $toUrl;
                }

                if (! $toUrl && ! $toMail) {
                    return;
                }

                $alerts += (int) $toUrl;
                $emails += (int) $toMail;

                if ($dry) {
                    return;
                }

                $form->forceFill(['quiet_alerted_at' => now()])->save();

                if ($toUrl) {
                    FormAlert::quiet($form, $days);
                }

                if ($toMail) {
                    Mail::to($owner->email)->queue(new FormQuiet(
                        formName: $form->name,
                        formUrl: route('forms.show', $form),
                        endpoint: $form->endpoint(),
                        days: $days,
                        usualGap: $form->typicalGap(),
                    ));
                }
            });

        $verb = $dry ? 'Would send' : 'Queued';
        $this->info("{$verb} {$emails} quiet emails and {$alerts} alerts to alert addresses.".($overCap ? " {$overCap} emails over the cap (".self::MAX_EMAILS_PER_RUN.' a run, '.MailBudget::limit(MailBudget::SUMMARIES)." summary emails a day): {$leftForNextRun} of those forms had no alert address and wait for the next run." : ''));

        if ($overCap) {
            Log::warning('Quiet alerts over the cap', ['over' => $overCap, 'left' => $leftForNextRun, 'cap' => self::MAX_EMAILS_PER_RUN]);
        }

        return self::SUCCESS;
    }
}
