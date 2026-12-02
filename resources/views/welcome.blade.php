@php($perForm = config('billing.per_form'))
@php($bill = \App\Support\Bill::class)
@php($one = $bill::format($perForm['monthly_eur']))
@php($lower = $bill::format($perForm['lower_monthly_eur']))
@php($from = $bill::firstLowerForm())
@php($trial = config('billing.trial_days'))
@php($trialForms = config('billing.trial_forms'))
@php($grace = (int) round(config('billing.email_grace') * 100))
@php($notices = collect(config('billing.usage_notices'))->map(fn ($n) => $n.'%')->join(', ', ' and '))
@php($place = config('legal.hosting.place.en'))
@php($country = trim(explode(',', $place)[1]))
@php($provider = config('legal.hosting.provider'))
{{-- Retention limits from the rules every create and update path validates against. --}}
@php($ruleValue = fn (string $name) => (int) \Illuminate\Support\Str::after(collect(\App\Actions\CreateForm::RULES['retention_days'])->first(fn ($rule) => str_starts_with($rule, $name.':')), ':'))
@php($minDays = $ruleValue('min'))
@php($maxDays = $ruleValue('max'))
@php($defaultDays = \App\Models\Form::DEFAULT_RETENTION_DAYS)
@php($heroCode = implode("\n", [
    'Add a working contact form to this site with FormHaven.',
    'Read '.url('/llms.txt').' and follow',
    '"Start without an account". Then give me the link',
    'to switch the form on.',
]))
@php($tools = \App\Mcp\Servers\FormHavenServer::toolNames())
@php($toolDescriptions = \App\Mcp\Servers\FormHavenServer::tools())
@php($restParity = [
    'create_form' => 'POST /api/v1/forms',
    'update_form' => 'PATCH /api/v1/forms/{id}',
    'get_form_code' => 'MCP tool (HTML, fetch, React, Astro)',
    'get_privacy_text' => 'GET /api/v1/forms/{id}/privacy-text',
    'list_forms' => 'GET /api/v1/forms',
    'list_submissions' => 'GET /api/v1/forms/{id}/submissions',
    'add_recipient' => 'POST /api/v1/forms/{id}/recipients',
    'remove_recipient' => 'DELETE /api/v1/forms/{id}/recipients/{email}',
    'update_form_emails' => 'PATCH /api/v1/forms/{id}',
    'update_form_spam' => 'PATCH /api/v1/forms/{id}',
    'retry_deliveries' => 'POST /api/v1/forms/{id}/deliveries/retry',
    'delete_form' => 'DELETE /api/v1/forms/{id}',
])
@php($mcpCatalog = collect($toolDescriptions)->map(fn ($desc, $name) => [
    'name' => $name,
    'rest' => $restParity[$name] ?? 'REST API /api/v1',
    'desc' => $desc,
    'payload' => match ($name) {
        'create_form' => ['tool' => 'create_form', 'arguments' => ['name' => 'Bakery Contact', 'website' => 'https://bakery.example.com', 'retention_days' => $defaultDays]],
        'update_form' => ['tool' => 'update_form', 'arguments' => ['form_id' => 'k3v9q2mz7hx1wd4p', 'retention_days' => 90]],
        'get_form_code' => ['tool' => 'get_form_code', 'arguments' => ['form_id' => 'k3v9q2mz7hx1wd4p', 'format' => 'html']],
        'get_privacy_text' => ['tool' => 'get_privacy_text', 'arguments' => ['form_id' => 'k3v9q2mz7hx1wd4p', 'language' => 'en']],
        'list_forms' => ['tool' => 'list_forms', 'arguments' => (object) []],
        'list_submissions' => ['tool' => 'list_submissions', 'arguments' => ['form_id' => 'k3v9q2mz7hx1wd4p', 'spam' => false, 'per_page' => 25]],
        'add_recipient' => ['tool' => 'add_recipient', 'arguments' => ['form_id' => 'k3v9q2mz7hx1wd4p', 'email' => 'orders@bakery.example.com']],
        'remove_recipient' => ['tool' => 'remove_recipient', 'arguments' => ['form_id' => 'k3v9q2mz7hx1wd4p', 'email' => 'frontdesk@example.com']],
        'update_form_emails' => ['tool' => 'update_form_emails', 'arguments' => ['form_id' => 'k3v9q2mz7hx1wd4p', 'sender_name' => 'Studio North', 'recipients_can_view' => true]],
        'update_form_spam' => ['tool' => 'update_form_spam', 'arguments' => ['form_id' => 'k3v9q2mz7hx1wd4p', 'bot_check' => true, 'spam_words' => ['buy followers']]],
        'retry_deliveries' => ['tool' => 'retry_deliveries', 'arguments' => ['form_id' => 'k3v9q2mz7hx1wd4p']],
        'delete_form' => ['tool' => 'delete_form', 'arguments' => ['form_id' => 'k3v9q2mz7hx1wd4p', 'confirm' => 'Bakery Contact']],
        default => ['tool' => $name, 'arguments' => (object) []],
    },
    'response' => match ($name) {
        'create_form' => ['id' => 'k3v9q2mz7hx1wd4p', 'endpoint' => url('/f/k3v9q2mz7hx1wd4p'), 'retention_days' => $defaultDays, 'stored_in' => $place],
        'update_form' => ['id' => 'k3v9q2mz7hx1wd4p', 'retention_days' => 90, 'updated' => true],
        'get_form_code' => ['action' => url('/f/k3v9q2mz7hx1wd4p'), 'honeypot' => '_gotcha', 'html' => '<form action="'.url('/f/k3v9q2mz7hx1wd4p').'" method="POST">...'],
        'get_privacy_text' => ['language' => 'en', 'heading' => 'Contact form', 'stored_at' => $provider.', '.$place, 'retention_days' => $defaultDays],
        'list_forms' => ['forms' => [['id' => 'k3v9q2mz7hx1wd4p', 'name' => 'Contact', 'health' => ['status' => 'ok']]]],
        'list_submissions' => ['data' => [['id' => 'sub_8841', 'email' => 'orders@bakery.example.com', 'spam' => false]], 'per_page' => 25],
        'add_recipient' => ['email' => 'orders@bakery.example.com', 'status' => 'confirmation_sent'],
        'remove_recipient' => ['removed' => 'frontdesk@example.com'],
        'update_form_emails' => ['sender_name' => 'Studio North', 'recipients_can_view' => true],
        'update_form_spam' => ['bot_check' => true, 'bot_check_script' => url('/bot-check.js')],
        'retry_deliveries' => ['queued' => 2],
        'delete_form' => ['deleted' => true],
        default => ['ok' => true],
    },
])->values()->all())

{{-- Example data for the mock dashboard, digest and spam cards. Every sentence in them comes from the
     code that writes it for real (Form, DeliveryFailure, Submission, PrivacyText); only the names,
     addresses and counts are made up. --}}
@php($bounced = (new \App\Models\DeliveryFailure)->forceFill(['kind' => \App\Mail\DeliveryRefused::BOUNCED]))
@php($bounceEmail = 'frontdesk@example.com')
@php($bounceCount = 2)
@php($bounce = ['message' => $bounceCount.' messages did not reach '.$bounceEmail.'. '.$bounced->explain(), 'fix' => $bounced->fix()])
@php($quietForm = (new \App\Models\Form)->forceFill(['typical_gap_hours' => 48]))
@php($quietDays = max(\App\Models\Form::QUIET_MIN_DAYS, (int) ceil(\App\Models\Form::QUIET_GAP_FACTOR * $quietForm->typical_gap_hours / 24)) + 1)
@php($quiet = ['message' => 'No messages for '.$quietDays.' days. This form usually gets one every '.$quietForm->typicalGap().'.', 'fix' => 'Send a test from the site itself to check the form still works.'])
@php($exampleSites = [
    'bakery.example.com' => [['name' => 'Contact', 'id' => 'k3v9q2mz7hx1wd4p', 'last' => now()->subMinutes(12), 'month' => 142, 'week' => 38, 'before' => 31, 'spam' => 12, 'status' => 'active']],
    'estate-agent.example.net' => [
        ['name' => 'Viewing request', 'id' => 'p8c2tn5wq0jr6ybe', 'last' => now()->subHour(), 'month' => 97, 'week' => 24, 'before' => 20, 'spam' => 41, 'status' => 'active'],
        ['name' => 'Valuation', 'id' => 'h4m7zd1sx9fk3vla', 'last' => null, 'month' => 0, 'week' => 0, 'before' => 0, 'spam' => 0, 'status' => 'waiting'],
    ],
    'dentist.example.com' => [['name' => 'Booking', 'id' => 'r6w1bq8ny2gc5tmo', 'last' => now()->subHours(3), 'month' => 35, 'week' => 9, 'before' => 11, 'spam' => 3, 'status' => 'attention', 'problem' => $bounce]],
    'studio.example.net' => [['name' => 'Contact', 'id' => 'e2j9xk4vp7ud0sqa', 'last' => now()->subDays($quietDays), 'month' => 3, 'week' => 0, 'before' => 2, 'spam' => 7, 'status' => 'quiet', 'problem' => $quiet]],
])
@php($allForms = collect($exampleSites)->flatMap(fn ($forms, $host) => collect($forms)->map(fn ($f) => $f + ['host' => $host])))
@php($digestWeek = $allForms->sum('week'))
@php($digestLook = $allForms->whereNotNull('problem'))
@php($inboxRows = [
    ['host' => 'bakery.example.com', 'from' => 'orders@bakery.example.com', 'text' => 'Sourdough tray order for 40 guests on Friday morning.', 'why' => 'Emailed to orders@bakery.example.com'],
    ['host' => 'estate-agent.example.net', 'from' => 'viewings@estate-agent.example.net', 'text' => 'Viewing request for Lindenstrasse 14 next Tuesday.', 'why' => 'Emailed to viewings@estate-agent.example.net'],
    ['host' => 'studio.example.net', 'from' => 'hello@studio.example.net', 'text' => 'Architecture studio website inquiry before Q3.', 'why' => 'Emailed to hello@studio.example.net'],
])
@php($spamRows = collect([
    ['seo-offers@example.net', 'Rank first on Google today [url=https://example.net]', 'link_markup', 'bakery.example.com'],
    ['bot-4471@example.net', 'Great website, check my offer', 'honeypot', 'dentist.example.com'],
    ['sales@example.com', 'We build websites cheap, reply now', 'spam_word:sales@example.com', 'studio.example.net'],
    ['deals@example.net', 'Buy followers today, five links inside', 'links', 'estate-agent.example.net'],
])->map(fn ($r) => [
    'from' => $r[0],
    'text' => $r[1],
    'host' => $r[3],
    'why' => (new \App\Models\Submission)->forceFill(['spam' => true, 'spam_reason' => $r[2]])->spamReason(),
]))
@php($privacyForm = new \App\Models\Form(['retention_days' => $defaultDays]))
@php($privacy = collect(\App\Support\PrivacyText::LANGUAGES)->mapWithKeys(fn ($lang) => [$lang => \App\Support\PrivacyText::for($privacyForm, $lang)]))
@php($highlight = fn (string $lang, string $paragraph) => preg_replace(
    ['/'.preg_quote(e(config("legal.hosting.place.{$lang}")), '/').'/u', '/\b'.$defaultDays.' (days?|dagen|Tag(?:en)?|jours?|días?|giorn[oi]|dias?|dn(?:i|iu|iach))\b/u'],
    '<mark data-privacy-mark class="rounded-sm bg-green-50 px-1 py-0.5 font-medium text-green-900">$0</mark>',
    e($paragraph)))
