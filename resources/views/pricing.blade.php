@php($p = config('billing.per_form'))
@php($bill = \App\Support\Bill::class)
@php($one = $bill::format($p['monthly_eur']))
@php($lower = $bill::format($p['lower_monthly_eur']))
@php($from = $bill::firstLowerForm())
@php($trial = config('billing.trial_days'))
@php($grace = (int) round(config('billing.email_grace') * 100))
@php($country = trim(explode(',', config('legal.hosting.place.en'))[1]))
@php($free = 12 - $p['yearly_eur'] / $p['monthly_eur'])
@php($freeLower = 12 - $p['lower_yearly_eur'] / $p['lower_monthly_eur'])
@php($monthsFree = abs($free - round($free)) < 1e-9 && abs($free - $freeLower) < 1e-9 && $free >= 1 ? (int) round($free) : null)
@php($sampleCounts = [$p['min_forms'], $p['full_price_forms'], 25, 50, 100])
@php($eyebrow = 'font-mono text-xs tracking-[0.12em] text-zinc-600 uppercase')
@php($h2 = 'text-3xl leading-tight font-semibold tracking-tight sm:text-[2.375rem]')
{{-- Billing questions: [question, answer] pairs of plain text. The visible FAQ and its FAQPage schema both read this array.
     Inline @php( ) on purpose: a @php block in a file that also uses inline @php( ) swallows the lines between them. --}}
