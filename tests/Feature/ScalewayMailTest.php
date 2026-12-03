<?php

namespace Tests\Feature;

use App\Mail\DeliveryRefused;
use App\Mail\SubmissionReceived;
use App\Models\Form;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ScalewayMailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mail.default' => 'scaleway',
            'mail.from.address' => 'hello@forms.example.test',
            'mail.from.name' => 'FormHaven',
            'services.scaleway_tem.project_id' => 'proj-123',
            'services.scaleway_tem.secret_key' => 'sec-tok',
            'services.scaleway_tem.region' => 'fr-par',
        ]);
    }

    private function submission()
    {
        $form = Form::factory()->create(['name' => 'Contact']);

        return $form->submissions()->create(['data' => ['email' => 'anna@example.org', 'message' => 'Hoi']]);
    }

    public function test_a_submission_email_goes_out_with_the_visitor_as_reply_to(): void
    {
        Http::fake(['api.scaleway.com/*' => Http::response(['emails' => [['id' => '1', 'status' => 'new', 'rcpt_to' => 'owner@example.org']]])]);
        $submission = $this->submission();

        Mail::to($submission->form->user->email)->send(new SubmissionReceived($submission));

        Http::assertSent(function (Request $request) use ($submission) {
            return str_contains($request->url(), '/transactional-email/v1alpha1/regions/fr-par/emails')
                && $request->hasHeader('X-Auth-Token', 'sec-tok')
                && $request['project_id'] === 'proj-123'
                && $request['from']['email'] === 'hello@forms.example.test'
                && $request['from']['name'] === 'Contact via FormHaven'
                && $request['to'][0]['email'] === $submission->form->user->email
                && in_array(['key' => 'Reply-To', 'value' => 'anna@example.org'], $request['additional_headers'], true)
                && str_contains($request['html'], 'Hoi');
        });
    }

    public function test_a_clients_copy_sends_the_unsubscribe_headers(): void
    {
        Http::fake(['api.scaleway.com/*' => Http::response(['emails' => [['id' => '1', 'status' => 'new']]])]);
        $submission = $this->submission();
        $client = $submission->form->recipients()->create(['email' => 'client@bakery.example']);

        Mail::to($client->email)->send(new SubmissionReceived($submission, $client));

        Http::assertSent(function (Request $request) use ($client) {
            $headers = $request['additional_headers'] ?? [];

            return in_array(['key' => 'List-Unsubscribe', 'value' => '<'.$client->stopUrl().'>'], $headers, true)
                && in_array(['key' => 'List-Unsubscribe-Post', 'value' => 'List-Unsubscribe=One-Click'], $headers, true);
        });
    }

    public function test_an_account_name_cannot_smuggle_an_address_into_the_from_name(): void
    {
        Http::fake(['api.scaleway.com/*' => Http::response(['emails' => [['id' => '1', 'status' => 'new']]])]);
        $submission = $this->submission();
        $submission->form->user->forceFill(['name' => "Evil <boss@bank.example>, \"x\"\nBcc: a@b.example"])->save();
        $client = $submission->form->recipients()->create(['email' => 'client@bakery.example']);

        Mail::to($client->email)->send(new SubmissionReceived($submission->fresh(), $client));

        Http::assertSent(fn (Request $request) => $request['from']['email'] === 'hello@forms.example.test'
            && ! str_contains($request['from']['name'], '<')
            && ! str_contains($request['from']['name'], "\n"));
    }

    public function test_a_blocked_or_bounced_email_throws_delivery_refused(): void
    {
        Http::fake(['api.scaleway.com/*' => Http::sequence()
            ->push(['emails' => [['id' => '1', 'status' => 'blocked', 'rcpt_to' => 'owner@example.org', 'status_details' => 'blocklisted']]])
            ->push(['emails' => [['id' => '2', 'status' => 'bounced', 'rcpt_to' => 'owner@example.org', 'status_details' => 'mailbox not found']]])
            ->push(['message' => 'Unauthorized', 'type' => 'denied_authentication'], 403)]);

        try {
            Mail::to('owner@example.org')->send(new SubmissionReceived($this->submission()));
            $this->fail('Expected DeliveryRefused for blocked status');
        } catch (DeliveryRefused $e) {
            $this->assertSame(DeliveryRefused::SUPPRESSED, $e->kind);
        }

        try {
            Mail::to('owner@example.org')->send(new SubmissionReceived($this->submission()));
            $this->fail('Expected DeliveryRefused for bounced status');
        } catch (DeliveryRefused $e) {
            $this->assertSame(DeliveryRefused::BOUNCED, $e->kind);
        }

        try {
            Mail::to('owner@example.org')->send(new SubmissionReceived($this->submission()));
            $this->fail('Expected TransportException for 403');
        } catch (TransportException $e) {
            $this->assertNotInstanceOf(DeliveryRefused::class, $e);
            $this->assertStringContainsString('HTTP 403', $e->getMessage());
        }
    }
}
