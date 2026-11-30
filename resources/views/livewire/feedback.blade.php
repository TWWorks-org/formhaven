<?php

use App\Models\Form;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/*
 * Feedback from a signed-in account. A plain HTML form that posts to the operator's own form on
 * this same install (config formhaven.feedback_form), so it goes through the endpoint every
 * customer's form uses. No Livewire action and no CSRF token: the endpoint takes neither.
 * The account's address goes along as `email`, which the endpoint sets Reply-To from, and
 * _next brings the browser back here with ?sent=1.
 */
new #[Title('Feedback')] class extends Component {
    public bool $sent = false;

    public ?string $formId = null;

    /** The form the account was looking at when it opened this page (?form=<id>), only when it owns it. */
    public ?string $about = null;

    public function mount(): void
    {
        $this->formId = filled(config('formhaven.feedback_form')) ? (string) config('formhaven.feedback_form') : null;
        abort_if($this->formId === null, 404);

        $this->sent = request()->query('sent') === '1';

        $form = is_numeric(request()->query('form')) ? Auth::user()->forms()->find((int) request()->query('form')) : null;
        $this->about = $form instanceof Form ? $form->name.' ('.$form->public_id.')' : null;
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Feedback</flux:heading>
        <flux:subheading>Tell us what got in your way, or what you miss. We read every message.</flux:subheading>
    </div>

    <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900" aria-labelledby="feedback-h">
        @if ($sent)
            <div class="flex flex-col gap-2 p-5 text-sm" role="status" data-feedback-sent>
                <flux:heading size="md" level="2" id="feedback-h">Thanks, your feedback is in</flux:heading>
                <p class="text-zinc-600 dark:text-zinc-400">If it needs an answer, it goes to {{ auth()->user()->email }}.</p>
                <p><a href="{{ route('feedback') }}" class="font-medium underline underline-offset-4" wire:navigate>Send more feedback</a></p>
            </div>
        @else
            <form method="POST" action="{{ route('submit', $formId) }}" class="flex flex-col gap-4 p-5">
                <flux:heading size="md" level="2" id="feedback-h" class="sr-only">Your feedback</flux:heading>
                <input type="hidden" name="email" value="{{ auth()->user()->email }}">
                <input type="hidden" name="_subject" value="FormHaven feedback">
                <input type="hidden" name="_next" value="{{ route('feedback', ['sent' => 1]) }}">
                @if ($about)
                    <input type="hidden" name="form" value="{{ $about }}">
                @endif
                <input type="text" name="_gotcha" hidden tabindex="-1" autocomplete="off">

                <div class="sm:max-w-3xl">
                    <flux:textarea name="message" label="What got in your way, or what do you miss?" rows="6" maxlength="5000" required />
                </div>
                @if ($about)
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">Sent about your form {{ $about }}.</p>
                @endif

                <p class="max-w-3xl text-sm text-zinc-600 dark:text-zinc-400">Sent with your account address, {{ auth()->user()->email }}. We use the email only to reply. See the <a href="{{ route('legal', 'privacy') }}" class="font-medium underline underline-offset-4">privacy policy</a>.</p>
                <div><flux:button type="submit" variant="primary">Send feedback</flux:button></div>
            </form>
        @endif
    </section>
</div>
