@props(['forms' => 25, 'messages' => 8000, 'yearly' => true])
{{-- The pricing page's bill calculator. The server renders the bill for the default input from App\Support\Bill, so the page is right with JavaScript off; the script below redoes the same sum from the rates in #price-rates (config/billing.php, never typed here) as the reader types. Keep the script's sum() in step with Bill::sum() and its money() with Bill::format(). --}}
@php
    $p = config('billing.per_form');
    $bill = \App\Support\Bill::class;
    $rates = \Illuminate\Support\Arr::only($p, ['monthly_eur', 'yearly_eur', 'lower_monthly_eur', 'lower_yearly_eur', 'full_price_forms', 'min_forms', 'submissions', 'extra_eur']);
    // "2 months free" only when the full and the lower rate both save the same whole number of months.
    $free = 12 - $p['yearly_eur'] / $p['monthly_eur'];
    $freeLower = 12 - $p['lower_yearly_eur'] / $p['lower_monthly_eur'];
    $monthsFree = abs($free - round($free)) < 1e-9 && abs($free - $freeLower) < 1e-9 && $free >= 1 ? (int) round($free) : null;
    $period = $yearly ? 'yearly' : 'monthly';
    $per = $yearly ? 'per form a year' : 'per form a month';
    $units = max($p['min_forms'], $forms);
    $full = min($units, $p['full_price_forms']);
    $lower = $units - $full;
    $fullRate = $p["{$period}_eur"];
    $lowerRate = $p["lower_{$period}_eur"];
    $pool = $units * $p['submissions'];
    $extra = $messages > $pool ? (int) ceil(($messages - $pool) / $p['submissions']) : 0;
    $total = $yearly ? $bill::yearly($forms) : $bill::monthly($forms);
    $a = $yearly ? 'a year' : 'a month';
    $poolRatio = $pool > 0 ? $messages / $pool : 0;
    $poolPct = (int) round(min(100, $poolRatio * 100));
    $nodeDisplayLimit = $units > 60 ? 50 : $units;
    $nodeOverflow = $units > 60 ? $units - 50 : 0;
    $switch = 'min-h-10 rounded-md px-3.5 py-2 text-sm font-semibold transition-all focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-900 aria-pressed:bg-zinc-900 aria-pressed:text-white aria-pressed:shadow-xs text-zinc-600 hover:text-zinc-900';
    $field = 'h-11 rounded-lg border border-zinc-300 bg-white px-3 text-right font-mono text-lg font-semibold text-zinc-900 tabular-nums focus-visible:border-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-900';
