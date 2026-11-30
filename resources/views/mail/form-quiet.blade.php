{{-- The form name is typed by a person, so it goes through $md and never becomes a link or image. --}}
@php($md = fn ($text) => \App\Support\MarkdownText::escape(str_replace(["\r\n", "\n", '|'], [' ', ' ', '/'], (string) $text)))
<x-mail::message>
<p class="muted">{{ $formName }}</p>

# No messages for {{ $days }} days

{{ $md($formName) }} usually gets a message every {{ $usualGap }}. The last one came {{ $days }} days ago. Spam and tests from the dashboard do not count.

That can be a slow week. It can also mean the form on the site no longer reaches us, for example after the site was rebuilt or moved.

**What to check:**

- The site is up and the page with the form loads.
- The form still posts to {{ $md($endpoint) }}
- Send a message through the form on the site itself and see that it shows up in your dashboard.

<x-mail::button :url="$formUrl">
Open {{ $md($formName) }}
</x-mail::button>

<p class="muted">We send this once each time a form goes quiet. Its next message ends the quiet spell.</p>
</x-mail::message>
