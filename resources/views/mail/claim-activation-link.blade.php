{{-- The form name and website are supplied on POST /api/v1/start, so they go through $md and never become a link or image. --}}
@php($md = fn ($text) => \App\Support\MarkdownText::escape(str_replace(["\r\n", "\n", '|'], [' ', ' ', '/'], (string) $text)))
<x-mail::message>
# Activate "{{ $md($claim->name) }}"

Open this link to switch on your form{{ $claim->site_url ? ' for '.$md(parse_url($claim->site_url, PHP_URL_HOST) ?: $claim->site_url) : '' }} on FormHaven. It signs you in (or creates your account if you are new) and activates the form in one step.

<x-mail::button :url="$url">
Activate this form
</x-mail::button>

This link works for {{ $minutes }} minutes. If you did not ask to activate "{{ $md($claim->name) }}", ignore this email: nothing happens and no account is made.
</x-mail::message>