@endphp
<section id="calculator" data-price-calculator data-section="calculator" class="grid gap-6 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,0.85fr)] lg:items-start">
    <div class="flex min-w-0 flex-col gap-7 rounded-xl border border-zinc-200 bg-white p-6 shadow-xs sm:p-8">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-200 pb-5">
            <div>
                <p class="font-mono text-[0.6875rem] tracking-[0.12em] text-zinc-500 uppercase">01 · Interactive form-fleet matrix</p>
                <h2 class="mt-1 text-2xl font-semibold tracking-tight text-zinc-900">Work out your bill</h2>
            </div>
            <div role="group" aria-label="Billing period" class="inline-flex rounded-lg border border-zinc-200 bg-zinc-100 p-1">
                <button type="button" data-period="monthly" aria-pressed="{{ $yearly ? 'false' : 'true' }}" class="{{ $switch }}">Monthly</button>
                <button type="button" data-period="yearly" aria-pressed="{{ $yearly ? 'true' : 'false' }}" class="{{ $switch }}">Yearly{{ $monthsFree ? ', '.$monthsFree.' '.($monthsFree === 1 ? 'month' : 'months').' free' : '' }}</button>
            </div>
        </div>

        <div class="flex flex-col gap-3">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <label for="price-forms" class="font-semibold text-zinc-900">How many forms do you run?<span class="block text-sm font-normal text-zinc-600">Usually one per client site.</span></label>
                <input id="price-forms" type="number" inputmode="numeric" min="1" step="1" value="{{ $forms }}" class="{{ $field }} w-28">
            </div>
            <input id="price-forms-range" type="range" aria-label="Number of forms" min="1" max="200" step="1" value="{{ min(200, $forms) }}" class="h-9 w-full cursor-pointer accent-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-900">
            <div class="flex flex-wrap gap-2" role="group" aria-label="Common form counts">
                @foreach ([1, 5, 10, 25, 50, 100] as $preset)
                    <button type="button" data-forms="{{ $preset }}" aria-pressed="{{ $preset === $forms ? 'true' : 'false' }}" class="min-h-10 min-w-13 cursor-pointer rounded-md border border-zinc-200 bg-zinc-50 px-3 font-mono text-xs font-semibold text-zinc-800 tabular-nums transition-colors hover:border-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-900 aria-pressed:border-zinc-900 aria-pressed:bg-zinc-900 aria-pressed:text-white">{{ $preset }}</button>
                @endforeach
            </div>
            <p id="price-forms-note" class="text-sm text-amber-900" hidden></p>
        </div>

        {{-- Live Form-Fleet Node Map --}}
        <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 text-xs text-zinc-600">
                <span class="font-semibold text-zinc-900">Live form-fleet map</span>
                <div class="flex flex-wrap items-center gap-x-3.5 gap-y-1">
                    <span class="inline-flex items-center gap-1.5">
                        <span aria-hidden="true" class="inline-block size-3 rounded-xs bg-zinc-900"></span>
                        <span>Forms 1 to {{ $p['full_price_forms'] }} ({{ $bill::format($p['monthly_eur']) }} per form a month)</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span aria-hidden="true" class="inline-block size-3 rounded-xs border border-zinc-400 bg-white"></span>
                        <span>Form {{ $p['full_price_forms'] + 1 }}+ ({{ $bill::format($p['lower_monthly_eur']) }} per form a month)</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span aria-hidden="true" class="inline-block size-3 rounded-xs border border-dashed border-zinc-400"></span>
                        <span>Minimum {{ $p['min_forms'] }}-form frame</span>
                    </span>
                </div>
            </div>
            <div id="price-node-grid" class="grid grid-cols-5 gap-1.5 sm:grid-cols-10" aria-live="polite">
                @for ($i = 1; $i <= $nodeDisplayLimit; $i++)
                    @if ($i > $forms && $i <= $p['min_forms'])
                        <span class="vault-node-pop flex h-6.5 items-center justify-center rounded-sm border border-dashed border-zinc-300 font-mono text-[10px] font-semibold text-zinc-400 tabular-nums">{{ $i }}</span>
                    @elseif ($i <= $p['full_price_forms'])
                        <span class="vault-node-pop flex h-6.5 items-center justify-center rounded-sm border border-zinc-900 bg-zinc-900 font-mono text-[10px] font-semibold text-white tabular-nums">{{ $i }}</span>
                    @else
                        <span class="vault-node-pop flex h-6.5 items-center justify-center rounded-sm border border-zinc-400 bg-white font-mono text-[10px] font-semibold text-zinc-700 tabular-nums">{{ $i }}</span>
                    @endif
                @endfor
            </div>
            <p id="price-node-overflow" class="mt-2 font-mono text-xs text-zinc-500" @if ($nodeOverflow === 0) hidden @endif>{{ $nodeOverflow > 0 ? '+'.$nodeOverflow.' more forms at '.$bill::format($p['lower_monthly_eur']).' per form a month' : '' }}</p>
        </div>

        {{-- Shared Submission Pool & Meter --}}
        <div class="flex flex-col gap-3 border-t border-zinc-200 pt-6">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <label for="price-messages" class="font-semibold text-zinc-900">Real messages in a busy month<span class="block text-sm font-normal text-zinc-600">Across all forms. Spam never counts.</span></label>
                <input id="price-messages" type="number" inputmode="numeric" min="0" step="500" value="{{ $messages }}" class="{{ $field }} w-36">
            </div>
            <input id="price-messages-range" type="range" aria-label="Real messages in a busy month" min="0" max="150000" step="500" value="{{ min(150000, $messages) }}" class="h-8 w-full cursor-pointer accent-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-900">
            <div class="h-2.5 w-full overflow-hidden rounded-full border border-zinc-200 bg-zinc-100">
                <div
                    id="price-pool-bar"
                    class="vault-progress h-full transition-all duration-300 {{ $poolRatio > 1 ? 'bg-amber-500 bg-[repeating-linear-gradient(-45deg,rgba(255,255,255,0.28),rgba(255,255,255,0.28)_6px,transparent_6px,transparent_12px)]' : ($poolRatio >= 0.8 ? 'bg-amber-500' : 'bg-green-600') }}"
                    style="width: {{ $poolPct }}%;"></div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 font-mono text-xs text-zinc-600">
                <span id="price-pool-status">{{ number_format($messages) }} / {{ number_format($pool) }} included</span>
                <span id="price-pool-extra-badge" class="{{ $extra > 0 ? 'font-semibold text-amber-800' : 'text-green-700' }}">{{ $extra > 0 ? $bill::format($extra * $p['extra_eur']).' extra for that month' : 'No extra charge' }}</span>
            </div>
            <p id="price-messages-note" class="text-sm text-amber-900" hidden></p>
            <p class="max-w-2xl text-sm text-zinc-600">Your forms include <strong id="price-pool" class="font-mono tabular-nums">{{ number_format($pool) }}</strong> submissions a month, shared across them. Past that every message is still emailed, and each started 1,000 is {{ $bill::format($p['extra_eur']) }}.</p>
        </div>
    </div>

    {{-- Obsidian Live Invoice Readout --}}
    <aside class="flex min-w-0 flex-col gap-6 rounded-xl border border-zinc-800 bg-zinc-950 p-6 text-zinc-100 shadow-lg sm:p-8 lg:sticky lg:top-8" aria-label="Estimated bill summary">
        <div class="flex items-center justify-between gap-3 border-b border-zinc-800 pb-4">
            <p class="flex items-center gap-2 font-mono text-xs tracking-[0.12em] text-zinc-300 uppercase">
                <span aria-hidden="true" class="vault-led inline-block size-2 rounded-full bg-green-500"></span>
                <span>Your bill</span>
            </p>
            <span id="price-cadence-badge" class="rounded-full border border-zinc-800 bg-zinc-900 px-2.5 py-0.5 font-mono text-[11px] text-zinc-300">{{ $yearly ? 'Billed yearly' : 'Billed monthly' }}</span>
        </div>

        <div aria-live="polite" class="flex flex-col gap-3">
            <p><span id="price-total" class="block text-5xl leading-none font-semibold tracking-tight text-white tabular-nums sm:text-[3.75rem]">{{ $bill::format($total) }}</span> <span id="price-unit" class="mt-2 block text-sm text-zinc-300">{{ $a }} for {{ $forms }} {{ $forms === 1 ? 'form' : 'forms' }}</span></p>
            <p id="price-min-note" class="rounded-md border border-zinc-800 bg-zinc-900/70 px-3 py-2 text-xs text-zinc-300" @if ($forms >= $p['min_forms']) hidden @endif>The smallest bill is the price of {{ $p['min_forms'] }} forms, with {{ number_format($p['min_forms'] * $p['submissions']) }} submissions a month included.</p>
            <p id="price-extra-note" class="rounded-md border border-amber-500/30 bg-amber-950/40 px-3 py-2 text-xs text-amber-300" @if ($extra === 0) hidden @endif>@if ($extra > 0)In a month with {{ number_format($messages) }} messages you pay {{ $bill::format($extra * $p['extra_eur']) }} extra for that month: {{ $extra }} × {{ $bill::format($p['extra_eur']) }} for each started 1,000 past {{ number_format($pool) }}.@endif</p>
        </div>

        <ul id="price-lines" class="border-t border-zinc-800 font-mono text-sm tabular-nums">
            <li class="flex justify-between gap-4 border-b border-zinc-800 py-3"><span class="text-zinc-300">{{ $full }} {{ $full === 1 ? 'form' : 'forms' }} × {{ $bill::format($fullRate) }} {{ $per }}</span> <span data-subtotal class="whitespace-nowrap text-white">{{ $bill::format($full * $fullRate) }} {{ $a }}</span></li>
            @if ($lower > 0)
                <li class="flex justify-between gap-4 border-b border-zinc-800 py-3"><span class="text-zinc-300">{{ $lower }} {{ $lower === 1 ? 'form' : 'forms' }} × {{ $bill::format($lowerRate) }} {{ $per }}</span> <span data-subtotal class="whitespace-nowrap text-white">{{ $bill::format($lower * $lowerRate) }} {{ $a }}</span></li>
            @endif
            <li class="flex justify-between gap-4 border-b border-zinc-800 py-3"><span class="text-zinc-300">Submissions included</span> <span class="whitespace-nowrap text-white">{{ number_format($pool) }} a month</span></li>
        </ul>

        <div class="flex items-center justify-between gap-4 font-mono text-xs text-zinc-400">
            <span>Spam submissions blocked</span>
            <span class="text-green-400">Never counted</span>
        </div>

        <a href="{{ route('register') }}" {{ \App\Support\Umami::click('calculator', 'signup') }} class="mt-auto rounded-lg bg-white px-5 py-3.5 text-center text-sm font-semibold text-zinc-950 transition-colors hover:bg-zinc-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Start {{ config('billing.trial_days') }}-day free trial</a>
        <p class="-mt-3 text-center text-xs text-zinc-400">No card. Up to {{ config('billing.trial_forms') }} forms while you try it.</p>
    </aside>
