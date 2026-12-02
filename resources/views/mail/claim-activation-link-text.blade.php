{{-- Plain text: printed raw on purpose, since HTML escaping would turn a link's & into &amp; and break it. --}}
Activate "{!! $claim->name !!}"

Open this link to switch on your form{!! $claim->site_url ? ' for '.(parse_url($claim->site_url, PHP_URL_HOST) ?: $claim->site_url) : '' !!} on FormHaven. It signs you in (or creates your account if you are new) and activates the form in one step.

Activate this form: {!! $url !!}

--
This link works for {!! $minutes !!} minutes. If you did not ask to activate "{!! $claim->name !!}", ignore this email: nothing happens and no account is made.
