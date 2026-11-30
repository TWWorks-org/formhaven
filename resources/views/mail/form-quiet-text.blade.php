{{-- Plain text: printed raw on purpose, since HTML escaping would turn a link's & into &amp; and break it. --}}
{!! $formName !!}

No messages for {!! $days !!} days

{!! $formName !!} usually gets a message every {!! $usualGap !!}. The last one came {!! $days !!} days ago. Spam and tests from the dashboard do not count.

That can be a slow week. It can also mean the form on the site no longer reaches us, for example after the site was rebuilt or moved.

What to check:

- The site is up and the page with the form loads.
- The form still posts to {!! $endpoint !!}
- Send a message through the form on the site itself and see that it shows up in your dashboard.

Open {!! $formName !!}: {!! $formUrl !!}

--
We send this once each time a form goes quiet. Its next message ends the quiet spell.
