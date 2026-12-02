{{-- lang: the page's language (navigation and footer stay English). alternates: hreflang => URL of the
     same page in each language, the page itself included, plus 'x-default'; empty for a page in one language. --}}
@props(['title' => null, 'description' => null, 'lang' => 'en', 'alternates' => []])
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
{{-- A self-hosted install keeps only the pages its owner and visitors need (claim, 404): no SEO head, no web font from another server. --}}@if (\App\Support\Mode::hosted())
    @include('partials.seo-head', ['title' => $title, 'description' => $description])
    @foreach ($alternates as $hreflang => $href)
        <link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $href }}">
    @endforeach
    {{-- A page group's own JSON-LD (Article, FAQPage, BreadcrumbList), from <x-slot:jsonLd> in its template. --}}
    {{ $jsonLd ?? '' }}
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700|jetbrains-mono:400,500,600&display=swap" rel="stylesheet" />
@else
    <title>{{ $title ?? config('app.name') }}</title>
    <meta name="robots" content="noindex">
@endif
    @vite(['resources/css/app.css'])
    @include('partials.analytics')
</head>
<body class="flex min-h-screen flex-col overflow-x-clip bg-white text-zinc-900 antialiased">
    <header class="border-b border-zinc-800 bg-zinc-950 text-zinc-100">
@if (\App\Support\Mode::hosted())
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-zinc-800/80 px-6 py-2 font-mono text-[11px] tracking-[0.06em] text-zinc-400 uppercase sm:px-8 xl:px-12">
            <span class="inline-flex min-w-0 items-center gap-2 text-zinc-300">
                <span aria-hidden="true" class="vault-led inline-block size-1.5 flex-none rounded-full bg-green-500"></span>
                <span class="truncate">{{ config('legal.hosting.place.en') }}@if (config('legal.hosting.provider')) · {{ config('legal.hosting.provider') }}@endif</span>
            </span>
            <span class="hidden text-zinc-400 sm:inline">Open source · AGPL-3.0 · MCP + REST</span>
        </div>
@endif
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 px-6 py-3.5 sm:px-8 xl:px-12">
            <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5 text-[1.0625rem] font-semibold tracking-tight whitespace-nowrap text-white">
                <span aria-hidden="true" class="grid size-7 place-items-center rounded-md border border-zinc-700 bg-zinc-900 font-mono text-xs font-semibold text-white">FH</span>
                <span>FormHaven</span>
            </a>
            <nav aria-label="Main navigation" class="flex flex-wrap items-center justify-end gap-x-5 gap-y-2 text-sm text-zinc-300 sm:gap-x-6">
@if (\App\Support\Mode::hosted())
                <a href="{{ route('home') }}#how-it-works" class="hidden transition hover:text-white sm:inline">How it works</a>
                <a href="{{ route('home') }}#agents" class="hidden transition hover:text-white sm:inline">For AI agents</a>
                <a href="{{ route('pricing') }}" {{ \App\Support\Umami::click('nav', 'pricing') }} class="transition hover:text-white">Pricing</a>
                @auth
                    <a href="{{ route('forms.index') }}" class="font-medium text-white underline underline-offset-4 hover:text-zinc-200">Your forms</a>
                @else
                    <a href="{{ route('login') }}" {{ \App\Support\Umami::click('nav', 'login') }} class="transition hover:text-white">Log in</a>
                    <a href="{{ route('register') }}" {{ \App\Support\Umami::click('nav', 'signup') }} class="rounded-md bg-white px-4 py-2 font-semibold text-zinc-950 transition hover:bg-zinc-200">Start free trial</a>
                @endauth
@else
                @auth
                    <a href="{{ route('forms.index') }}" class="font-medium text-white underline underline-offset-4 hover:text-zinc-200">Your forms</a>
                @else
                    <a href="{{ route('login') }}" class="transition hover:text-white">Log in</a>
                @endauth
@endif
            </nav>
        </div>
    </header>

    {{-- Full-bleed shell: sections inside <main> pull edge-to-edge with -mx-6 sm:-mx-8 xl:-mx-12, matching main's padding. --}}
    <div class="flex flex-1 flex-col">
        <main class="flex-1 px-6 pb-20 sm:px-8 xl:px-12">
            {{ $slot }}
        </main>
    </div>

    <footer class="border-t border-zinc-800 bg-zinc-950 px-6 pt-14 pb-10 text-sm text-zinc-400 sm:px-8 xl:px-12">
{{-- The hosted footer: product, guides, comparisons, legal pages, the maker list and the operator line. --}}@if (\App\Support\Mode::hosted())
        <div class="max-w-md">
            <p class="flex items-center gap-2.5 font-semibold text-white">
                <span aria-hidden="true" class="grid size-6 place-items-center rounded border border-zinc-700 bg-zinc-900 font-mono text-[11px] font-semibold text-white">FH</span>
                <span>FormHaven</span>
            </p>
            <p class="mt-3 leading-relaxed text-zinc-400">Contact forms for client sites, set up by your AI agent. Messages stored in Germany and emailed to you, and you hear it when an inbox refuses one.</p>
        </div>
        <div class="mt-10 grid grid-cols-2 gap-10 lg:grid-cols-[1fr_3fr_1fr_1fr]">
            <div>
                <p class="font-mono text-xs font-medium tracking-[0.12em] text-white uppercase">Product</p>
                <ul class="mt-3 grid gap-2 text-zinc-400">
                    <li><a href="{{ route('home') }}#how-it-works" class="transition hover:text-white hover:underline">How it works</a></li>
                    <li><a href="{{ route('pricing') }}" {{ \App\Support\Umami::click('footer', 'pricing') }} class="transition hover:text-white hover:underline">Pricing</a></li>
                    <li><a href="{{ route('templates.index') }}" {{ \App\Support\Umami::click('footer', 'templates') }} class="transition hover:text-white hover:underline">Form templates</a></li>
                    <li><a href="{{ route('guides.index') }}" {{ \App\Support\Umami::click('footer', 'docs') }} class="transition hover:text-white hover:underline">Setup guides</a></li>
                    <li><a href="{{ route('home') }}#agents" class="transition hover:text-white hover:underline">For AI agents</a></li>
                    <li><a href="{{ route('llms') }}" class="transition hover:text-white hover:underline">llms.txt</a></li>
                    <li><a href="https://github.com/TWWorks-org/formhaven" target="_blank" rel="noopener" {{ \App\Support\Umami::click('footer', 'github') }} class="transition hover:text-white hover:underline">Open source on GitHub</a></li>
                </ul>
            </div>
            <div class="order-last col-span-2 lg:order-none lg:col-span-1">
                <p class="font-mono text-xs font-medium tracking-[0.12em] text-white uppercase"><a href="{{ route('guides.index') }}" {{ \App\Support\Umami::click('footer', 'docs') }} class="hover:underline">Guides</a></p>
                <ul class="mt-3 gap-x-8 text-zinc-400 sm:columns-2 2xl:columns-3">
                    @foreach (\App\Http\Controllers\ContentController::guides() as $guideSlug => $guide)
                        <li class="mb-2 break-inside-avoid"><a href="{{ route('guides.show', $guideSlug) }}" class="transition hover:text-white hover:underline">{{ $guide['name'] }}</a></li>
                    @endforeach
                </ul>
            </div>
            <div>
                <p class="font-mono text-xs font-medium tracking-[0.12em] text-white uppercase">Compare</p>
                <ul class="mt-3 grid gap-2 text-zinc-400">
                    @foreach (\App\Http\Controllers\ContentController::alternatives() as $altSlug => $alt)
                        <li><a href="{{ route('alternatives.show', $altSlug) }}" class="transition hover:text-white hover:underline">FormHaven vs {{ $alt['name'] }}</a></li>
                    @endforeach
                </ul>
            </div>
            <div>
                <p class="font-mono text-xs font-medium tracking-[0.12em] text-white uppercase">Account</p>
                <ul class="mt-3 grid gap-2 text-zinc-400">
                    <li><a href="{{ route('register') }}" {{ \App\Support\Umami::click('footer', 'signup') }} class="transition hover:text-white hover:underline">Start free trial</a></li>
                    <li><a href="{{ route('login') }}" {{ \App\Support\Umami::click('footer', 'login') }} class="transition hover:text-white hover:underline">Log in</a></li>
                </ul>
                <p class="mt-8 font-mono text-xs font-medium tracking-[0.12em] text-white uppercase">Legal</p>
                <ul class="mt-3 grid gap-2 text-zinc-400">
                    <li><a href="{{ route('legal', 'privacy') }}" class="transition hover:text-white hover:underline">Privacy</a></li>
                    <li><a href="{{ route('legal', 'terms') }}" class="transition hover:text-white hover:underline">Terms</a></li>
                    <li><a href="{{ route('legal', 'dpa') }}" class="transition hover:text-white hover:underline">Data processing agreement</a></li>
                    <li><a href="{{ route('legal', 'subprocessors') }}" class="transition hover:text-white hover:underline">Subprocessors</a></li>
                    <li><a href="{{ route('report') }}" class="transition hover:text-white hover:underline">Report a form</a></li>
                </ul>
            </div>
        </div>
        {{-- More from the same maker: followed cross-links to the sibling products,
             the same block as on those sites. Branded anchors, server-rendered,
             no nofollow. List only sites that answer 200. --}}
        <div class="mt-10 border-t border-zinc-800 pt-8">
            <p class="font-mono text-xs font-medium tracking-[0.12em] text-white uppercase">More from the same maker</p>
            <ul class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-zinc-400">
                @foreach ([
                    ['name' => 'QueryScope', 'href' => 'https://queryscope.dev', 'blurb' => 'The AI SEO agent that lives in your IDE'],
                    ['name' => 'FrictionScope', 'href' => 'https://frictionscope.dev', 'blurb' => 'Page friction in your editor'],
                    ['name' => 'MCP Hunter', 'href' => 'https://mcp-hunter.com', 'blurb' => 'Weekly launch board for MCP servers'],
                    ['name' => 'AppScreenshotStudio', 'href' => 'https://appscreenshotstudio.com', 'blurb' => 'App Store screenshot generator'],
                    ['name' => 'BookIllustrationAI', 'href' => 'https://bookillustrationai.com', 'blurb' => 'AI coloring book maker for Amazon KDP'],
                    ['name' => 'SecureStartKit', 'href' => 'https://securestartkit.com', 'blurb' => 'Security-first SaaS starter kit'],
                    ['name' => 'Sportschoolradar', 'href' => 'https://sportschoolradar.com', 'blurb' => 'Dutch gyms compared on their real monthly price'],
                    ['name' => 'DidMyFormSend', 'href' => 'https://didmyformsend.com', 'blurb' => 'Tells you when a contact form handler stops getting mail out'],
                    ['name' => 'MyCVCraft', 'href' => 'https://mycvcraft.com', 'blurb' => 'AI CV optimizer, tuned per job'],
                    ['name' => 'StyleMyFade', 'href' => 'https://stylemyfade.com', 'blurb' => 'AI hairstyle advisor for men'],
                ] as $sibling)
                    <li><a href="{{ $sibling['href'] }}" target="_blank" rel="noopener" title="{{ $sibling['blurb'] }}" class="transition hover:text-white hover:underline">{{ $sibling['name'] }}</a></li>
                @endforeach
            </ul>
        </div>
        {{-- Required on every page by art. 3:15d BW. The BTW number goes on invoices only. --}}
@else
        <p class="flex items-center gap-2.5 font-semibold text-white">
            <span aria-hidden="true" class="grid size-6 place-items-center rounded border border-zinc-700 bg-zinc-900 font-mono text-[11px] font-semibold text-white">FH</span>
            <span>FormHaven</span>
        </p>
        <p class="mt-2 text-zinc-400">This install's form backend. <a href="{{ route('llms') }}" class="text-zinc-200 hover:text-white hover:underline">Guide for AI agents (llms.txt)</a></p>
@endif
@if (\App\Support\Mode::hosted())
        <p class="mt-10 border-t border-zinc-800 pt-6 text-zinc-400">© {{ date('Y') }} {{ config('legal.entity') }} · KvK {{ config('legal.kvk') }}@if (config('legal.address')) · {{ config('legal.address') }}@endif · <a href="mailto:{{ config('legal.email') }}" {{ \App\Support\Umami::click('footer', 'contact') }} class="text-zinc-300 hover:text-white hover:underline">{{ config('legal.email') }}</a> · Hosted in the EU.</p>
@endif
    </footer>
    <script>
        // Copy buttons next to code: [data-copy] copies the [data-copy-source] in the same block.
        // A page in another language sets data-copied and data-copy-failed on the button; English is the default.
        document.addEventListener('click', async (e) => {
            const button = e.target.closest('[data-copy]');
            const source = button?.parentElement?.parentElement?.querySelector('[data-copy-source]');
            if (!source) return;
            const label = button.dataset.label ??= button.textContent;
            try { await navigator.clipboard.writeText(source.textContent); button.textContent = button.dataset.copied ?? 'Copied'; } catch { button.textContent = button.dataset.copyFailed ?? 'Select and copy'; }
            setTimeout(() => { button.textContent = label; }, 2000);
        });
    </script>
</body>
</html>
