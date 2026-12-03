<?php

namespace App\Mail;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;
use Throwable;

/**
 * Send through Scaleway Transactional Email (TEM) over its HTTPS REST API in the EU (fr-par).
 *
 * Sending over HTTPS port 443 works on every host even when outbound SMTP ports (25, 465) are
 * blocked by default, and returns structured JSON errors for queue retries and refusal tracking.
 */
class ScalewayTransport extends AbstractTransport
{
    private const ENDPOINT = 'https://api.scaleway.com/transactional-email/v1alpha1/regions/%s/emails';

    private const TIMEOUT_SECONDS = 15;

    /** One-click unsubscribe (RFC 8058) on a client's copy. */
    private const PASSED_HEADERS = ['List-Unsubscribe', 'List-Unsubscribe-Post'];

    public function __construct(
        private readonly string $projectId,
        private readonly string $secretKey,
        private readonly string $region = 'fr-par',
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());

        $from = $email->getFrom()[0] ?? null;

        if ($from === null) {
            throw new TransportException('Scaleway TEM: the message has no From address.');
        }

        $recipients = array_map(
            fn (Address $address): array => $this->addressObject($address),
            $email->getTo(),
        );

        if ($recipients === []) {
            throw new TransportException('Scaleway TEM: the message has no To address.');
        }

        $additionalHeaders = [];

        $replyTo = $email->getReplyTo()[0] ?? null;
        if ($replyTo !== null) {
            $additionalHeaders[] = [
                'key' => 'Reply-To',
                'value' => $replyTo->getAddress(),
            ];
        }

        foreach (self::PASSED_HEADERS as $name) {
            if ($header = $email->getHeaders()->get($name)) {
                $additionalHeaders[] = [
                    'key' => $name,
                    'value' => $header->getBodyAsString(),
                ];
            }
        }

        $payload = array_filter([
            'project_id' => $this->projectId,
            'from' => $this->addressObject($from),
            'to' => $recipients,
            'subject' => (string) $email->getSubject(),
            'html' => $this->body($email->getHtmlBody()),
            'text' => $this->body($email->getTextBody()),
            'additional_headers' => $additionalHeaders ?: null,
        ], fn ($value) => $value !== null);

        try {
            $response = Http::withHeaders(['X-Auth-Token' => $this->secretKey])
                ->timeout(self::TIMEOUT_SECONDS)
                ->asJson()
                ->post(sprintf(self::ENDPOINT, $this->region), $payload);
        } catch (Throwable $e) {
            throw new TransportException(
                'Scaleway TEM: request failed before a response. '.$e->getMessage(),
                0,
                $e,
            );
        }

        if ($response->failed()) {
            $error = $this->errorText($response->json(), $response->body());
            $msg = sprintf('Scaleway TEM returned HTTP %d: %s', $response->status(), $error);

            if (preg_match('/blocklist|blacklist|suppress/i', $error)) {
                throw new DeliveryRefused($msg, DeliveryRefused::SUPPRESSED);
            }

            if (preg_match('/bounce/i', $error)) {
                throw new DeliveryRefused($msg, DeliveryRefused::BOUNCED);
            }

            throw new TransportException($msg);
        }

        $emails = $response->json('emails');
        if (! is_array($emails) || $emails === []) {
            throw new TransportException('Scaleway TEM returned no email records: '.$response->body());
        }

        foreach ($emails as $record) {
            $status = (string) ($record['status'] ?? '');
            $rcpt = (string) ($record['rcpt_to'] ?? '');
            $details = (string) ($record['status_details'] ?? '');

            if ($status === 'blocked') {
                throw new DeliveryRefused(
                    trim("Scaleway TEM blocked {$rcpt}: {$details}"),
                    DeliveryRefused::SUPPRESSED,
                );
            }

            if ($status === 'bounced') {
                throw new DeliveryRefused(
                    trim("Scaleway TEM bounced {$rcpt}: {$details}"),
                    DeliveryRefused::BOUNCED,
                );
            }

            if (in_array($status, ['failed', 'canceled'], true)) {
                throw new TransportException(
                    trim("Scaleway TEM {$status} for {$rcpt}: {$details}"),
                );
            }
        }
    }

    /** @return array{email: string, name?: string} */
    private function addressObject(Address $address): array
    {
        $cleanName = trim((string) preg_replace('/[\r\n<>"]+/', ' ', $address->getName()));
        $cleanName = trim((string) preg_replace('/\s+/', ' ', $cleanName));

        $result = ['email' => $address->getAddress()];
        if ($cleanName !== '') {
            $result['name'] = $cleanName;
        }

        return $result;
    }

    private function body(mixed $body): ?string
    {
        if ($body === null) {
            return null;
        }

        if (is_resource($body)) {
            $contents = stream_get_contents($body);

            return $contents === false ? null : $contents;
        }

        return (string) $body;
    }

    /** @param array<string, mixed>|null $json */
    private function errorText(?array $json, string $fallback): string
    {
        if (is_array($json) && isset($json['message']) && is_string($json['message'])) {
            $parts = [$json['message']];
            if (isset($json['type']) && is_string($json['type'])) {
                $parts[] = '('.$json['type'].')';
            }

            return implode(' ', $parts);
        }

        return $fallback === '' ? '(no error body)' : $fallback;
    }

    public function __toString(): string
    {
        return 'scaleway+api://api.scaleway.com/'.$this->region;
    }
}
