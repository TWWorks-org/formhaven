<?php

namespace App\Mail;

use App\Models\FormClaim;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * Magic link to activate a reserved form in one click (sign in or create a verified account and switch it on).
 * Sent straight away, not queued: the person is waiting for it on the claim page.
 */
class ClaimActivationLink extends Mailable
{
    use Queueable, SerializesModels;

    public const MINUTES = 30;

    public function __construct(public FormClaim $claim, public string $url) {}

    public function envelope(): Envelope
    {
        $name = Str::limit(trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', $this->claim->name)), 80);

        return new Envelope(subject: 'Activate "'.$name.'" on FormHaven');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.claim-activation-link', text: 'mail.claim-activation-link-text', with: [
            'minutes' => self::MINUTES,
        ]);
    }
}
