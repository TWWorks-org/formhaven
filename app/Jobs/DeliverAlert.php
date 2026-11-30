<?php

namespace App\Jobs;

use App\Models\Form;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One alert to the form's alert address, retried with backoff like a webhook. The body is built
 * when the alert is raised and carries no visitor answers. Like DeliverWebhook it never ends in
 * failed_jobs: the last attempt records the failure on the form for its page and stops.
 */
class DeliverAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> seconds between attempts: about 37 minutes in total */
    public array $backoff = [10, 60, 300, 1800];

    public function __construct(public int $formId, public string $body) {}

    public function handle(): void
    {
        $form = Form::find($this->formId);

        if (! $form?->alert_url || $form->deliverAlert($this->body)) {
            return;
        }

        if ($this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 1800);
        }
    }
}
