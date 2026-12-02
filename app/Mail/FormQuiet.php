<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * Tells the owner a form has had no real message for longer than usual, once per quiet spell
 * (alerts:quiet). Built from plain values, like DeliveryProblem, so a form deleted before the
 * queue gets here cannot fail the job.
 */
class FormQuiet extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $formName,
        public string $formUrl,
        public string $endpoint,
        public int $days,
        public string $usualGap,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'No messages from '.$this->clean($this->formName).' for '.$this->days.' days');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.form-quiet', text: 'mail.form-quiet-text');
    }

    /** The form name is typed by a person and goes into a header. */
    private function clean(string $text): string
    {
        return Str::limit(trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', $text)), 80);
    }
}
