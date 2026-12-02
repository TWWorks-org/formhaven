@php($taken = $taken ?? false)
<x-layouts.site title="Activate your form: FormHaven" description="Switch on the contact form your AI agent set up with FormHaven.">
    <section class="max-w-2xl pt-10">
    @if ($expired ?? false)
        <h1 class="text-3xl font-semibold tracking-tight">This activation link has expired</h1>
        <p class="mt-3 text-zinc-600">Links work for {{ \App\Models\FormClaim::DAYS }} days and only until the form is switched on. Ask your agent to start the form again, and it gets you a new link.</p>
    @elseif ($magicExpired ?? false)
        <h1 class="text-3xl font-semibold tracking-tight">This activation link has expired or is invalid</h1>
        <p class="mt-3 text-zinc-600">Email activation links work for {{ \App\Mail\ClaimActivationLink::MINUTES }} minutes. Request a new link on the form's activation page if it has not expired.</p>
        @if ($token)
            <a href="{{ route('claim.show', $token) }}" class="mt-6 inline-block rounded-lg bg-zinc-900 px-5 py-3 font-medium text-white">Request a new link</a>
        @endif
    @else
        <p class="text-sm font-medium tracking-wide text-zinc-600 uppercase">Set up by your agent</p>
        <h1 class="mt-3 text-3xl font-semibold tracking-tight">{{ ($activated ?? false) ? 'Your form is active' : ($taken ? 'This form is already active' : 'Activate "'.$claim->name.'"') }}</h1>

        @if ($activated ?? false)
            <p class="mt-3 text-zinc-600">"{{ $claim->name }}" now stores every message it gets, and your agent can finish the setup with the key it holds. Confirm your email address with the link we sent you. From then on, messages are emailed to you and you can read them in your dashboard.</p>
            <a href="{{ route('verification.notice') }}" class="mt-6 inline-block rounded-lg bg-zinc-900 px-5 py-3 font-medium text-white">Confirm my email address</a>
        @elseif ($taken)
            <p class="mt-3 text-zinc-600">Someone has already activated this form on their FormHaven account. If that was you, log in with that account to see it.</p>
            @guest
                <a href="{{ route('login') }}" class="mt-6 inline-block rounded-lg bg-zinc-900 px-5 py-3 font-medium text-white">Log in</a>
            @endguest
        @elseif ($magicConfirm ?? false)
            <p class="mt-3 text-zinc-600">Press the button below to sign in as <span class="font-medium text-zinc-900">{{ $magicEmail }}</span> and switch on "{{ $claim->name }}".</p>
            <form action="{{ $magicAction }}" method="POST" class="mt-6 flex flex-col gap-3">
                @csrf
                <button type="submit" class="self-start rounded-lg bg-zinc-900 px-5 py-3 font-medium text-white">Confirm and activate this form</button>
            </form>
        @else
            <p class="mt-3 text-zinc-600">Your agent reserved a form address{{ $claim->site_url ? ' for '.parse_url($claim->site_url, PHP_URL_HOST) : '' }} and put it in your site. It accepts nothing until you switch it on. After that, every message is stored {{ \App\Support\Mode::hosted() ? 'on our servers' : 'on this install' }}{{ \App\Support\Operator::storageCountry() ? ' in '.\App\Support\Operator::storageCountry() : '' }}, filtered for spam and emailed to you. Your agent finishes the setup with the key it holds.</p>

            <dl class="mt-6 grid gap-2 rounded-xl border border-zinc-200 p-5 text-sm sm:grid-cols-[10rem_1fr]">
                <dt class="text-zinc-600">Form address</dt>
                <dd class="font-mono break-all">{{ route('submit', $claim->public_id) }}</dd>
                @if ($claim->client)
                    <dt class="text-zinc-600">The agent called itself</dt>
                    <dd class="break-all">{{ $claim->client }}</dd>
                @endif
                @if ($claim->site_url)
                    <dt class="text-zinc-600">Website</dt>
                    <dd class="break-all">{{ $claim->site_url }}</dd>
                @endif
                <dt class="text-zinc-600">Link valid until</dt>
                <dd>{{ $claim->expiresAt()->toFormattedDayDateString() }}</dd>
            </dl>

            @error('claim')
                <p class="mt-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">{{ $message }}@if (\App\Support\Mode::hosted()) <a href="{{ route('billing') }}" class="underline">Go to Billing</a>@endif</p>
            @enderror

            @auth
                @if (auth()->user()->hasVerifiedEmail())
                    <form action="{{ route('claim.store', $token) }}" method="POST" class="mt-8 flex flex-col gap-3">
                        @csrf
                        <button type="submit" class="self-start rounded-lg bg-zinc-900 px-5 py-3 font-medium text-white">Activate this form</button>
                        <p class="text-sm text-zinc-600">It goes on {{ auth()->user()->email }}'s account. Your agent's key reaches this form only, never your other forms, works for {{ config('sanctum.setup_key_days') }} days, and you can revoke it on the form's page.</p>
                    </form>
                @else
                    <div class="mt-8 flex flex-col gap-3" data-verify-first>
                        <p class="font-medium">First confirm your email address</p>
                        <p class="text-sm text-zinc-600">We sent a link to {{ auth()->user()->email }}. Press it, and you come back to this page to press Activate. This page works until {{ $claim->expiresAt()->toFormattedDayDateString() }}.</p>
                        <a href="{{ route('verification.notice') }}" class="self-start rounded-lg bg-zinc-900 px-5 py-3 font-medium text-white">Confirm my email address</a>
                    </div>
                @endif
            @else
                <div class="mt-8 flex flex-col gap-5">
                    <p class="font-medium">Switch it on with one step</p>

                    @if (session('claim_email_sent'))
                        <p class="rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-900" role="status">Check your inbox: we sent an activation link to <span class="font-medium">{{ session('claim_email_sent') }}</span>.</p>
                    @endif

                    @if (\App\Http\Controllers\GoogleLoginController::enabled())
                        <div class="flex flex-col gap-2">
                            <a href="{{ route('google.redirect', ['claim' => $token]) }}" class="inline-flex items-center justify-center gap-3 self-start rounded-lg bg-zinc-900 px-5 py-3 text-sm font-medium text-white hover:bg-zinc-800">
                                <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
                                Continue with Google &amp; activate
                            </a>
                            @if (\App\Support\Mode::hosted())
                                <p class="text-xs text-zinc-500">A new account made with Google accepts our <a href="{{ route('legal', 'terms') }}" target="_blank" class="underline">terms</a> and <a href="{{ route('legal', 'dpa') }}" target="_blank" class="underline">data processing agreement</a>. See our <a href="{{ route('legal', 'privacy') }}" target="_blank" class="underline">privacy policy</a>.</p>
                            @endif
                        </div>

                        <div class="flex items-center gap-3 text-xs text-zinc-500" aria-hidden="true">
                            <span class="h-px flex-1 bg-zinc-200"></span>or use your email<span class="h-px flex-1 bg-zinc-200"></span>
                        </div>
                    @endif

                    <form action="{{ route('claim.email', $token) }}" method="POST" class="flex flex-col gap-4">
                        @csrf
                        <label class="flex flex-col gap-1.5 text-sm font-medium">Email address
                            <input type="email" name="email" value="{{ old('email') }}" required autocomplete="email" placeholder="you@example.com" class="rounded-lg border border-zinc-300 bg-white px-3.5 py-3 text-base font-normal">
                        </label>
                        @error('email')<p class="-mt-2 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror

                        @if (\App\Support\Mode::hosted())
                            <div class="flex flex-col gap-1">
                                <label class="flex items-start gap-3 text-sm">
                                    <input type="checkbox" name="terms" value="1" @checked(old('terms')) class="mt-1">
                                    <span>I accept the terms of service and the data processing agreement, and have read the privacy policy.</span>
                                </label>
                                <p class="pl-6 text-sm text-zinc-500">Read the <a href="{{ route('legal', 'terms') }}" target="_blank" class="underline">terms</a>, <a href="{{ route('legal', 'dpa') }}" target="_blank" class="underline">data processing agreement</a> and <a href="{{ route('legal', 'privacy') }}" target="_blank" class="underline">privacy policy</a>.</p>
                                @error('terms')<p class="text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                            </div>
                        @endif

                        <button type="submit" class="self-start rounded-lg bg-zinc-900 px-5 py-3 text-sm font-medium text-white hover:bg-zinc-800">Email me an activation link</button>
                    </form>

                    <p class="text-sm text-zinc-600">
                        Already have a password? <a href="{{ route('login') }}" class="font-medium text-zinc-900 underline">Log in</a>@if (\App\Support\Mode::registrationOpen()) or <a href="{{ route('register') }}" class="font-medium text-zinc-900 underline">Create an account</a>@endif.
                    </p>
                    @if (\App\Support\Mode::hosted())
                        <p class="text-sm text-zinc-600">New accounts get a {{ config('billing.trial_days') }}-day trial, no card needed.</p>
                    @endif
                </div>
            @endauth
        @endif
    @endif
    </section>
</x-layouts.site>