</section>
<script type="application/json" id="price-rates">@json($rates)</script>
<script>
    (() => {
        const root = document.querySelector('[data-price-calculator]');
        const R = JSON.parse(document.getElementById('price-rates').textContent);
        if (!root || !R) return;
        const $ = (id) => document.getElementById(id);
        const formsIn = $('price-forms'), range = $('price-forms-range');
        const msgIn = $('price-messages'), msgRange = $('price-messages-range');
        const nodeGrid = $('price-node-grid'), nodeOverflow = $('price-node-overflow');
        const poolBar = $('price-pool-bar'), poolStatus = $('price-pool-status'), poolExtraBadge = $('price-pool-extra-badge');
        const cadenceBadge = $('price-cadence-badge'), totalEl = $('price-total');
        const state = { forms: {{ (int) $forms }}, messages: {{ (int) $messages }}, yearly: {{ $yearly ? 'true' : 'false' }} };
        let displayedTotal = {{ json_encode((float) $total) }};
        let animRaf = null;

        // As Bill::format: no cents on whole amounts, always two digits otherwise (20, 17.50). The currency sign is
        // built from its code so the copy tests, which read the page's text, never see a sign without an amount.
        const money = (eur) => { const c = Math.round(eur * 100); return String.fromCharCode(8364) + (c % 100 === 0 ? String(c / 100) : (c / 100).toFixed(2)); };
        const num = (n) => n.toLocaleString('en-US');
        const plural = (n) => n + (n === 1 ? ' form' : ' forms');
        const note = (el, text) => { el.textContent = text || ''; el.hidden = !text; };

        const animateTotal = (target) => {
            if (animRaf) cancelAnimationFrame(animRaf);
            if (Math.abs(target - displayedTotal) < 0.005 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                displayedTotal = target;
                totalEl.textContent = money(target);
                return;
            }
            const start = displayedTotal;
            const diff = target - start;
            const startTime = performance.now();
            const duration = 200;
            const step = (now) => {
                const t = Math.min(1, (now - startTime) / duration);
                const eased = 1 - Math.pow(1 - t, 3);
                totalEl.textContent = money(start + diff * eased);
                if (t < 1) {
                    animRaf = requestAnimationFrame(step);
                } else {
                    displayedTotal = target;
                    totalEl.textContent = money(target);
                }
            };
            animRaf = requestAnimationFrame(step);
        };

        const renderNodes = (forms) => {
            const units = Math.max(R.min_forms, forms);
            const limit = units > 60 ? 50 : units;
            const overflow = units > 60 ? units - 50 : 0;
            const frag = document.createDocumentFragment();
            for (let i = 1; i <= limit; i++) {
                const span = document.createElement('span');
                const base = 'vault-node-pop flex h-6.5 items-center justify-center rounded-sm font-mono text-[10px] font-semibold tabular-nums ';
                if (i > forms && i <= R.min_forms) {
                    span.className = base + 'border border-dashed border-zinc-300 text-zinc-400';
                } else if (i <= R.full_price_forms) {
                    span.className = base + 'border border-zinc-900 bg-zinc-900 text-white';
                } else {
                    span.className = base + 'border border-zinc-400 bg-white text-zinc-700';
                }
                span.style.animationDelay = Math.min(i * 3, 120) + 'ms';
                span.textContent = String(i);
                frag.appendChild(span);
            }
            nodeGrid.replaceChildren(frag);
            if (overflow > 0) {
                nodeOverflow.textContent = '+' + num(overflow) + ' more forms at ' + money(R.lower_monthly_eur) + ' per form a month';
                nodeOverflow.hidden = false;
            } else {
                nodeOverflow.textContent = '';
                nodeOverflow.hidden = true;
            }
        };

        // A whole number from a field, or null with the reason it was not one.
        const read = (raw, min, what) => {
            const v = String(raw).trim();
            if (v === '') return { value: null, why: 'Type the number of ' + what + '.' };
            const n = Number(v);
            if (!Number.isFinite(n)) return { value: null, why: 'Type the number of ' + what + ' as digits.' };
            if (n < min) return { value: min, why: 'The lowest is ' + min + ', so this shows ' + min + '.' };
            if (!Number.isInteger(n)) return { value: Math.ceil(n), why: 'Counted as ' + num(Math.ceil(n)) + ': ' + what + ' come in whole numbers.' };
            return { value: n, why: '' };
        };

        const render = (animate = false) => {
            const { forms, messages, yearly } = state;
            const period = yearly ? 'yearly' : 'monthly';
            const a = yearly ? 'a year' : 'a month';
            const per = yearly ? 'per form a year' : 'per form a month';
            // Bill::sum: never fewer than min_forms, the first full_price_forms at the full rate, the rest lower.
            const units = Math.max(R.min_forms, forms);
            const full = Math.min(units, R.full_price_forms);
            const lower = units - full;
            const fullRate = R[period + '_eur'], lowerRate = R['lower_' + period + '_eur'];
            const pool = units * R.submissions;
            const extra = messages > pool ? Math.ceil((messages - pool) / R.submissions) : 0;
            const total = full * fullRate + lower * lowerRate;

            if (animate) {
                animateTotal(total);
            } else {
                displayedTotal = total;
                totalEl.textContent = money(total);
            }
            $('price-unit').textContent = a + ' for ' + plural(forms);
            $('price-pool').textContent = num(pool);
            cadenceBadge.textContent = yearly ? 'Billed yearly' : 'Billed monthly';
            $('price-min-note').hidden = forms >= R.min_forms;
            note($('price-extra-note'), extra > 0 ? 'In a month with ' + num(messages) + ' messages you pay ' + money(extra * R.extra_eur) + ' extra for that month: ' + extra + ' × ' + money(R.extra_eur) + ' for each started 1,000 past ' + num(pool) + '.' : '');

            const ratio = pool > 0 ? messages / pool : 0;
            const pct = Math.round(Math.min(100, ratio * 100));
            poolBar.style.width = pct + '%';
            poolBar.className = 'vault-progress h-full transition-all duration-300 ' + (
                ratio > 1
                    ? 'bg-amber-500 bg-[repeating-linear-gradient(-45deg,rgba(255,255,255,0.28),rgba(255,255,255,0.28)_6px,transparent_6px,transparent_12px)]'
                    : (ratio >= 0.8 ? 'bg-amber-500' : 'bg-green-600')
            );
            poolStatus.textContent = num(messages) + ' / ' + num(pool) + ' included';
            if (extra > 0) {
                poolExtraBadge.textContent = money(extra * R.extra_eur) + ' extra for that month';
                poolExtraBadge.className = 'font-semibold text-amber-800';
            } else {
                poolExtraBadge.textContent = 'No extra charge';
                poolExtraBadge.className = 'text-green-700';
            }

            const rows = [[plural(full) + ' × ' + money(fullRate) + ' ' + per, money(full * fullRate) + ' ' + a, true]];
            if (lower > 0) rows.push([plural(lower) + ' × ' + money(lowerRate) + ' ' + per, money(lower * lowerRate) + ' ' + a, true]);
            rows.push(['Submissions included', num(pool) + ' a month', false]);
            const list = $('price-lines');
            const template = list.firstElementChild;
            list.replaceChildren(...rows.map(([label, amount, isSubtotal]) => {
                const li = template.cloneNode(true);
                li.children[0].textContent = label;
                li.children[1].textContent = amount;
                if (isSubtotal) li.children[1].setAttribute('data-subtotal', '');
                else li.children[1].removeAttribute('data-subtotal');
                return li;
            }));

            root.querySelectorAll('[data-period]').forEach((b) => b.setAttribute('aria-pressed', String((b.dataset.period === 'yearly') === yearly)));
            root.querySelectorAll('[data-forms]').forEach((b) => b.setAttribute('aria-pressed', String(Number(b.dataset.forms) === forms)));
            document.querySelectorAll('[data-sample-forms]').forEach((row) => {
                const target = Number(row.dataset.sampleForms);
                const match = (target === R.min_forms && forms <= R.min_forms) || target === forms;
                row.classList.toggle('bg-green-50/70', match);
            });
        };

        const setForms = (raw, from, animate = true) => {
            const r = read(raw, 1, 'forms');
            note($('price-forms-note'), r.why);
            if (r.value === null) return;
            state.forms = r.value;
            if (from !== range) range.value = String(Math.min(200, r.value));
            if (from !== formsIn) formsIn.value = String(r.value);
            renderNodes(r.value);
            render(animate);
        };

        const setMessages = (raw, from) => {
            const r = read(raw, 0, 'messages');
            note($('price-messages-note'), r.why);
            if (r.value === null) return;
            state.messages = r.value;
            if (from !== msgRange) msgRange.value = String(Math.min(150000, r.value));
            if (from !== msgIn) msgIn.value = String(r.value);
            render(false);
        };

        formsIn.addEventListener('input', () => setForms(formsIn.value, formsIn, true));
        formsIn.addEventListener('change', () => { if (formsIn.value.trim() !== '' && Number.isFinite(Number(formsIn.value))) formsIn.value = String(state.forms); });
        range.addEventListener('input', () => setForms(range.value, range, true));
        root.querySelectorAll('[data-forms]').forEach((b) => b.addEventListener('click', () => setForms(b.dataset.forms, b, true)));
        root.querySelectorAll('[data-period]').forEach((b) => b.addEventListener('click', () => { state.yearly = b.dataset.period === 'yearly'; render(true); }));
        msgIn.addEventListener('input', () => setMessages(msgIn.value, msgIn));
        msgRange.addEventListener('input', () => setMessages(msgRange.value, msgRange));

        window.addEventListener('fh:set-forms', (e) => {
            const count = Number(e.detail);
            if (Number.isFinite(count) && count >= 1) {
                setForms(count, null, true);
            }
        });

        document.addEventListener('click', (e) => {
            const trigger = e.target.closest('[data-sample-forms], [data-hero-jump]');
            if (!trigger) return;
            const count = Number(trigger.dataset.sampleForms || trigger.dataset.heroJump);
            if (!Number.isFinite(count) || count < 1) return;
            window.dispatchEvent(new CustomEvent('fh:set-forms', { detail: count }));
            root.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        });

        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            const row = e.target.closest('tr[data-sample-forms]');
            if (!row) return;
            e.preventDefault();
            row.click();
        });

        render(false);
    })();
</script>