@php($faq = [
        ['Why per form?', 'Every account gets every feature, so the only fair difference is how much you use. You know how many client sites you run, so you can work out your bill before you start.'],
        ['My client will not pay for another subscription. Do they have to?', 'No. The forms are on your account and your bill. Your client confirms their address once, by a link we email them, and gets every message under your agency\'s name. Each client form adds '.$one.' to your bill, or '.$lower.' from the '.$from.' form, above the minimum of '.$p['min_forms'].' forms.'],
        ['What do I tell my client they are paying for?', 'The form check. Their messages are saved in '.$country.' and sent under your name, and you hear it when their inbox refuses one, with the message kept for Send again. Switch on their messages page and they get a weekly count with a link to the messages we keep for them.'],
        ['Why is there no free plan?', 'You get '.$trial.' days instead, with up to '.config('billing.trial_forms').' forms and no card. That is enough to build and launch a client site and see real messages arrive before you pay anything. During the trial, emails pause '.$grace.'% past the included submissions; once you subscribe they keep going, and each extra 1,000 costs '.$bill::format($p['extra_eur']).'.'],
        ['I have only one or two forms. What do I pay?', 'The minimum: '.$bill::format($bill::monthly($p['min_forms'])).' a month or '.$bill::format($bill::yearly($p['min_forms'])).' a year, the price of '.$p['min_forms'].' forms, with '.number_format($p['min_forms'] * $p['submissions']).' submissions a month included.'],
        ['I run a lot of client sites. Does it get cheaper?', 'Yes. The first '.$p['full_price_forms'].' forms are '.$one.' each a month. Every form from the '.$from.' is '.$lower.', and still includes '.number_format($p['submissions']).' submissions a month. 30 forms come to '.$bill::format($bill::monthly(30)).' a month, 100 forms to '.$bill::format($bill::monthly(100)).' a month.'],
        ['What if my agent creates forms?', 'Each form it creates adds '.$one.' to your monthly bill once you are past '.$p['min_forms'].', or '.$lower.' from the '.$from.' form, the same as one you create yourself. Your agent is told this, and you can delete any form from the dashboard.'],
        ['Can I cancel?', 'Cancel any time from the billing page. Your forms keep their addresses.'],
])
<x-layouts.site
    title="Pricing: {{ $one }} per form a month, {{ $lower }} from the {{ $from }} | FormHaven"
    description="{{ $one }} per form a month, {{ $lower }} from the {{ $from }} form, every feature included. Every form includes {{ number_format($p['submissions']) }} submissions, stored in {{ $country }}, spam filtered and emailed to you. {{ $trial }}-day free trial, no card needed.">
    <x-slot:jsonLd>
        @include('partials.schema-faq', ['questions' => $faq])
    </x-slot:jsonLd>

    <x-site.hero
        eyebrow="Pricing"
        title="{{ $one }} per form a month. From the {{ $from }} form, {{ $lower }}."
        subtitle="Every feature on every form. You pay for the client sites you run, nothing else: add a form and the bill goes up by {{ $one }}, or by {{ $lower }} from the {{ $from }} form; delete one and it goes down. Try it free for {{ $trial }} days, no card needed.">
        <x-slot:visual>
            <div class="overflow-hidden rounded-lg border border-zinc-800 bg-zinc-900/70 shadow-2xl">
                <div class="flex items-center justify-between gap-3 border-b border-zinc-800 bg-zinc-950/90 px-4 py-3 font-mono text-[11px] tracking-[0.08em] text-zinc-400 uppercase">
                    <span class="flex items-center gap-2 text-zinc-200">
                        <span aria-hidden="true" class="vault-led inline-block size-2 rounded-full bg-green-500"></span>
                        <span>Rate card · Click to calculate</span>
                    </span>
                    <span class="text-green-400">All features</span>
                </div>
                <div class="grid gap-2 p-3.5">
                    @foreach ($sampleCounts as $count)
                        <button
                            type="button"
                            data-hero-jump="{{ $count }}"
                            class="flex w-full cursor-pointer items-center justify-between gap-3 rounded-md border border-zinc-800 bg-zinc-950/80 px-3.5 py-2.5 text-left transition-colors hover:border-zinc-500 hover:bg-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                            <span class="text-sm text-zinc-200">
                                <strong class="font-semibold text-white">{{ $count === $p['min_forms'] ? '1 to '.$count.' forms' : $count.' forms' }}</strong>
                                <span class="block font-mono text-[11px] text-zinc-400">{{ number_format($count * $p['submissions']) }} submissions a month</span>
                            </span>
                            <span class="text-right font-mono text-xs whitespace-nowrap">
                                <span class="block font-semibold text-white">{{ $bill::format($bill::monthly($count)) }} a month</span>
                                <span class="block text-zinc-400">{{ $bill::format($bill::yearly($count)) }} a year</span>
                            </span>
                        </button>
                    @endforeach
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-800 bg-zinc-950/90 px-4 py-2.5 font-mono text-[11px] text-zinc-400">
                    <span>{{ $trial }}-day trial: up to {{ config('billing.trial_forms') }} forms, no card</span>
                    @if ($monthsFree)
                        <span class="text-green-400">Yearly: {{ $monthsFree }} {{ $monthsFree === 1 ? 'month' : 'months' }} free</span>
                    @endif
                </div>
            </div>
        </x-slot:visual>
    </x-site.hero>

    <div class="py-14 sm:py-20">
        <x-site.price-calculator />
    </div>

    <x-site.band section="price-list" tone="tint" class="flex flex-wrap gap-12 py-16 sm:py-22">
        <div class="flex min-w-0 flex-[1_1_18rem] flex-col gap-3.5">
            <p class="{{ $eyebrow }}">The whole price list</p>
            <h2 class="{{ $h2 }}">Four rates. That is all of them.</h2>
            <p class="max-w-md text-zinc-700">An AI agent reading this page gets the same list in <a href="{{ url('/llms.txt') }}" class="underline hover:text-zinc-950">llms.txt</a>.</p>
        </div>
        <div class="flex min-w-0 flex-[2_1_34rem] flex-col gap-10">
            <x-site.rate-card />
            <div class="flex flex-col gap-4">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h3 class="text-xl font-semibold">What common form counts come to</h3>
                    <p class="font-mono text-xs text-zinc-500">Click any row to load it above</p>
                </div>
                <x-site.price-samples />
                <p class="text-sm text-zinc-600">Spam never counts as a submission.</p>
            </div>
        </div>
    </x-site.band>

    <x-site.band section="features" tone="white" class="flex flex-col gap-8 py-16 sm:py-22">
        <div class="flex flex-col gap-3">
            <p class="{{ $eyebrow }}">Every feature, every account</p>
            <h2 class="{{ $h2 }}">On every form</h2>
        </div>
        <div class="grid overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-xs lg:grid-cols-3 lg:divide-x lg:divide-y-0 divide-y divide-zinc-200">
            <div class="p-6 sm:p-7">
                <h3 class="{{ $eyebrow }} border-b border-zinc-200 pb-3 text-[0.6875rem]">Storage and paperwork</h3>
                <ul class="mt-4 flex flex-col gap-2.5 text-sm text-zinc-800">
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>Stored on EU servers in {{ $country }}</span></li>
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span><a href="{{ route('legal', 'dpa') }}" class="underline hover:text-zinc-950">Data processing agreement</a></span></li>
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>Public <a href="{{ route('legal', 'subprocessors') }}" class="underline hover:text-zinc-950">subprocessor list</a></span></li>
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>Retention per form, 1 to 365 days</span></li>
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>Privacy text per form, in English, Dutch, German, French, Spanish, Italian, Portuguese and Polish</span></li>
                </ul>
            </div>
            <div class="p-6 sm:p-7">
                <h3 class="{{ $eyebrow }} border-b border-zinc-200 pb-3 text-[0.6875rem]">Delivery</h3>
                <ul class="mt-4 flex flex-col gap-2.5 text-sm text-zinc-800">
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>Email to your inbox, Reply goes to the visitor</span></li>
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>An email when an inbox refuses a message, then Send again</span></li>
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>Copies to your client, under your agency's name</span></li>
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>A Monday summary of every form</span></li>
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>Warning emails at 80% and 100% of your included submissions</span></li>
                </ul>
            </div>
            <div class="p-6 sm:p-7">
                <h3 class="{{ $eyebrow }} border-b border-zinc-200 pb-3 text-[0.6875rem]">Spam and setup</h3>
                <ul class="mt-4 flex flex-col gap-2.5 text-sm text-zinc-800">
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>Spam trap, link filter and invisible bot check</span></li>
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>Allowed sites per form</span></li>
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>Your own thank-you page</span></li>
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>JSON responses for fetch forms</span></li>
                    <li class="flex items-start gap-2.5"><span aria-hidden="true" class="font-mono font-bold text-green-700">+</span><span>Agent setup without an account, REST API and MCP server</span></li>
                </ul>
            </div>
        </div>
    </x-site.band>

    <x-site.band section="billing-rules" tone="tint" class="flex flex-col gap-8 py-16 sm:py-22">
        <div class="flex flex-col gap-3">
            <p class="{{ $eyebrow }}">Operational edge cases</p>
            <h2 class="{{ $h2 }}">What happens when</h2>
        </div>
        <div class="grid gap-5 md:grid-cols-2">
            @foreach ([
                'A client site has a busy month' => [
                    'We email you at 80% and 100% of the submissions your forms include.',
                    'Every message is still emailed. Nobody gets cut off.',
                    'Each extra 1,000 costs '.$bill::format($p['extra_eur']).', added to your next invoice once the month ends. Spam never counts.',
                ],
                'A client site goes away' => [
                    'Delete its form from the dashboard, or let your agent do it.',
                    'The form and its stored submissions are deleted.',
                    'Your bill counts one form fewer from that day, down to the minimum of '.$p['min_forms'].'.',
                ],
                'An inbox refuses a message' => [
                    'The message stays in your dashboard, even on a form set to keep nothing.',
                    'You get an email naming the address and the reason.',
                    'Fix the address and press Send again. The waiting messages go out.',
                ],
                'Your trial ends' => [
                    'Subscribe and nothing changes for your visitors. Forms keep their addresses.',
                    'Without a subscription, forms pause and visitors see a short message that the form is paused.',
                    'So nobody thinks their message arrived when it did not.',
                ],
            ] as $heading => $steps)
                <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-xs">
                    <div class="flex items-center justify-between gap-3 border-b border-zinc-200 bg-zinc-50/70 px-6 py-4">
                        <h3 class="text-lg font-semibold text-zinc-900">{{ $heading }}</h3>
                        <span class="font-mono text-[11px] text-zinc-500">CASE {{ sprintf('%02d', $loop->iteration) }}</span>
                    </div>
                    <ol>
                        @foreach ($steps as $step)
                            <li @class(['flex gap-4 px-6 py-3.5', 'border-b border-zinc-200' => ! $loop->last])>
                                <span class="flex-none pt-0.5 font-mono text-xs font-semibold text-zinc-500 tabular-nums">{{ sprintf('%02d', $loop->iteration) }}</span>
                                <p class="text-sm leading-relaxed text-zinc-700">{{ $step }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
            @endforeach
        </div>
    </x-site.band>

    <x-site.band section="faq" tone="white" class="flex flex-wrap gap-10 py-16 sm:py-22">
        <div class="flex-[1_1_15rem]">
            <p class="{{ $eyebrow }}">FAQ</p>
            <h2 class="{{ $h2 }} mt-2">Billing questions</h2>
        </div>
        <dl id="pricing-faq" class="grid min-w-0 flex-[3_1_32rem] gap-3">
            @foreach ($faq as [$question, $answer])
                <div data-faq-item class="overflow-hidden rounded-xl border border-zinc-200 bg-white transition-colors hover:border-zinc-300">
                    <dt class="m-0">
                        <button
                            type="button"
                            data-faq-toggle
                            aria-expanded="true"
                            class="flex w-full cursor-pointer items-center justify-between gap-4 px-5 py-4 text-left text-base font-semibold text-zinc-900 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-zinc-900">
                            <span>{{ $question }}</span>
                            <svg aria-hidden="true" data-faq-chevron class="size-4 shrink-0 rotate-180 text-zinc-500 transition-transform duration-200" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M4 6l4 4 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                    </dt><dd class="px-5 pb-4 text-sm leading-relaxed text-zinc-700">{{ $answer }}</dd>
                </div>
            @endforeach
        </dl>
    </x-site.band>

    <x-site.cta-band title="Put your next client site on it" />

    <script>
        (() => {
            const faq = document.getElementById('pricing-faq');
            if (!faq) return;
            const items = faq.querySelectorAll('[data-faq-item]');
            items.forEach((item, index) => {
                const btn = item.querySelector('[data-faq-toggle]');
                const dd = item.querySelector('dd');
                const chevron = item.querySelector('[data-faq-chevron]');
                if (!btn || !dd) return;
                const setOpen = (open) => {
                    btn.setAttribute('aria-expanded', String(open));
                    dd.hidden = !open;
                    if (chevron) chevron.classList.toggle('rotate-180', open);
                };
                setOpen(index === 0);
                btn.addEventListener('click', () => setOpen(btn.getAttribute('aria-expanded') !== 'true'));
            });
        })();
    </script>
</x-layouts.site>