@php($examples = [$perForm['min_forms'], $perForm['full_price_forms'], 25, 50, 100])
{{-- The FAQ: [question, answer as HTML] pairs. The visible list and its FAQPage schema (as plain text) both read this array.
     Inline @php( ) on purpose: a @php block in a file that also uses inline @php( ) swallows the lines between them. --}}
@php($faq = [
        ['Is there a free plan?', e('No. Every account gets '.$trial.' days without a card, then it is '.$one.' per form a month, for at least '.$perForm['min_forms'].' forms, and '.$lower.' per form from the '.$from.'.')],
        ['Does it work with my site builder?', 'If your site can send an HTML form or a fetch request, it works: plain HTML, static site generators and AI-built sites alike. No plugin, no server code.'],
        ['Is the form address a secret?', 'No. It sits in your page\'s HTML for anyone to see, the same as with any form backend. A rate limit and the spam trap stop anyone flooding it, and you can list your sites per form so a copy on any other site goes to spam.'],
        ['Can an AI agent set it up for me?', 'Yes. Paste the prompt at the top of this page into your agent. It puts the form\'s address in your site and gives you a link. Open it, log in or create an account, and press Activate. After that the agent can change any setting and read the submissions through our MCP server or REST API. The details are in <a href="'.e(route('llms')).'" class="underline">llms.txt</a>.'],
        ['Does my agent need an account or an API key?', 'No. It starts the form without one, and the key it gets works once you switch the form on. In Claude, add our server as a custom connector and sign in to FormHaven when it asks. You can also create an API key and connect any MCP client, such as Claude Code or Cursor.'],
        ['Why not wire up a form handler myself?', 'You can, and it will send the email. Here you also get every client form in one list, an email when an inbox refuses a message, and a Monday summary that names any form gone quiet.'],
        ['What happens if a client\'s inbox refuses a message?', 'The message stays in your dashboard, even on a form set to keep nothing, and you get an email naming the address and the reason. Fix the address and press Send again. A mailbox that was closed shows up from the second message on: the first one is accepted and bounces later, where we cannot see it.'],
        ['Does FormHaven see a message that lands in a spam folder?', 'No. It sees a mail server refuse a message. Once the server accepts it, where it lands is out of our sight. With their messages page on, the weekly count to your client asks them to look in their spam folder for anything they missed.'],
        ['What happens when my trial ends?', 'Subscribe and nothing changes for your visitors. Without a subscription, your forms pause and visitors see a short message saying the form is paused, so nobody thinks their message arrived when it did not.'],
        ['What if I go over my monthly submissions?', e('We email you at '.$notices.' of the submissions your forms include. Past that, every message is still emailed, and each extra 1,000 costs '.$bill::format($perForm['extra_eur']).', added to your next invoice once the month ends. During the trial, emails pause '.$grace.'% past the included submissions and new messages are still saved in your dashboard.')],
])

