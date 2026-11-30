<?php

namespace Tests\Feature;

use App\Models\Form;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The signed-in feedback page: a plain form that posts to the operator's own form on this install, with the account's address. */
class FeedbackFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['formhaven.feedback_form' => 'fbtest00000000001']);
    }

    private function formHtml(string $html): string
    {
        $this->assertSame(1, preg_match('/<form method="POST" action="'.preg_quote(url('/f/fbtest00000000001'), '/').'".*?<\/form>/s', $html, $form));

        return $form[0];
    }

    public function test_the_page_needs_sign_in(): void
    {
        $this->get('/feedback')->assertRedirect(route('login'));
    }

    public function test_the_form_posts_to_the_feedback_form_with_the_accounts_email(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'sam@carter-studio.example']));

        $page = $this->get('/feedback')->assertOk()
            ->assertSee('We read every message.')
            ->assertSee('We use the email only to reply.')
            // No promise to write back when a request ships: individual follow-up is not offered.
            ->assertDontSee('ships');
        $form = $this->formHtml($page->getContent());

        preg_match_all('/<(?:input|textarea)[^>]*\bname="([^"]+)"/', $form, $names);
        $this->assertSame(['email', '_subject', '_next', '_gotcha', 'message'], $names[1]);

        $this->assertStringContainsString('<input type="hidden" name="email" value="sam@carter-studio.example">', $form);
        $this->assertMatchesRegularExpression('/<textarea(?=[^>]*\bname="message")(?=[^>]*\brequired)[^>]*>/', $form);
        $this->assertStringContainsString('<input type="hidden" name="_subject" value="FormHaven feedback">', $form);
        $this->assertStringContainsString('<input type="hidden" name="_next" value="'.url('/feedback').'?sent=1">', $form);
        $this->assertMatchesRegularExpression('/<input type="text" name="_gotcha" hidden tabindex="-1"/', $form);
        $this->assertStringNotContainsString('name="_token"', $form);
        $this->assertStringContainsString('href="'.route('legal', 'privacy').'"', $form);
    }

    public function test_opened_from_a_form_it_names_that_form_but_never_someone_elses(): void
    {
        $user = User::factory()->create();
        $mine = Form::factory()->for($user)->create(['name' => 'Studio contact']);
        $theirs = Form::factory()->create(['name' => 'Other contact']);
        $this->actingAs($user);

        $form = $this->formHtml($this->get('/feedback?form='.$mine->id)->assertOk()->getContent());
        $this->assertStringContainsString('<input type="hidden" name="form" value="Studio contact ('.$mine->public_id.')">', $form);

        $other = $this->get('/feedback?form='.$theirs->id)->assertOk()->getContent();
        $this->assertStringNotContainsString('name="form"', $this->formHtml($other));
        $this->assertStringNotContainsString('Other contact', $other);

        // The menu on a form's page links here with that form.
        $this->get(route('forms.show', $mine))->assertOk()->assertSee(route('feedback', ['form' => $mine->id]), false);
    }

    public function test_coming_back_shows_the_thank_you_note_and_the_menu_links_feedback(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'sam@carter-studio.example']));

        $this->get('/feedback?sent=1')
            ->assertOk()
            ->assertSee('Thanks, your feedback is in')
            ->assertSee('If it needs an answer, it goes to sam@carter-studio.example.')
            ->assertDontSee('ships')
            ->assertDontSee('/f/fbtest00000000001', false);

        $this->get('/forms')->assertOk()->assertSee('href="'.route('feedback').'"', false)->assertSee('Send feedback');
    }

    public function test_without_a_configured_form_there_is_no_page_and_no_link(): void
    {
        config(['formhaven.feedback_form' => null]);
        $this->actingAs(User::factory()->create());

        $this->get('/feedback')->assertNotFound();
        $this->get('/forms')->assertOk()->assertDontSee('Send feedback');
    }

    public function test_a_sent_message_is_stored_with_the_accounts_address_and_lands_on_the_sent_state(): void
    {
        $owner = User::factory()->create();
        $inbox = Form::factory()->for($owner)->create(['name' => 'Feedback', 'site_url' => url('/')]);
        config(['formhaven.feedback_form' => $inbox->public_id]);

        $this->post(route('submit', $inbox->public_id), [
            'email' => 'sam@carter-studio.example',
            '_subject' => 'FormHaven feedback',
            '_next' => route('feedback', ['sent' => 1]),
            '_gotcha' => '',
            'message' => 'I miss a CSV import.',
        ])->assertRedirect(route('feedback', ['sent' => 1]));

        $submission = $inbox->submissions()->sole();
        $this->assertFalse((bool) $submission->spam);
        $this->assertStringContainsString('sam@carter-studio.example', json_encode($submission->data));
        $this->assertStringContainsString('I miss a CSV import.', json_encode($submission->data));
    }
}