<x-layouts.site
    :title="'EU Form Backend, Stored in '.$country.' | FormHaven for AI Agents'"
    description="Contact forms for the client sites you run. Your AI agent sets each one up, every message is saved in {{ $country }} and emailed, and you hear it when a client's inbox refuses one. {{ $trial }}-day free trial, no card.">
    <x-slot:jsonLd>
        @include('partials.schema-faq', ['questions' => array_map(fn (array $qa) => [$qa[0], html_entity_decode(strip_tags($qa[1]), ENT_QUOTES | ENT_HTML5)], $faq)])
    </x-slot:jsonLd>

    {{-- Obsidian Sovereign Hero with Interactive Animated Agent Session Terminal --}}
    <x-site.hero
        eyebrow="For freelancers and agencies with client sites"
        title="The EU form backend your AI agent sets up."
        :subtitle="'Paste one prompt into Claude Code and your agent wires the form into your client\'s site. Every message is saved in '.$country.' and emailed, and you hear it when a client\'s inbox refuses a message. Put it in your care plan as the form check, at '.$one.' per form a month.'"
        aside="A lead your client's inbox refuses stays saved. You get an email naming the address, and Send again delivers it once the inbox works."
        :cta="['href' => route('register'), 'label' => 'Start your '.$trial.'-day trial', 'note' => 'No card needed. Then '.$one.' per form a month, '.$lower.' from the '.$from.' form, every feature included.']"
        :secondary="['href' => '#demo', 'label' => 'Send a test message', 'track' => 'demo']">
        <x-slot:visual>
            <div class="overflow-hidden rounded-lg border border-zinc-800 bg-zinc-900 text-zinc-100 shadow-2xl" aria-label="Interactive agent setup simulation">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-800 bg-zinc-950 px-4 py-3">
                    <div class="flex items-center gap-2 font-mono text-xs text-zinc-200">
                        <span id="hero-console-led" aria-hidden="true" class="vault-led inline-block size-2 rounded-full bg-green-500"></span>
                        <span>agent-session · claude-code</span>
                        <span class="rounded border border-zinc-700 bg-zinc-900 px-1.5 py-0.5 text-[0.625rem] tracking-[0.06em] text-zinc-400 uppercase">Example data</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 font-mono text-[0.6875rem]">
                        <button type="button" data-hero-step="1" class="cursor-pointer rounded border border-white bg-white px-2 py-1 font-semibold text-zinc-950 transition">1. Prompt</button>
                        <button type="button" data-hero-step="2" class="cursor-pointer rounded border border-zinc-800 bg-zinc-900 px-2 py-1 text-zinc-400 transition hover:border-zinc-600 hover:text-white">2. API Start</button>
                        <button type="button" data-hero-step="3" class="cursor-pointer rounded border border-zinc-800 bg-zinc-900 px-2 py-1 text-zinc-400 transition hover:border-zinc-600 hover:text-white">3. Activate</button>
                        <button type="button" data-hero-step="4" class="cursor-pointer rounded border border-zinc-800 bg-zinc-900 px-2 py-1 text-zinc-400 transition hover:border-zinc-600 hover:text-white">4. Live</button>
                        <button type="button" id="hero-console-replay" class="cursor-pointer rounded border border-zinc-800 bg-zinc-900 px-2 py-1 text-zinc-400 transition hover:border-zinc-600 hover:text-white">Replay</button>
                    </div>
                </div>

                <div class="flex flex-col gap-3 p-4 font-mono text-xs leading-relaxed sm:p-5">
                    {{-- Step 1: Prompt with working global [data-copy] DOM structure --}}
                    <div class="rounded-md border border-zinc-800 bg-zinc-950 p-3.5">
                        <div class="mb-2 flex items-center justify-between gap-2 text-[0.6875rem] tracking-[0.06em] text-zinc-400 uppercase">
                            <span>Step 1 · Prompt pasted to agent</span>
                            <button type="button" data-copy data-copied="Copied" data-copy-failed="Select and copy" class="cursor-pointer rounded border border-zinc-700 bg-zinc-900 px-2.5 py-1 text-[0.6875rem] tracking-[0.06em] text-zinc-200 uppercase hover:border-zinc-500 hover:text-white">Copy prompt</button>
                        </div>
                        <pre class="overflow-x-auto whitespace-pre-wrap text-zinc-200 [overflow-wrap:anywhere]"><code data-copy-source>{{ $heroCode }}</code></pre>
                    </div>

                    {{-- Step 2: Animated POST /api/v1/start --}}
                    <div class="rounded-md border border-zinc-800 bg-zinc-950 p-3.5">
                        <div class="mb-2 flex items-center justify-between gap-2 text-[0.6875rem] tracking-[0.06em] text-zinc-400 uppercase">
                            <span class="min-w-0 truncate">Step 2 · POST {{ url('/api/v1/start') }}</span>
                            <span id="hero-api-status" class="shrink-0 whitespace-nowrap text-amber-300">201 "status": "waiting_for_owner"</span>
                        </div>
                        <div class="my-2 h-1 overflow-hidden rounded-full bg-zinc-800">
                            <div id="hero-console-progress" class="vault-progress h-full w-full bg-white transition-all duration-500"></div>
                        </div>
                        <p id="hero-api-line" class="min-h-[2.5rem] break-all text-zinc-400">{"status":"waiting_for_owner","claim_url":"{{ url('/claim/act_94m2') }}"}</p>
                    </div>

                    {{-- Step 3: Interactive Activate bar --}}
                    <div id="hero-activate-bar" class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-zinc-700 bg-zinc-950 px-3.5 py-3 transition-colors">
                        <div>
                            <p id="hero-activate-title" class="font-sans text-xs font-semibold text-white">Owner confirmation required</p>
                            <p id="hero-activate-sub" class="font-sans text-[0.6875rem] text-zinc-400">Press Activate form to switch this endpoint live</p>
                        </div>
                        <button type="button" id="hero-activate-btn" class="cursor-pointer rounded bg-white px-3 py-1.5 font-sans text-xs font-semibold text-zinc-950 transition hover:bg-zinc-200">Activate form</button>
                    </div>

                    {{-- Step 4: Live Endpoint block (kept in flow so toggling steps 1-4 never shifts hero height) --}}
                    <div id="hero-live-box" aria-hidden="true" class="invisible pointer-events-none rounded-md border border-green-700/60 bg-green-950/30 p-3.5 opacity-0 transition-opacity duration-300 motion-reduce:transition-none">
                        <div class="mb-1.5 flex items-center justify-between gap-2 text-[0.6875rem] tracking-[0.06em] text-zinc-300 uppercase">
                            <span>Step 4 · Endpoint armed</span>
                            <span class="font-semibold text-green-400">LIVE</span>
                        </div>
                        <p class="break-all text-white">action="{{ url('/f/k3v9q2mz7hx1wd4p') }}"</p>
                        <p class="mt-1 text-zinc-400">Recipient: orders@bakery.example.com · Honeypot: _gotcha · Retention: {{ $defaultDays }}d</p>
                    </div>
                </div>

                <div class="flex items-center justify-between gap-2 border-t border-zinc-800 bg-zinc-950 px-4 py-2.5 font-mono text-[0.6875rem] text-zinc-400">
                    <div class="flex shrink-0 items-center gap-2 whitespace-nowrap text-zinc-200">
                        <span id="hero-telemetry-led" aria-hidden="true" class="vault-led inline-block size-2 rounded-full bg-amber-400"></span>
                        <span id="hero-telemetry-state">WAITING_FOR_OWNER</span>
                    </div>
                    <span class="min-w-0 truncate">{{ $place }} · {{ $provider }} · {{ $defaultDays }}d retention</span>
                </div>
            </div>
        </x-slot:visual>
    </x-site.hero>

    {{-- 01: Kinetic Live Spam Triage Conveyor (white band) --}}
    <x-site.band section="spam-triage" id="triage" tone="white" class="py-16 sm:py-20">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <div class="flex max-w-2xl flex-col gap-3">
                <div class="flex items-center gap-3">
                    <x-site.eyebrow>01 · Spam triage conveyor</x-site.eyebrow>
                    <x-site.tag>Example data</x-site.tag>
                </div>
                <h2 class="text-3xl leading-tight font-semibold tracking-tight text-balance sm:text-[2.375rem]">Spam never counts as a submission</h2>
                <p class="text-zinc-700">A hidden trap field, a rate limit and a link filter catch bots, with an invisible bot check and your own spam words when a form needs more. Caught spam waits in its own list. When a sales pitch gets through, press Block in the email: the next one from that company goes to spam too.</p>
            </div>
        </div>

        <div class="mt-8 overflow-hidden rounded-lg border border-zinc-300 bg-white">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 bg-zinc-50 px-4 py-3.5 sm:px-5">
                <div class="flex flex-wrap items-center gap-2.5 font-mono text-xs">
                    <div class="inline-flex items-center gap-2 rounded border border-green-200 bg-green-50 px-2.5 py-1.5 text-green-900">
                        <span aria-hidden="true" class="inline-block size-2 rounded-full bg-green-600"></span>
                        <span>Passed to Inbox: <strong id="triage-passed-count">{{ count($inboxRows) }}</strong></span>
                    </div>
                    <div class="inline-flex items-center gap-2 rounded border border-amber-300 bg-amber-50 px-2.5 py-1.5 text-amber-900">
                        <span aria-hidden="true" class="inline-block size-2 rounded-full bg-amber-500"></span>
                        <span>Quarantined Spam: <strong id="triage-spam-count">{{ $spamRows->count() }}</strong> (never counted)</span>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" id="triage-pause" class="cursor-pointer rounded border border-zinc-300 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-900 hover:border-zinc-500">Pause stream</button>
                    <button type="button" id="triage-add-lead" class="cursor-pointer rounded border border-zinc-300 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-900 hover:border-zinc-500">+ Inject real lead</button>
                    <button type="button" id="triage-add-bot" class="cursor-pointer rounded bg-zinc-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-zinc-700">+ Inject bot probe</button>
                </div>
            </div>

            <div class="grid divide-y divide-zinc-200 lg:grid-cols-2 lg:divide-x lg:divide-y-0">
                <div class="p-4 sm:p-5">
                    <div class="mb-3 flex items-center justify-between border-b border-zinc-200 pb-2.5">
                        <span class="flex items-center gap-2 text-xs font-semibold tracking-[0.06em] uppercase">
                            <span aria-hidden="true" class="inline-block size-2 rounded-full bg-green-600"></span>
                            Inbox &amp; Email Queue
                        </span>
                        <span class="font-mono text-[0.6875rem] text-zinc-600">Counted toward pool</span>
                    </div>
                    <div id="triage-inbox-list" class="flex flex-col gap-2.5">
                        @foreach ($inboxRows as $row)
                            <div class="vault-slide-in rounded-md border border-zinc-200 bg-white p-3.5">
                                <div class="mb-1.5 flex items-center justify-between gap-2">
                                    <span class="font-mono text-xs text-zinc-600">{{ $row['host'] }}</span>
                                    <span class="rounded border border-green-200 bg-green-50 px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-green-900">PASS · Emailed</span>
                                </div>
                                <p class="text-sm text-zinc-900">{{ $row['text'] }}</p>
                                <p class="mt-1.5 font-mono text-[0.6875rem] text-zinc-600">{{ $row['why'] }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="bg-zinc-50 p-4 sm:p-5">
                    <div class="mb-3 flex items-center justify-between border-b border-zinc-200 pb-2.5">
                        <span class="flex items-center gap-2 text-xs font-semibold tracking-[0.06em] uppercase">
                            <span aria-hidden="true" class="inline-block size-2 rounded-full bg-amber-500"></span>
                            Quarantine Vault
                        </span>
                        <span class="font-mono text-[0.6875rem] text-zinc-600">Never counted · Click Not spam to rescue</span>
                    </div>
                    <div id="triage-quarantine-list" class="flex flex-col gap-2.5">
                        @foreach ($spamRows as $row)
                            <div data-quarantine-card class="vault-slide-in rounded-md border border-zinc-200 bg-white p-3.5">
                                <div class="mb-1.5 flex items-center justify-between gap-2">
                                    <span class="font-mono text-xs text-zinc-600">{{ $row['host'] }} · {{ $row['from'] }}</span>
                                    <span class="rounded border border-amber-300 bg-amber-50 px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-amber-900">Quarantined</span>
                                </div>
                                <p data-card-msg class="text-sm text-zinc-700 line-through">{{ $row['text'] }}</p>
                                <div class="mt-2 flex flex-wrap items-center justify-between gap-2 font-mono text-[0.6875rem] text-zinc-600">
                                    <span>{{ $row['why'] }}</span>
                                    <button type="button" data-not-spam class="cursor-pointer rounded border border-zinc-300 bg-white px-2.5 py-1 font-sans text-xs font-semibold text-zinc-900 transition hover:border-zinc-900 hover:bg-zinc-900 hover:text-white">Not spam</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-3 text-xs text-zinc-600">Press Not spam to move a message back to the inbox.</p>
                </div>
            </div>
        </div>
    </x-site.band>

    {{-- 02: Delivery Watchdog & Monday Summary Digest + Multi-Site Forms List (tint band) --}}
    <x-site.band section="features" id="watchdog" tone="tint" class="flex flex-col gap-12 py-16 sm:py-20">
        <div class="flex max-w-3xl flex-col gap-3">
            <x-site.eyebrow>The form check in your care plan</x-site.eyebrow>
            <h2 class="text-3xl leading-tight font-semibold tracking-tight text-balance sm:text-[2.375rem]">Your agent moves on. FormHaven keeps watching the form.</h2>
            <p class="max-w-2xl text-zinc-700">Your client gets their messages under your agency's name, with no FormHaven account. Switch on their messages page and they also get a weekly count of the week's messages, with a link to read them.</p>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            {{-- Left card: Refusal Watchdog --}}
            <div class="flex flex-col justify-between gap-5 rounded-lg border border-zinc-300 bg-white p-5 sm:p-6">
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 pb-4">
                        <div>
                            <p class="font-mono text-[0.6875rem] tracking-[0.08em] text-zinc-600 uppercase">02 · Refusal watchdog</p>
                            <h3 class="mt-1 text-lg font-semibold">An email when a client's inbox refuses a message</h3>
                        </div>
                        <div class="flex items-center gap-2">
                            <x-site.tag>Example data</x-site.tag>
                            <button type="button" id="watchdog-reset" class="cursor-pointer rounded border border-zinc-300 bg-white px-2.5 py-1 text-xs font-semibold text-zinc-900 hover:border-zinc-900">Reset simulation</button>
                        </div>
                    </div>

                    <div id="watchdog-row" class="mt-4 rounded-md border border-amber-400 bg-amber-50 p-4 transition-colors">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="flex flex-wrap items-center gap-2 font-semibold text-zinc-900">dentist.example.com / Booking <x-app.status-badge status="attention" /></p>
                            <span id="watchdog-badge" class="rounded border border-amber-300 bg-white px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-amber-900">550 mailbox unavailable</span>
                        </div>
                        <p id="watchdog-meta" class="mt-2 text-sm text-amber-950">{{ $bounce['message'] }} <span class="block">{{ $bounce['fix'] }}</span></p>
                        <div id="watchdog-progress-track" class="mt-3 hidden h-1.5 overflow-hidden rounded-full bg-zinc-200">
                            <div id="watchdog-progress-fill" class="vault-progress h-full w-0 bg-green-600 transition-all duration-500"></div>
                        </div>
                        <div id="watchdog-controls" class="mt-3 flex flex-wrap items-center gap-2 border-t border-amber-200 pt-3">
                            <label for="watchdog-email" class="sr-only">Updated recipient address</label>
                            <input id="watchdog-email" type="email" value="appointments@dentist.example.com" class="min-w-[14rem] flex-1 rounded border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900">
                            <button type="button" id="watchdog-retry" class="cursor-pointer rounded bg-zinc-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-zinc-700">Send again</button>
                        </div>
                    </div>

                    <div class="mt-3 rounded-md border border-zinc-200 bg-zinc-50 px-4 py-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-sm font-semibold">bakery.example.com / Contact</span>
                            <span class="rounded border border-green-200 bg-green-50 px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-green-900">250 Accepted</span>
                        </div>
                        <p class="mt-1 font-mono text-xs text-zinc-600">Recipient: orders@bakery.example.com · Last submission 12m ago</p>
                    </div>

                    <div class="mt-3 rounded-md border border-zinc-200 bg-zinc-50 px-4 py-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-sm font-semibold">estate-agent.example.net / Viewing request</span>
                            <span class="rounded border border-green-200 bg-green-50 px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-green-900">250 Accepted</span>
                        </div>
                        <p class="mt-1 font-mono text-xs text-zinc-600">Recipient: viewings@estate-agent.example.net · Last submission 1h ago</p>
                    </div>
                </div>

                <p class="text-xs leading-relaxed text-zinc-600">You get an email naming the address and the reason. Even on a form set to keep nothing, the refused message stays saved: fix the address and press Send again. A closed mailbox shows up from the second message on; spam folders are outside our sight.</p>
            </div>

            {{-- Right card: Monday Summary Digest --}}
            <div class="flex flex-col justify-between gap-5 rounded-lg border border-zinc-300 bg-white p-5 sm:p-6">
                <div>
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-zinc-200 pb-4">
                        <div>
                            <p class="font-mono text-[0.6875rem] tracking-[0.08em] text-zinc-600 uppercase">From: FormHaven · Monday</p>
                            <h3 class="mt-1 text-lg font-semibold">Your forms last week: {{ $digestWeek }} messages, {{ $digestLook->count() }} forms need a look</h3>
                        </div>
                        <x-site.tag>Example data</x-site.tag>
                    </div>

                    <div class="mt-4 rounded-md border border-amber-300 bg-amber-50 p-3.5 text-sm">
                        <p class="font-semibold text-amber-950">Needs a look</p>
                        <ul class="mt-1.5 flex flex-col gap-1.5 text-zinc-800">
                            @foreach ($digestLook as $form)
                                <li><strong class="font-semibold">{{ $form['name'] }}</strong> ({{ $form['host'] }}): {{ $form['problem']['message'] }} {{ $form['problem']['fix'] }}</li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="mt-3 flex flex-col gap-2">
                        @foreach ($allForms as $form)
                            <details class="group rounded-md border border-zinc-200 bg-zinc-50 open:bg-white" @if ($loop->first) open @endif>
                                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-3.5 py-2.5 text-sm font-medium [&::-webkit-details-marker]:hidden">
                                    <span><span class="font-semibold text-zinc-900">{{ $form['host'] }}</span> <span class="text-zinc-600">· {{ $form['name'] }}</span></span>
                                    <span class="font-mono text-xs text-zinc-700">{{ $form['week'] }} {{ $form['week'] === 1 ? 'message' : 'messages' }}</span>
                                </summary>
                                <div class="border-t border-zinc-200 px-3.5 py-2.5 font-mono text-xs text-zinc-600">
                                    {{ $form['week'] }} {{ $form['week'] === 1 ? 'message' : 'messages' }} ({{ $form['before'] }} the week before){{ $form['spam'] ? ', '.$form['spam'].' spam caught' : ', 0 spam caught' }} · /f/{{ $form['id'] }}
                                </div>
                            </details>
                        @endforeach
                    </div>
                </div>

                <p class="text-xs text-zinc-600">It lists each site's messages for the past week and names any form that needs a look, including one that went quiet, so you find a broken form before your client does. Turn it off in Settings.</p>
            </div>
        </div>

        {{-- Multi-site single-login status table --}}
        <div class="flex flex-col gap-4">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h3 class="text-xl font-semibold tracking-tight">Every client site in one list, and every form says how it is doing</h3>
                    <p class="mt-1 text-sm text-zinc-700">One login shows every client site. A form whose messages an inbox refused says so, and so does one that went quiet.</p>
                </div>
                <x-site.tag>Example data</x-site.tag>
            </div>
            <div class="overflow-x-auto rounded-lg border border-zinc-300 bg-white">
                <table class="w-full min-w-[46rem] text-left text-sm">
                    <caption class="sr-only">Example of the forms list in the dashboard</caption>
                    <thead class="bg-zinc-50 font-mono text-[0.6875rem] tracking-[0.1em] text-zinc-600 uppercase">
                        <tr>
                            <th scope="col" class="border-b border-zinc-200 px-4 py-3 font-medium">Site and form</th>
                            <th scope="col" class="border-b border-zinc-200 px-4 py-3 font-medium">Address</th>
                            <th scope="col" class="border-b border-zinc-200 px-4 py-3 font-medium">Last submission</th>
                            <th scope="col" class="border-b border-zinc-200 px-4 py-3 text-right font-medium">This month</th>
                            <th scope="col" class="border-b border-zinc-200 px-4 py-3 font-medium">Status</th>
                        </tr>
                    </thead>
                    @foreach ($exampleSites as $host => $forms)
                        @php($lastAt = collect($forms)->pluck('last')->filter()->max())
                        <tbody class="border-t border-zinc-200 first-of-type:border-t-0">
                            <tr>
                                <th scope="rowgroup" class="px-4 py-3 font-semibold whitespace-nowrap">{{ $host }} <span class="font-normal text-zinc-600">· {{ count($forms) }} {{ Str::plural('form', count($forms)) }}</span></th>
                                <td></td>
                                <td class="px-4 py-3 whitespace-nowrap text-zinc-600">{{ $lastAt?->diffForHumans() }}</td>
                                <td class="px-4 py-3 text-right font-semibold tabular-nums">{{ number_format(collect($forms)->sum('month')) }}</td>
                                <td></td>
                            </tr>
                            @foreach ($forms as $form)
                                <tr class="border-t border-zinc-100 bg-zinc-50/60">
                                    <td class="py-2.5 pr-4 pl-9 font-medium whitespace-nowrap">{{ $form['name'] }}</td>
                                    <td class="px-4 py-2.5 font-mono text-xs whitespace-nowrap text-zinc-600">/f/{{ $form['id'] }}</td>
                                    <td class="px-4 py-2.5 whitespace-nowrap text-zinc-600">{{ $form['last']?->diffForHumans() ?? 'None yet' }}</td>
                                    <td class="px-4 py-2.5 text-right tabular-nums">{{ number_format($form['month']) }}</td>
                                    <td class="px-4 py-2.5"><x-app.status-badge :status="$form['status']" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
        </div>
    </x-site.band>

    {{-- 03: EU Storage & Interactive Privacy Policy Generator (white band) --}}
    <x-site.band section="privacy-generator" id="privacy-gen" tone="white" class="py-16 sm:py-20">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <div class="flex max-w-2xl flex-col gap-3">
                <div class="flex items-center gap-3">
                    <x-site.eyebrow>03 · EU storage and privacy text</x-site.eyebrow>
                    <x-site.tag>Example data</x-site.tag>
                </div>
                <h2 class="text-3xl leading-tight font-semibold tracking-tight text-balance sm:text-[2.375rem]">The privacy text, written for you</h2>
                <p class="text-zinc-700">Each form gives you the paragraph for the site's privacy policy, with the real storage place ({{ $provider }}, {{ $place }}) and retention filled in. English, Dutch, German, French, Spanish, Italian, Portuguese and Polish. Your agent can fetch it too.</p>
            </div>
        </div>

        <div class="mt-8 grid items-start gap-6 lg:grid-cols-[0.9fr_1.1fr]">
            <div class="rounded-lg border border-zinc-300 bg-zinc-50 p-5 sm:p-6">
                <div class="flex items-center justify-between gap-3">
                    <label for="privacy-retention-range" class="text-sm font-semibold text-zinc-900">Retention period</label>
                    <span id="privacy-retention-label" class="font-mono text-sm font-semibold text-zinc-900">{{ $defaultDays }} days</span>
                </div>

                <input id="privacy-retention-range" type="range" min="{{ $minDays }}" max="{{ $maxDays }}" value="{{ $defaultDays }}" class="mt-3 w-full cursor-pointer accent-zinc-900">

                <div class="mt-3 flex flex-wrap gap-2">
                    <button type="button" data-retention-preset="7" class="cursor-pointer rounded border border-zinc-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-zinc-700 hover:border-zinc-900 hover:text-zinc-900">7d</button>
                    <button type="button" data-retention-preset="{{ $defaultDays }}" class="cursor-pointer rounded border border-zinc-900 bg-zinc-900 px-2.5 py-1.5 text-xs font-semibold text-white">{{ $defaultDays }}d (default)</button>
                    <button type="button" data-retention-preset="90" class="cursor-pointer rounded border border-zinc-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-zinc-700 hover:border-zinc-900 hover:text-zinc-900">90d</button>
                    <button type="button" data-retention-preset="365" class="cursor-pointer rounded border border-zinc-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-zinc-700 hover:border-zinc-900 hover:text-zinc-900">365d</button>
                    <button type="button" id="privacy-keep-none" class="cursor-pointer rounded border border-zinc-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-zinc-700 hover:border-zinc-900 hover:text-zinc-900">Keep none</button>
                </div>

                <div class="mt-5 border-t border-zinc-200 pt-5">
                    <p class="mb-2.5 text-sm font-semibold text-zinc-900">Language</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach (\App\Support\PrivacyText::LANGUAGES as $lang)
                            <button type="button" data-privacy-lang="{{ $lang }}" title="{{ \App\Support\PrivacyText::LANGUAGE_NAMES[$lang] }}" class="cursor-pointer rounded border px-3 py-1.5 font-mono text-xs font-semibold uppercase transition {{ $loop->first ? 'border-zinc-900 bg-zinc-900 text-white' : 'border-zinc-300 bg-white text-zinc-700 hover:border-zinc-900 hover:text-zinc-900' }}">{{ $lang }}</button>
                        @endforeach
                    </div>
                </div>

                <p class="mt-5 rounded-md border border-zinc-200 bg-white p-3 text-xs text-zinc-600">
                    Your AI agent can also fetch this paragraph with <span class="font-mono font-semibold text-zinc-900">get_privacy_text</span> or <span class="font-mono font-semibold text-zinc-900">GET /api/v1/forms/{id}/privacy-text</span>.
                </p>
            </div>

            <div class="rounded-lg border border-zinc-300 bg-white p-5 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 pb-4">
                    <div>
                        <p class="font-mono text-[0.6875rem] tracking-[0.08em] text-zinc-600 uppercase">Privacy text for this form</p>
                        <p id="privacy-heading-preview" class="mt-0.5 font-semibold text-zinc-900">{{ $privacy['en']['heading'] }}</p>
                    </div>
                    <button type="button" id="privacy-copy-btn" class="cursor-pointer rounded bg-zinc-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-zinc-700">Copy text</button>
                </div>

                @foreach ($privacy as $lang => $text)
                    <div lang="{{ $lang }}" data-privacy-panel="{{ $lang }}" @class([
                        'py-4 text-sm leading-relaxed text-zinc-700',
                        'hidden' => ! $loop->first,
                    ])>
                        <p class="font-semibold text-zinc-900">{{ $text['heading'] }}</p>
                        <p data-privacy-paragraph class="mt-2">{!! $highlight($lang, $text['paragraph']) !!}</p>
                    </div>
                @endforeach

                <p id="privacy-caption" class="border-t border-zinc-200 pt-3 text-xs text-zinc-600">Generated for an example form that keeps messages {{ $defaultDays }} days. Yours is filled in from your form's own settings.</p>
            </div>
        </div>
    </x-site.band>

    {{-- 04: 12-Tool MCP Command Deck (Obsidian dark band) --}}
    <x-site.band section="mcp-api" id="agents" tone="dark" class="py-16 sm:py-20">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <div class="flex max-w-2xl flex-col gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <x-site.eyebrow dark>04 · MCP server and REST API</x-site.eyebrow>
                    <span class="font-mono text-xs text-green-400">{{ url('/mcp') }}</span>
                </div>
                <h2 class="text-3xl leading-tight font-semibold tracking-tight text-white sm:text-[2.375rem]">Everything after setup, your agent can do too</h2>
                <p class="text-zinc-300">It hands you the privacy text for your site in English, Dutch, German, French, Spanish, Italian, Portuguese or Polish, filled in from the form's real settings. The same works through a plain REST API. Everything an agent needs to start is in <a href="{{ route('llms') }}" class="text-white underline">llms.txt</a>.</p>
            </div>
        </div>

        {{-- Decorative continuous horizontal marquee ribbon (aria-hidden, no data-tools) --}}
        <div aria-hidden="true" class="vault-marquee mt-8 overflow-hidden border-y border-zinc-800 bg-zinc-900/70 py-3">
            <div class="vault-marquee-track flex w-max gap-2.5">
                @for ($copyIndex = 0; $copyIndex < 2; $copyIndex++)
                    @foreach ($tools as $tool)
                        <button type="button" tabindex="-1" data-marquee-tool="{{ $tool }}" class="inline-flex cursor-pointer items-center gap-2 rounded border border-zinc-800 bg-zinc-950 px-3 py-1.5 font-mono text-xs whitespace-nowrap text-zinc-300 transition hover:border-zinc-500 hover:text-white">
                            <span class="inline-block size-1.5 rounded-full bg-green-500"></span>
                            <span>{{ $tool }}</span>
                        </button>
                    @endforeach
                @endfor
            </div>
        </div>

        <div class="mt-8 grid gap-6 lg:grid-cols-[0.85fr_1.15fr]">
            <div>
                <p id="mcp-tools" class="mb-3 font-mono text-[0.6875rem] tracking-[0.12em] text-zinc-400 uppercase">MCP tools</p>
                <ul data-tools aria-labelledby="mcp-tools" class="grid grid-cols-2 gap-2 font-mono text-xs sm:text-[0.8125rem]">
                    @foreach ($tools as $tool)
                        <li data-tool="{{ $tool }}" tabindex="0" role="button" @class([
                            'cursor-pointer rounded-md border px-3 py-2.5 transition [overflow-wrap:anywhere]',
                            'border-white bg-white font-semibold text-zinc-950' => $loop->first,
                            'border-zinc-800 bg-zinc-900 text-zinc-200 hover:border-zinc-500 hover:text-white' => ! $loop->first,
                        ])>{{ $tool }}</li>
                    @endforeach
                </ul>
            </div>

            <div class="overflow-hidden rounded-lg border border-zinc-800 bg-zinc-900">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-800 bg-zinc-950 px-4 py-3">
                    <div>
                        <p id="mcp-inspector-rest" class="font-mono text-[0.6875rem] text-zinc-400">{{ $mcpCatalog[0]['rest'] }}</p>
                        <p id="mcp-inspector-name" class="font-mono text-base font-semibold text-white">{{ $mcpCatalog[0]['name'] }}</p>
                    </div>
                    <span class="rounded border border-zinc-700 bg-zinc-900 px-2 py-0.5 font-mono text-[0.625rem] tracking-[0.06em] text-zinc-300 uppercase">MCP + REST Parity</span>
                </div>

                <div class="grid gap-4 p-4 sm:p-5">
                    <p id="mcp-inspector-desc" class="text-sm leading-relaxed text-zinc-300">{{ $mcpCatalog[0]['desc'] }}</p>
                    <div>
                        <p class="mb-1.5 font-mono text-[0.6875rem] tracking-[0.06em] text-zinc-400 uppercase">MCP tool call payload</p>
                        <pre id="mcp-inspector-payload" class="overflow-x-auto rounded-md border border-zinc-800 bg-zinc-950 p-3 font-mono text-xs leading-relaxed text-zinc-200">{{ json_encode($mcpCatalog[0]['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                    </div>
                    <div>
                        <p class="mb-1.5 font-mono text-[0.6875rem] tracking-[0.06em] text-zinc-400 uppercase">Example response</p>
                        <pre id="mcp-inspector-response" class="overflow-x-auto rounded-md border border-zinc-800 bg-zinc-950 p-3 font-mono text-xs leading-relaxed text-zinc-200">{{ json_encode($mcpCatalog[0]['response'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                    </div>
                </div>
            </div>
        </div>
    </x-site.band>

    {{-- 05: After the Visitor Presses Send + Real Live Demo Form (tint band) --}}
    <x-site.band section="how-it-works" id="how-it-works" tone="tint" class="flex flex-col gap-9 py-16 sm:py-20">
        <div class="flex flex-col gap-3">
            <x-site.eyebrow>05 · After the visitor presses Send</x-site.eyebrow>
            <h2 class="text-3xl leading-tight font-semibold tracking-tight sm:text-[2.375rem]">Five steps, each one visible to you</h2>
        </div>

        <ol class="grid gap-px overflow-hidden rounded-lg border border-zinc-300 bg-zinc-200 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
            @foreach ([
                ['Received', 'The form posts to its address', 'Plain HTML, or a fetch call that gets JSON back. Every input just needs a name.'],
                ['Spam check', 'Bots go to the spam list', 'A hidden trap field, a rate limit and a link filter. Spam never counts as a submission.'],
                ['Stored', 'Saved on EU servers', $provider.' in '.$place.'. It shows in your dashboard right away.'],
                ['Emailed', 'In your inbox, Reply goes to the visitor', 'If an inbox refuses it, you get an email naming the address and the reason.'],
                ['Deleted', 'Gone after the days you set', $defaultDays.' by default, anything from '.$minDays.' to '.$maxDays.' per form. Older ones are deleted every night.'],
            ] as $i => [$tag, $heading, $text])
                <li class="flex flex-col gap-2 bg-white p-5">
                    <span class="font-mono text-xs text-zinc-600 uppercase">{{ sprintf('%02d', $i + 1) }} {{ $tag }}</span>
                    <strong class="text-base font-semibold text-zinc-900">{{ $heading }}</strong>
                    <span class="text-sm text-zinc-700">{{ $text }}</span>
                </li>
            @endforeach
        </ol>

        <div id="demo" class="grid scroll-mt-20 overflow-hidden rounded-lg border border-zinc-300 bg-white lg:grid-cols-2">
            <div class="flex flex-col gap-4 p-6 sm:p-8">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-2xl font-semibold tracking-tight">Try it: send this form</h3>
                    <x-site.tag>Interactive demo</x-site.tag>
                </div>
                <p class="max-w-md text-sm text-zinc-700">It posts to FormHaven's demo address and runs the same checks a real form does. The log shows each step your visitor's message goes through. The demo stores and emails nothing.</p>
                <form id="demo-form" action="{{ route('demo') }}" method="POST" class="mt-1 flex max-w-md flex-col gap-3.5">
                    <label class="flex flex-col gap-1.5 text-sm font-medium">Your email
                        <input type="email" name="email" placeholder="you@agency.example" class="rounded border border-zinc-300 bg-white px-3.5 py-2.5 text-base font-normal">
                    </label>
                    <label class="flex flex-col gap-1.5 text-sm font-medium">Message
                        <textarea name="message" rows="3" placeholder="Testing FormHaven" class="rounded border border-zinc-300 bg-white px-3.5 py-2.5 text-base font-normal"></textarea>
                    </label>
                    <label class="flex cursor-pointer items-center gap-2 text-xs text-zinc-600">
                        <input type="checkbox" id="demo-bot-toggle" class="accent-zinc-900">
                        <span>Simulate bot filling hidden <span class="font-mono">_gotcha</span> trap field</span>
                    </label>
                    <input type="text" id="demo-gotcha" name="_gotcha" hidden tabindex="-1" autocomplete="off">
                    <button type="submit" {{ \App\Support\Umami::click('how-it-works', 'demo') }} class="cursor-pointer self-start rounded bg-zinc-900 px-5 py-3 text-sm font-semibold text-white hover:bg-zinc-700">Send test message</button>
                </form>
            </div>
            <div class="flex flex-col justify-between bg-zinc-950 p-6 font-mono text-xs leading-relaxed text-zinc-200 sm:p-8" aria-live="polite">
                <div>
                    <div class="mb-3 flex items-center justify-between border-b border-zinc-800 pb-2.5 text-[0.6875rem] tracking-[0.08em] text-zinc-400 uppercase">
                        <span>What happened to your message</span>
                        <span>POST {{ route('demo', [], false) }}</span>
                    </div>
                    <ol id="demo-log" class="grid gap-2">
                        <li class="text-zinc-400">Waiting for you to press Send.</li>
                    </ol>
                </div>
                <p class="mt-6 border-t border-zinc-800 pt-3 text-[0.6875rem] text-zinc-500">Live response from FormHaven's demo endpoint. Stores and emails nothing.</p>
            </div>
        </div>
    </x-site.band>

    {{-- 06: EU Data Location Comparison (white band) --}}
    <x-site.band section="comparison-table" tone="white" class="flex flex-col gap-6 py-16 sm:py-20">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-3">
                <x-site.eyebrow>06 · Data location</x-site.eyebrow>
                <h2 class="text-3xl leading-tight font-semibold tracking-tight sm:text-[2.375rem]">Where the submissions live</h2>
                <p class="max-w-3xl text-zinc-700">Your client asks where their visitors' messages are stored. Here is the answer for us and for the form backends you are likely comparing, taken from each one's own pages.</p>
            </div>
            <div class="flex flex-wrap gap-2" role="group" aria-label="Filter services">
                <button type="button" data-compare-filter="all" class="cursor-pointer rounded border border-zinc-900 bg-zinc-900 px-3 py-1.5 text-xs font-semibold text-white">All 8</button>
                <button type="button" data-compare-filter="eu-storage" class="cursor-pointer rounded border border-zinc-300 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-700 hover:border-zinc-900">EU storage</button>
                <button type="button" data-compare-filter="eu-company" class="cursor-pointer rounded border border-zinc-300 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-700 hover:border-zinc-900">EU company</button>
            </div>
        </div>

        <div class="overflow-x-auto rounded-lg border border-zinc-300">
            <table class="w-full min-w-[44rem] text-left text-sm">
                <thead class="bg-zinc-50 font-mono text-[0.6875rem] tracking-[0.1em] text-zinc-600 uppercase">
                    <tr><th scope="col" class="border-b border-zinc-200 px-4 py-3 font-medium">Service</th><th scope="col" class="border-b border-zinc-200 px-4 py-3 font-medium">Where submissions are stored</th><th scope="col" class="border-b border-zinc-200 px-4 py-3 font-medium">Company based in</th><th scope="col" class="border-b border-zinc-200 px-4 py-3 font-medium">Source</th></tr>
                </thead>
                <tbody id="compare-tbody" class="[&>tr+tr]:border-t [&>tr+tr]:border-zinc-200">
                    <tr data-eu-storage="1" data-eu-company="1" class="bg-zinc-100"><td class="px-4 py-3.5 font-semibold">FormHaven</td><td class="px-4 py-3.5 font-semibold">Hetzner, Germany</td><td class="px-4 py-3.5">Netherlands</td><td class="px-4 py-3.5"><a href="{{ route('legal', 'subprocessors') }}" class="underline">Subprocessors</a></td></tr>
                    <tr data-eu-storage="0" data-eu-company="0"><td class="px-4 py-3.5 font-medium">Formspree</td><td class="px-4 py-3.5">United States</td><td class="px-4 py-3.5">United States</td><td class="px-4 py-3.5"><x-ext-link class="underline" href="https://formspree.io/legal/privacy-policy">Privacy policy</x-ext-link></td></tr>
                    <tr data-eu-storage="1" data-eu-company="1"><td class="px-4 py-3.5 font-medium">Formspark</td><td class="px-4 py-3.5">AWS and Hetzner, Ireland and Germany</td><td class="px-4 py-3.5">Belgium</td><td class="px-4 py-3.5"><x-ext-link class="underline" href="https://formspark.io/legal/dpa/">DPA</x-ext-link></td></tr>
                    <tr data-eu-storage="0" data-eu-company="0"><td class="px-4 py-3.5 font-medium">Web3Forms</td><td class="px-4 py-3.5">Several providers, Hetzner among them</td><td class="px-4 py-3.5">India</td><td class="px-4 py-3.5"><x-ext-link class="underline" href="https://web3forms.com/privacy">Privacy policy</x-ext-link></td></tr>
                    <tr data-eu-storage="0" data-eu-company="0"><td class="px-4 py-3.5 font-medium">Basin</td><td class="px-4 py-3.5">DigitalOcean, Canada (backups in Germany)</td><td class="px-4 py-3.5">Canada</td><td class="px-4 py-3.5"><x-ext-link class="underline" href="https://usebasin.com/gdpr">GDPR page</x-ext-link></td></tr>
                    <tr data-eu-storage="1" data-eu-company="1"><td class="px-4 py-3.5 font-medium">nForms</td><td class="px-4 py-3.5">Cloudflare D1, EU jurisdiction</td><td class="px-4 py-3.5">Germany</td><td class="px-4 py-3.5"><x-ext-link class="underline" href="https://nforms.eu/privacy">Privacy policy</x-ext-link></td></tr>
                    <tr data-eu-storage="0" data-eu-company="0"><td class="px-4 py-3.5 font-medium">Formcarry</td><td class="px-4 py-3.5">DigitalOcean, Frankfurt, Germany. File attachments at AWS, listed as United States</td><td class="px-4 py-3.5">United States</td><td class="px-4 py-3.5"><x-ext-link class="underline" href="https://formcarry.com/legal/data-processing-agreement">DPA</x-ext-link></td></tr>
                    <tr data-eu-storage="1" data-eu-company="0"><td class="px-4 py-3.5 font-medium">Forminit (was Getform)</td><td class="px-4 py-3.5">AWS, Ireland</td><td class="px-4 py-3.5">United Kingdom</td><td class="px-4 py-3.5"><x-ext-link class="underline" href="https://forminit.com/">Home page</x-ext-link></td></tr>
                </tbody>
            </table>
        </div>
        <p class="text-sm text-zinc-600">Checked on 27 October 2026, Formspark on 3 November 2026, nForms and Formcarry on 12 November 2026. Spot something out of date? Email <a href="mailto:{{ config('legal.support_email') }}" class="underline">{{ config('legal.support_email') }}</a> and we correct it.</p>
    </x-site.band>

    {{-- 07: Security and Privacy Specs (tint band) --}}
    <x-site.band section="security" tone="tint" class="flex flex-wrap gap-x-14 gap-y-8 py-16 sm:py-20">
        <div class="flex min-w-0 flex-[1_1_22rem] flex-col gap-3.5">
            <x-site.eyebrow>07 · Security and privacy</x-site.eyebrow>
            <h2 class="text-3xl leading-tight font-semibold tracking-tight text-balance sm:text-[2.375rem]">The answers your client's privacy file asks for</h2>
            <p class="max-w-md text-zinc-700">Named providers and places, and paperwork you can forward without rewriting it.</p>
            <a href="{{ route('legal', 'dpa') }}" class="self-start py-2 font-medium underline">Read the data processing agreement</a>
        </div>
        <div class="min-w-0 flex-[2_1_34rem] overflow-hidden rounded-lg border border-zinc-300 bg-white">
            <table class="w-full text-left text-[0.9375rem]">
                <caption class="sr-only">Where messages go and who handles them</caption>
                <tbody class="[&>tr+tr]:border-t [&>tr+tr]:border-zinc-200">
                    @foreach ([
                        ['Where messages are stored', e($provider.', '.$place)],
                        ['How long they are kept', e($defaultDays.' days by default, '.$minDays.' to '.$maxDays.' per form. Older ones are deleted every night.')],
                        ['Agreement', 'A <a href="'.e(route('legal', 'dpa')).'" class="underline">data processing agreement</a> on every account'],
                        ['Other companies involved', 'A public <a href="'.e(route('legal', 'subprocessors')).'" class="underline">subprocessor list</a>'],
                        ['Run by', e(config('legal.entity').', '.config('legal.country.en').', KvK '.config('legal.kvk'))],
                    ] as [$label, $value])
                        <tr>
                            <th scope="row" class="w-[38%] bg-zinc-50 px-5 py-4 align-top font-mono text-xs font-medium tracking-[0.08em] text-zinc-700 uppercase">{{ $label }}</th>
                            <td class="px-5 py-4 align-top">{!! $value !!}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-site.band>

    {{-- 08: Pricing Preview (white band) --}}
    <x-site.band section="pricing" tone="white" class="flex flex-col gap-10 py-16 sm:py-20">
        <div class="flex flex-wrap gap-x-14 gap-y-8">
            <div class="flex min-w-0 flex-[1_1_22rem] flex-col gap-4">
                <x-site.eyebrow>08 · Price</x-site.eyebrow>
                <h2 class="text-3xl leading-tight font-semibold tracking-tight text-balance sm:text-[2.375rem]">{{ $one }} per form a month, {{ $lower }} from the {{ $from }}</h2>
                <p class="max-w-lg text-zinc-700">The forms sit on your account and your bill; your client only confirms their address. Every feature on every form. Add a form and the bill follows from that day; delete one and it goes down.</p>
                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('register') }}" {{ \App\Support\Umami::click('pricing', 'signup') }} class="rounded bg-zinc-900 px-5 py-3 text-sm font-semibold text-white hover:bg-zinc-700">Start {{ $trial }}-day free trial</a>
                    <a href="{{ route('pricing') }}" {{ \App\Support\Umami::click('pricing', 'pricing') }} class="px-1 py-3 text-sm font-medium underline">See pricing</a>
                </div>
            </div>
            <div class="min-w-0 flex-[1_1_28rem] self-start overflow-x-auto rounded-lg border border-zinc-300 bg-white">
                <table class="w-full text-left tabular-nums">
                    <caption class="sr-only">What your bill comes to</caption>
                    <thead class="bg-zinc-50 font-mono text-[0.6875rem] tracking-[0.1em] text-zinc-600 uppercase">
                        <tr><th scope="col" class="border-b border-zinc-200 px-3 sm:px-4.5 py-3 font-medium">Forms</th><th scope="col" class="border-b border-zinc-200 px-3 sm:px-4.5 py-3 font-medium">Submissions a month</th><th scope="col" class="border-b border-zinc-200 px-3 sm:px-4.5 py-3 text-right font-medium">You pay</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($examples as $forms)
                            <tr class="border-zinc-200 not-first:border-t">
                                <td class="px-3 sm:px-4.5 py-3.5 font-semibold whitespace-nowrap">{{ $forms === $perForm['min_forms'] ? '1 to '.$forms : $forms }}</td>
                                <td class="px-3 sm:px-4.5 py-3.5 text-zinc-700">{{ number_format($forms * $perForm['submissions']) }}</td>
                                <td class="px-3 sm:px-4.5 py-3.5 text-right whitespace-nowrap"><span class="block font-semibold">{{ $bill::format($bill::monthly($forms)) }} a month</span><span class="block text-sm text-zinc-600">or {{ $bill::format($bill::yearly($forms)) }} a year</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-4">
                <p class="font-mono text-[0.6875rem] tracking-[0.08em] text-zinc-600 uppercase">Free trial</p>
                <p class="mt-1 text-lg font-semibold">{{ $trial }} days, no card needed</p>
                <p class="mt-0.5 text-sm text-zinc-600">Up to {{ $trialForms }} forms during the trial.</p>
            </div>
            <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-4">
                <p class="font-mono text-[0.6875rem] tracking-[0.08em] text-zinc-600 uppercase">Minimum bill</p>
                <p class="mt-1 text-lg font-semibold">{{ $bill::format($bill::monthly($perForm['min_forms'])) }} a month</p>
                <p class="mt-0.5 text-sm text-zinc-600">For at least {{ $perForm['min_forms'] }} forms ({{ number_format($perForm['min_forms'] * $perForm['submissions']) }} submissions).</p>
            </div>
            <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-4">
                <p class="font-mono text-[0.6875rem] tracking-[0.08em] text-zinc-600 uppercase">Volume rate</p>
                <p class="mt-1 text-lg font-semibold">{{ $lower }} per form a month</p>
                <p class="mt-0.5 text-sm text-zinc-600">From the {{ $from }} form onward, every feature included.</p>
            </div>
        </div>
    </x-site.band>

    {{-- 09: Questions FAQ Accordion (tint band) --}}
    <x-site.band section="faq" id="faq" tone="tint" class="flex flex-wrap gap-x-10 gap-y-6 py-16 sm:py-20">
        <div class="flex flex-[1_1_15rem] flex-col gap-2">
            <x-site.eyebrow>09 · Questions</x-site.eyebrow>
            <h2 class="text-3xl leading-tight font-semibold tracking-tight sm:text-[2.375rem]">Questions</h2>
        </div>
        <dl id="home-faq" class="grid min-w-0 flex-[3_1_32rem] gap-3">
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
                    </dt><dd class="px-5 pb-4 text-sm leading-relaxed text-zinc-700">{!! $answer !!}</dd>
                </div>
            @endforeach
        </dl>
    </x-site.band>

    <script>
        (() => {
            const faq = document.getElementById('home-faq');
            if (!faq) return;
            faq.querySelectorAll('[data-faq-item]').forEach((item, index) => {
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

    {{-- Closing Band --}}
    <x-site.cta-band title="Get the next site's form working today" />

    <script>
        (() => {
            const reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            // 1. Hero Animated Agent Session Terminal
            const stepButtons = document.querySelectorAll('[data-hero-step]');
            const progressFill = document.getElementById('hero-console-progress');
            const apiStatus = document.getElementById('hero-api-status');
            const apiLine = document.getElementById('hero-api-line');
            const activateBar = document.getElementById('hero-activate-bar');
            const activateTitle = document.getElementById('hero-activate-title');
            const activateSub = document.getElementById('hero-activate-sub');
            const activateBtn = document.getElementById('hero-activate-btn');
            const liveBox = document.getElementById('hero-live-box');
            const telemetryLed = document.getElementById('hero-telemetry-led');
            const telemetryState = document.getElementById('hero-telemetry-state');
            const replayBtn = document.getElementById('hero-console-replay');
            let heroTimer = null;

            const setHeroStep = (step) => {
                stepButtons.forEach((btn) => {
                    const active = Number(btn.dataset.heroStep) === step;
                    btn.className = active
                        ? 'cursor-pointer rounded border border-white bg-white px-2 py-1 font-semibold text-zinc-950 transition'
                        : 'cursor-pointer rounded border border-zinc-800 bg-zinc-900 px-2 py-1 text-zinc-400 transition hover:border-zinc-600 hover:text-white';
                });

                if (step === 1) {
                    progressFill.style.width = '22%';
                    apiStatus.textContent = 'queued';
                    apiStatus.className = 'shrink-0 whitespace-nowrap text-zinc-400';
                    apiLine.textContent = 'Agent reading {{ url('/llms.txt') }}...';
                    activateBar.className = 'flex flex-wrap items-center justify-between gap-3 rounded-md border border-zinc-700 bg-zinc-950 px-3.5 py-3 transition-colors';
                    activateTitle.textContent = 'Owner confirmation required';
                    activateSub.textContent = 'Waiting for POST {{ url('/api/v1/start') }} response';
                    activateBtn.disabled = true;
                    activateBtn.textContent = 'Activate form';
                    liveBox.classList.add('invisible', 'opacity-0', 'pointer-events-none');
                    liveBox.classList.remove('opacity-100');
                    liveBox.setAttribute('aria-hidden', 'true');
                    telemetryLed.className = 'vault-led inline-block size-2 rounded-full bg-amber-400';
                    telemetryState.textContent = 'AGENT_PARSING_PROMPT';
                } else if (step === 2 || step === 3) {
                    progressFill.style.width = '100%';
                    apiStatus.textContent = '201 "status": "waiting_for_owner"';
                    apiStatus.className = 'shrink-0 whitespace-nowrap text-amber-300';
                    apiLine.textContent = '{"status":"waiting_for_owner","claim_url":"{{ url('/claim/act_94m2') }}"}';
                    activateBar.className = 'flex flex-wrap items-center justify-between gap-3 rounded-md border border-zinc-700 bg-zinc-950 px-3.5 py-3 transition-colors';
                    activateTitle.textContent = step === 3 ? 'Ready for your click' : 'Owner confirmation required';
                    activateSub.textContent = 'Press Activate form to switch this endpoint live';
                    activateBtn.disabled = false;
                    activateBtn.textContent = 'Activate form';
                    liveBox.classList.add('invisible', 'opacity-0', 'pointer-events-none');
                    liveBox.classList.remove('opacity-100');
                    liveBox.setAttribute('aria-hidden', 'true');
                    telemetryLed.className = 'vault-led inline-block size-2 rounded-full bg-amber-400';
                    telemetryState.textContent = 'WAITING_FOR_OWNER';
                } else if (step === 4) {
                    progressFill.style.width = '100%';
                    apiStatus.textContent = '200 Active';
                    apiStatus.className = 'shrink-0 whitespace-nowrap text-green-400';
                    apiLine.textContent = '{"status":"active","id":"k3v9q2mz7hx1wd4p","retention_days":{{ $defaultDays }}}';
                    activateBar.className = 'flex flex-wrap items-center justify-between gap-3 rounded-md border border-green-700/70 bg-green-950/30 px-3.5 py-3 transition-colors';
                    activateTitle.textContent = 'Form activated by owner';
                    activateSub.textContent = 'Endpoint live and accepting submissions';
                    activateBtn.disabled = true;
                    activateBtn.textContent = 'Activated';
                    liveBox.classList.remove('invisible', 'opacity-0', 'pointer-events-none');
                    liveBox.classList.add('opacity-100');
                    liveBox.removeAttribute('aria-hidden');
                    telemetryLed.className = 'vault-led inline-block size-2 rounded-full bg-green-500';
                    telemetryState.textContent = 'LIVE · ACCEPTING SUBMISSIONS';
                }
            };

            const playHeroSequence = () => {
                if (heroTimer) {
                    clearInterval(heroTimer);
                    heroTimer = null;
                }
                if (reducedMotion) {
                    setHeroStep(2);
                    return;
                }
                setHeroStep(1);
                let next = 2;
                heroTimer = setInterval(() => {
                    setHeroStep(next);
                    if (next === 2) {
                        next = 4;
                    } else {
                        clearInterval(heroTimer);
                        heroTimer = null;
                    }
                }, 1400);
            };

            stepButtons.forEach((btn) => {
                btn.addEventListener('click', () => {
                    if (heroTimer) {
                        clearInterval(heroTimer);
                        heroTimer = null;
                    }
                    setHeroStep(Number(btn.dataset.heroStep));
                });
            });

            activateBtn?.addEventListener('click', () => {
                if (heroTimer) {
                    clearInterval(heroTimer);
                    heroTimer = null;
                }
                setHeroStep(4);
            });

            replayBtn?.addEventListener('click', playHeroSequence);
            playHeroSequence();

            // 2. Kinetic Live Spam Triage Conveyor
            const inboxList = document.getElementById('triage-inbox-list');
            const quarantineList = document.getElementById('triage-quarantine-list');
            const passedCountEl = document.getElementById('triage-passed-count');
            const spamCountEl = document.getElementById('triage-spam-count');
            const pauseBtn = document.getElementById('triage-pause');
            const addLeadBtn = document.getElementById('triage-add-lead');
            const addBotBtn = document.getElementById('triage-add-bot');

            let passedCount = Number(passedCountEl?.textContent || 3);
            let spamCount = Number(spamCountEl?.textContent || 4);
            let triagePaused = reducedMotion;
            let triageSeq = 0;

            if (pauseBtn && triagePaused) {
                pauseBtn.textContent = 'Resume stream';
            }

            const leadPool = [
                { host: 'dentist.example.com', text: 'Routine checkup for two family members next week.', why: 'Emailed to appointments@dentist.example.com' },
                { host: 'bakery.example.com', text: 'Gluten-free cake inquiry for Saturday pickup.', why: 'Emailed to orders@bakery.example.com' },
                { host: 'estate-agent.example.net', text: 'Valuation request for apartment near the canal.', why: 'Emailed to viewings@estate-agent.example.net' },
            ];

            const botPool = [
                { host: 'studio.example.net', text: 'Automated submission with trap field filled', why: 'Blocked: hidden trap field filled' },
                { host: 'bakery.example.com', text: '[url=https://links.example.org]Buy cheap traffic[/url]', why: 'Blocked: link markup' },
                { host: 'estate-agent.example.net', text: 'Contains six outbound links and matched spam word', why: 'Blocked: too many links' },
            ];

            const syncTriageCounts = () => {
                if (passedCountEl) passedCountEl.textContent = String(passedCount);
                if (spamCountEl) spamCountEl.textContent = String(spamCount);
            };

            const trimTriage = (el, max) => {
                while (el && el.children.length > max) {
                    el.removeChild(el.lastElementChild);
                }
            };

            const buildTriageCard = (item, isSpam) => {
                const card = document.createElement('div');
                card.className = 'vault-slide-in rounded-md border border-zinc-200 bg-white p-3.5';
                if (isSpam) card.setAttribute('data-quarantine-card', '');

                const top = document.createElement('div');
                top.className = 'mb-1.5 flex items-center justify-between gap-2';

                const hostEl = document.createElement('span');
                hostEl.className = 'font-mono text-xs text-zinc-600';
                hostEl.textContent = item.host;

                const badge = document.createElement('span');
                badge.className = isSpam
                    ? 'rounded border border-amber-300 bg-amber-50 px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-amber-900'
                    : 'rounded border border-green-200 bg-green-50 px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-green-900';
                badge.textContent = isSpam ? 'Quarantined' : 'PASS · Emailed';

                top.append(hostEl, badge);

                const msg = document.createElement('p');
                msg.className = isSpam ? 'text-sm text-zinc-700 line-through' : 'text-sm text-zinc-900';
                if (isSpam) msg.setAttribute('data-card-msg', '');
                msg.textContent = item.text;

                card.append(top, msg);

                if (isSpam) {
                    const foot = document.createElement('div');
                    foot.className = 'mt-2 flex flex-wrap items-center justify-between gap-2 font-mono text-[0.6875rem] text-zinc-600';
                    const why = document.createElement('span');
                    why.textContent = item.why;
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.setAttribute('data-not-spam', '');
                    btn.className = 'cursor-pointer rounded border border-zinc-300 bg-white px-2.5 py-1 font-sans text-xs font-semibold text-zinc-900 transition hover:border-zinc-900 hover:bg-zinc-900 hover:text-white';
                    btn.textContent = 'Not spam';
                    foot.append(why, btn);
                    card.append(foot);
                } else {
                    const why = document.createElement('p');
                    why.className = 'mt-1.5 font-mono text-[0.6875rem] text-zinc-600';
                    why.textContent = item.why;
                    card.append(why);
                }

                return card;
            };

            const pushLead = () => {
                const sample = leadPool[triageSeq % leadPool.length];
                triageSeq += 1;
                passedCount += 1;
                syncTriageCounts();
                inboxList?.prepend(buildTriageCard(sample, false));
                trimTriage(inboxList, 4);
            };

            const pushBot = () => {
                const sample = botPool[triageSeq % botPool.length];
                triageSeq += 1;
                spamCount += 1;
                syncTriageCounts();
                quarantineList?.prepend(buildTriageCard(sample, true));
                trimTriage(quarantineList, 4);
            };

            quarantineList?.addEventListener('click', (e) => {
                const btn = e.target.closest('[data-not-spam]');
                const card = btn?.closest('[data-quarantine-card]');
                if (!card) return;
                const host = card.querySelector('.font-mono')?.textContent?.split(' · ')[0] || 'client.example';
                const text = card.querySelector('[data-card-msg]')?.textContent || '';
                card.style.opacity = '0';
                setTimeout(() => {
                    card.remove();
                    spamCount = Math.max(0, spamCount - 1);
                    passedCount += 1;
                    syncTriageCounts();
                    inboxList?.prepend(buildTriageCard({ host, text, why: 'Moved to inbox by owner · Emailed' }, false));
                    trimTriage(inboxList, 4);
                }, reducedMotion ? 0 : 180);
            });

            const triageSection = document.getElementById('triage');
            let triageInView = !('IntersectionObserver' in window);
            let triageTimer = null;

            const stopTriageTimer = () => {
                if (triageTimer) {
                    clearInterval(triageTimer);
                    triageTimer = null;
                }
            };

            const syncTriageTimer = () => {
                const shouldRun = triageInView && !triagePaused && document.visibilityState === 'visible';
                if (!shouldRun) {
                    stopTriageTimer();
                    return;
                }
                if (triageTimer) return;
                triageTimer = setInterval(() => {
                    if (triagePaused || !triageInView || document.visibilityState !== 'visible') return;
                    if (triageSeq % 2 === 0) {
                        pushBot();
                    } else {
                        pushLead();
                    }
                }, 4500);
            };

            addLeadBtn?.addEventListener('click', pushLead);
            addBotBtn?.addEventListener('click', pushBot);
            pauseBtn?.addEventListener('click', () => {
                triagePaused = !triagePaused;
                pauseBtn.textContent = triagePaused ? 'Resume stream' : 'Pause stream';
                syncTriageTimer();
            });

            if ('IntersectionObserver' in window && triageSection) {
                const triageObserver = new IntersectionObserver((entries) => {
                    triageInView = entries.some((entry) => entry.isIntersecting);
                    syncTriageTimer();
                }, { threshold: 0.05 });
                triageObserver.observe(triageSection);
            }

            document.addEventListener('visibilitychange', syncTriageTimer);
            syncTriageTimer();

            // 3. Refusal Watchdog Simulation
            const watchdogRow = document.getElementById('watchdog-row');
            const watchdogBadge = document.getElementById('watchdog-badge');
            const watchdogMeta = document.getElementById('watchdog-meta');
            const watchdogTrack = document.getElementById('watchdog-progress-track');
            const watchdogFill = document.getElementById('watchdog-progress-fill');
            const watchdogControls = document.getElementById('watchdog-controls');
            const watchdogEmail = document.getElementById('watchdog-email');
            const watchdogRetry = document.getElementById('watchdog-retry');
            const watchdogReset = document.getElementById('watchdog-reset');
            const initialWatchdogMeta = watchdogMeta?.innerHTML || '';

            watchdogRetry?.addEventListener('click', () => {
                const target = watchdogEmail?.value.trim() || 'appointments@dentist.example.com';
                watchdogRetry.disabled = true;
                watchdogRetry.textContent = 'Sending...';
                watchdogTrack?.classList.remove('hidden');
                if (watchdogFill) watchdogFill.style.width = '40%';
                if (watchdogBadge) watchdogBadge.textContent = 'Retrying delivery...';
                if (watchdogMeta) watchdogMeta.textContent = 'Updating recipient to ' + target + ' and re-queuing held messages...';

                setTimeout(() => {
                    if (watchdogFill) watchdogFill.style.width = '100%';
                    if (watchdogRow) watchdogRow.className = 'mt-4 rounded-md border border-green-500 bg-green-50 p-4 transition-colors';
                    if (watchdogBadge) {
                        watchdogBadge.className = 'rounded border border-green-200 bg-white px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-green-900';
                        watchdogBadge.textContent = '250 Accepted';
                    }
                    if (watchdogMeta) watchdogMeta.textContent = 'Recipient: ' + target + ' · Refused messages delivered after Send again.';
                    watchdogControls?.classList.add('hidden');
                }, reducedMotion ? 50 : 650);
            });

            watchdogReset?.addEventListener('click', () => {
                if (watchdogRow) watchdogRow.className = 'mt-4 rounded-md border border-amber-400 bg-amber-50 p-4 transition-colors';
                if (watchdogBadge) {
                    watchdogBadge.className = 'rounded border border-amber-300 bg-white px-2 py-0.5 font-mono text-[0.6875rem] font-semibold text-amber-900';
                    watchdogBadge.textContent = '550 mailbox unavailable';
                }
                if (watchdogMeta) watchdogMeta.innerHTML = initialWatchdogMeta;
                watchdogTrack?.classList.add('hidden');
                if (watchdogFill) watchdogFill.style.width = '0%';
                watchdogControls?.classList.remove('hidden');
                if (watchdogRetry) {
                    watchdogRetry.disabled = false;
                    watchdogRetry.textContent = 'Send again';
                }
            });

            // 4. EU Storage & Interactive Privacy Policy Generator
            const retentionRange = document.getElementById('privacy-retention-range');
            const retentionLabel = document.getElementById('privacy-retention-label');
            const presetButtons = document.querySelectorAll('[data-retention-preset]');
            const keepNoneBtn = document.getElementById('privacy-keep-none');
            const langButtons = document.querySelectorAll('[data-privacy-lang]');
            const privacyPanels = document.querySelectorAll('[data-privacy-panel]');
            const privacyHeading = document.getElementById('privacy-heading-preview');
            const privacyCaption = document.getElementById('privacy-caption');
            const privacyCopyBtn = document.getElementById('privacy-copy-btn');

            const initialParagraphHtml = {};
            const panelHeadings = {};
            privacyPanels.forEach((panel) => {
                const lang = panel.dataset.privacyPanel;
                const p = panel.querySelector('[data-privacy-paragraph]');
                const h = panel.querySelector('p.font-semibold');
                if (lang && p) initialParagraphHtml[lang] = p.innerHTML;
                if (lang && h) panelHeadings[lang] = h.textContent;
            });

            const noneSentences = {
                en: 'FormHaven deletes your answers as soon as the email to us has been sent. If that email cannot be delivered, it keeps them for at most __DAYS__ __NONE_UNIT__, so they are not lost.',
                nl: 'FormHaven verwijdert je antwoorden zodra de e-mail aan ons is verstuurd. Komt die e-mail niet aan, dan bewaart FormHaven ze hooguit __DAYS__ __NONE_UNIT__, zodat ze niet verloren gaan.',
                de: 'FormHaven löscht Ihre Angaben, sobald die E-Mail an uns versendet ist. Kann sie nicht zugestellt werden, bewahrt FormHaven sie höchstens __DAYS__ __NONE_UNIT__ auf, damit sie nicht verloren gehen.',
                fr: 'FormHaven supprime vos réponses dès que l\'e-mail qui nous est destiné a été envoyé. Si cet e-mail ne peut pas être remis, il les conserve pendant __DAYS__ __NONE_UNIT__ au maximum afin qu\'elles ne soient pas perdues.',
                es: 'FormHaven elimina sus respuestas tan pronto como se nos ha enviado el correo electrónico. Si ese correo no puede entregarse, las conserva durante un máximo de __DAYS__ __NONE_UNIT__ para que no se pierdan.',
                it: 'FormHaven elimina le tue risposte non appena l\'email a noi indirizzata è stata inviata. Se tale email non può essere recapitata, le conserva per al massimo __DAYS__ __NONE_UNIT__, affinché non vadano perse.',
                pt: 'O FormHaven elimina as suas respostas assim que o e-mail para nós é enviado. Se esse e-mail não puder ser entregue, conserva-as durante, no máximo, __DAYS__ __NONE_UNIT__, para que não se percam.',
                pl: 'FormHaven usuwa Twoje odpowiedzi natychmiast po wysłaniu do nas wiadomości e-mail. Jeśli ta wiadomość nie może zostać dostarczona, przechowuje je przez maksymalnie __DAYS__ __NONE_UNIT__, aby nie zostały utracone.',
            };

            const keptSentences = {
                en: /\bFormHaven deletes its copy after \d+ days?\./,
                nl: /\bFormHaven verwijdert zijn kopie na \d+ dag(?:en)?\./,
                de: /\bFormHaven löscht seine Kopie nach \d+ Tag(?:en)?\./,
                fr: /\bFormHaven supprime sa copie après \d+ jours?\./,
                es: /\bFormHaven elimina su copia después de \d+ días?\./,
                it: /\bFormHaven elimina la propria copia dopo \d+ giorn[oi]\./,
                pt: /\bO FormHaven elimina a sua cópia após \d+ dias?\./,
                pl: /\bFormHaven usuwa swoją kopię po \d+ dni(?:u|ach)\./,
            };

            const keptUnits = {
                en: ['day', 'days'],
                nl: ['dag', 'dagen'],
                de: ['Tag', 'Tagen'],
                fr: ['jour', 'jours'],
                es: ['día', 'días'],
                it: ['giorno', 'giorni'],
                pt: ['dia', 'dias'],
                pl: ['dniu', 'dniach'],
            };

            const noneUnits = {
                en: ['day', 'days'],
                nl: ['dag', 'dagen'],
                de: ['Tag', 'Tage'],
                fr: ['jour', 'jours'],
                es: ['día', 'días'],
                it: ['giorno', 'giorni'],
                pt: ['dia', 'dias'],
                pl: ['dzień', 'dni'],
            };

            const defaultDays = {{ $defaultDays }};
            let currentDays = defaultDays;
            let keepNone = false;
            let currentLang = 'en';

            const renderPrivacyState = () => {
                if (retentionLabel) {
                    retentionLabel.textContent = keepNone
                        ? 'Keep none (relay only)'
                        : currentDays + (currentDays === 1 ? ' day' : ' days');
                }

                presetButtons.forEach((btn) => {
                    const active = !keepNone && Number(btn.dataset.retentionPreset) === currentDays;
                    btn.className = active
                        ? 'cursor-pointer rounded border border-zinc-900 bg-zinc-900 px-2.5 py-1.5 text-xs font-semibold text-white'
                        : 'cursor-pointer rounded border border-zinc-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-zinc-700 hover:border-zinc-900 hover:text-zinc-900';
                });

                if (keepNoneBtn) {
                    keepNoneBtn.className = keepNone
                        ? 'cursor-pointer rounded border border-zinc-900 bg-zinc-900 px-2.5 py-1.5 text-xs font-semibold text-white'
                        : 'cursor-pointer rounded border border-zinc-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-zinc-700 hover:border-zinc-900 hover:text-zinc-900';
                }

                langButtons.forEach((btn) => {
                    const active = btn.dataset.privacyLang === currentLang;
                    btn.className = active
                        ? 'cursor-pointer rounded border border-zinc-900 bg-zinc-900 px-3 py-1.5 font-mono text-xs font-semibold uppercase transition text-white'
                        : 'cursor-pointer rounded border border-zinc-300 bg-white px-3 py-1.5 font-mono text-xs font-semibold uppercase transition text-zinc-700 hover:border-zinc-900 hover:text-zinc-900';
                });

                if (privacyHeading && panelHeadings[currentLang]) {
                    privacyHeading.textContent = panelHeadings[currentLang];
                }

                privacyPanels.forEach((panel) => {
                    const lang = panel.dataset.privacyPanel;
                    panel.classList.toggle('hidden', lang !== currentLang);
                    const p = panel.querySelector('[data-privacy-paragraph]');
                    if (!p || !initialParagraphHtml[lang]) return;

                    let html = initialParagraphHtml[lang];
                    const [oneUnit, manyUnit] = keptUnits[lang] || keptUnits.en;
                    const unit = currentDays === 1 ? oneUnit : manyUnit;

                    if (keepNone) {
                        const [oneNone, manyNone] = noneUnits[lang] || noneUnits.en;
                        const noneUnit = currentDays === 1 ? oneNone : manyNone;
                        const tmp = document.createElement('div');
                        tmp.innerHTML = html;
                        const plain = tmp.textContent || '';
                        const updated = plain.replace(
                            keptSentences[lang],
                            noneSentences[lang].replace('__DAYS__', String(currentDays)).replace('__NONE_UNIT__', noneUnit)
                        );
                        p.textContent = updated;
                    } else {
                        html = html.replace(
                            new RegExp('\\b' + defaultDays + ' (days?|dagen|Tag(?:en)?|jours?|días?|giorn[oi]|dias?|dn(?:i|iu|iach))\\b', 'g'),
                            currentDays + ' ' + unit
                        );
                        p.innerHTML = html;
                    }
                });

                if (privacyCaption) {
                    privacyCaption.textContent = keepNone
                        ? 'Example form set to keep none (undelivered copies held up to ' + currentDays + ' days). Yours is filled in from your form\'s own settings.'
                        : 'Generated for an example form that keeps messages ' + currentDays + (currentDays === 1 ? ' day' : ' days') + '. Yours is filled in from your form\'s own settings.';
                }
            };

            retentionRange?.addEventListener('input', () => {
                keepNone = false;
                currentDays = Number(retentionRange.value);
                renderPrivacyState();
            });

            presetButtons.forEach((btn) => {
                btn.addEventListener('click', () => {
                    keepNone = false;
                    currentDays = Number(btn.dataset.retentionPreset);
                    if (retentionRange) retentionRange.value = String(currentDays);
                    renderPrivacyState();
                });
            });

            keepNoneBtn?.addEventListener('click', () => {
                keepNone = !keepNone;
                renderPrivacyState();
            });

            langButtons.forEach((btn) => {
                btn.addEventListener('click', () => {
                    currentLang = btn.dataset.privacyLang || 'en';
                    renderPrivacyState();
                });
            });

            privacyCopyBtn?.addEventListener('click', async () => {
                const activePanel = document.querySelector('[data-privacy-panel="' + currentLang + '"] [data-privacy-paragraph]');
                const text = activePanel?.textContent?.trim() || '';
                try {
                    await navigator.clipboard.writeText(text);
                    privacyCopyBtn.textContent = 'Copied';
                } catch {
                    privacyCopyBtn.textContent = 'Select and copy';
                }
                setTimeout(() => {
                    privacyCopyBtn.textContent = 'Copy text';
                }, 1600);
            });

            // 5. 12-Tool MCP Command Deck Inspector
            const mcpCatalog = @json($mcpCatalog);
            const mcpItems = document.querySelectorAll('[data-tools] [data-tool]');
            const marqueeButtons = document.querySelectorAll('[data-marquee-tool]');
            const inspectorRest = document.getElementById('mcp-inspector-rest');
            const inspectorName = document.getElementById('mcp-inspector-name');
            const inspectorDesc = document.getElementById('mcp-inspector-desc');
            const inspectorPayload = document.getElementById('mcp-inspector-payload');
            const inspectorResponse = document.getElementById('mcp-inspector-response');

            const selectMcpTool = (name) => {
                const entry = mcpCatalog.find((item) => item.name === name) || mcpCatalog[0];
                if (!entry) return;
                if (inspectorRest) inspectorRest.textContent = entry.rest;
                if (inspectorName) inspectorName.textContent = entry.name;
                if (inspectorDesc) inspectorDesc.textContent = entry.desc;
                if (inspectorPayload) inspectorPayload.textContent = JSON.stringify(entry.payload, null, 2);
                if (inspectorResponse) inspectorResponse.textContent = JSON.stringify(entry.response, null, 2);

                mcpItems.forEach((li) => {
                    const active = li.dataset.tool === entry.name;
                    li.className = active
                        ? 'cursor-pointer rounded-md border border-white bg-white px-3 py-2.5 font-semibold text-zinc-950 transition [overflow-wrap:anywhere]'
                        : 'cursor-pointer rounded-md border border-zinc-800 bg-zinc-900 px-3 py-2.5 text-zinc-200 transition hover:border-zinc-500 hover:text-white [overflow-wrap:anywhere]';
                });
            };

            mcpItems.forEach((li) => {
                li.addEventListener('click', () => selectMcpTool(li.dataset.tool));
                li.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        selectMcpTool(li.dataset.tool);
                    }
                });
            });

            marqueeButtons.forEach((btn) => {
                btn.addEventListener('click', () => selectMcpTool(btn.dataset.marqueeTool));
            });

            // 6. Comparison Table Filter
            const filterButtons = document.querySelectorAll('[data-compare-filter]');
            const compareRows = document.querySelectorAll('#compare-tbody tr');

            filterButtons.forEach((btn) => {
                btn.addEventListener('click', () => {
                    const mode = btn.dataset.compareFilter;
                    filterButtons.forEach((other) => {
                        const active = other === btn;
                        other.className = active
                            ? 'cursor-pointer rounded border border-zinc-900 bg-zinc-900 px-3 py-1.5 text-xs font-semibold text-white'
                            : 'cursor-pointer rounded border border-zinc-300 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-700 hover:border-zinc-900';
                    });
                    compareRows.forEach((row) => {
                        const show = mode === 'all'
                            || (mode === 'eu-storage' && row.dataset.euStorage === '1')
                            || (mode === 'eu-company' && row.dataset.euCompany === '1');
                        row.classList.toggle('hidden', !show);
                    });
                });
            });

            // 7. Real Live Demo Form (/demo fetch)
            const demoForm = document.getElementById('demo-form');
            const demoLog = document.getElementById('demo-log');
            const demoBotToggle = document.getElementById('demo-bot-toggle');
            const demoGotcha = document.getElementById('demo-gotcha');

            demoBotToggle?.addEventListener('change', () => {
                if (demoGotcha) {
                    demoGotcha.value = demoBotToggle.checked ? 'bot-probe' : '';
                }
            });

            const demoLine = (tag, text, muted) => {
                const li = document.createElement('li');
                li.className = 'flex gap-3' + (muted ? ' text-zinc-400' : '');
                const t = document.createElement('span');
                t.className = 'min-w-[5.5rem] shrink-0 text-white';
                t.textContent = tag ? '[' + tag + ']' : '';
                const s = document.createElement('span');
                s.textContent = text;
                li.append(t, s);
                return li;
            };

            demoForm?.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (!demoLog) return;
                demoLog.replaceChildren(demoLine('', 'Sending...', true));
                try {
                    const res = await fetch(demoForm.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json' },
                        body: new FormData(demoForm),
                    });
                    const body = await res.json();
                    if (!body.ok) {
                        demoLog.replaceChildren(demoLine('', body.message || 'That did not work. Try again in a minute.', true));
                        return;
                    }
                    demoLog.replaceChildren();
                    if (reducedMotion) {
                        body.steps.forEach((s) => demoLog.appendChild(demoLine(s.tag, s.text, false)));
                    } else {
                        body.steps.forEach((s, index) => {
                            setTimeout(() => {
                                demoLog.appendChild(demoLine(s.tag, s.text, false));
                            }, index * 140);
                        });
                    }
                } catch {
                    demoLog.replaceChildren(demoLine('', 'Could not reach the demo. Try again in a minute.', true));
                }
            });
        })();
    </script>
</x-layouts.site>
