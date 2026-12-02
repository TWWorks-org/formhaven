@props(['title', 'subtitle', 'eyebrow' => null, 'cta' => null, 'secondary' => null, 'aside' => null, 'code' => null, 'codeLabel' => null, 'copy' => ['label' => 'Copy', 'copied' => 'Copied', 'failed' => 'Select and copy']])
{{-- Shared Obsidian Sovereign hero for every public page: pages pass copy, actions, and either a code panel or a custom visual slot.
     Analytics: the block is the page's "hero" section. The action counts as click:hero:signup unless its array names another job in 'track'; a second action is counted only when it sets 'track'. --}}
<section data-section="hero" class="relative -mx-6 overflow-hidden border-b border-zinc-800 bg-zinc-950 px-6 py-12 text-white sm:-mx-8 sm:px-8 sm:py-16 xl:-mx-12 xl:px-12 xl:py-20">
    <div aria-hidden="true" class="vault-dots pointer-events-none absolute inset-0"></div>
    <div aria-hidden="true" class="vault-scan pointer-events-none absolute inset-0"></div>

    <div class="relative z-10 flex flex-wrap items-center gap-x-12 gap-y-10">
        <div class="flex min-w-0 flex-[1_1_32rem] flex-col gap-6">
            @if ($eyebrow)
                <x-site.eyebrow dot dark>{{ $eyebrow }}</x-site.eyebrow>
            @endif
            <h1 class="max-w-4xl text-4xl leading-[1.03] font-semibold tracking-[-0.035em] text-balance text-white sm:text-5xl xl:text-[3.75rem]">{{ $title }}</h1>
            <p class="max-w-2xl text-lg leading-relaxed text-zinc-300 sm:text-[1.125rem]">{{ $subtitle }}</p>
            @if ($cta)
                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ $cta['href'] }}" {{ \App\Support\Umami::click('hero', $cta['track'] ?? 'signup') }} class="rounded-md bg-white px-5.5 py-3.5 font-semibold text-zinc-950 transition hover:bg-zinc-200">{{ $cta['label'] }}</a>
                    @if ($secondary)
                        <a href="{{ $secondary['href'] }}" @isset($secondary['track']) {{ \App\Support\Umami::click('hero', $secondary['track']) }} @endisset class="rounded-md border border-zinc-700 px-5.5 py-[0.8125rem] font-semibold text-zinc-100 transition hover:bg-zinc-900">{{ $secondary['label'] }}</a>
                    @endif
                </div>
                @isset($cta['note'])
                    <p class="text-sm text-zinc-400">{{ $cta['note'] }}</p>
                @endisset
            @endif
            @if ($aside)
                <p class="max-w-2xl font-mono text-sm leading-relaxed text-zinc-300">{{ $aside }}</p>
            @endif
        </div>
        @if (isset($visual) && $visual->isNotEmpty())
            <div class="min-w-0 flex-[1_1_28rem] self-center">
                {{ $visual }}
            </div>
        @elseif ($code)
            <div class="min-w-0 flex-[1_1_28rem] self-center overflow-hidden rounded-xl border border-zinc-800 bg-zinc-900 text-zinc-100 shadow-2xl">
                <div class="flex items-center justify-between gap-3 border-b border-zinc-800 bg-zinc-950/80 px-4 py-3 font-mono text-xs tracking-[0.08em] text-zinc-300 uppercase">
                    <span class="min-w-0 truncate">{{ $codeLabel ?? 'index.html' }}</span>
                    <button type="button" data-copy data-copied="{{ $copy['copied'] }}" data-copy-failed="{{ $copy['failed'] }}" class="rounded border border-zinc-700 bg-zinc-900 px-3 py-1.5 tracking-[0.08em] text-zinc-100 uppercase transition hover:border-zinc-500 hover:bg-zinc-800">{{ $copy['label'] }}</button>
                </div>
                <pre class="overflow-x-auto px-5 pt-5 pb-6 font-mono text-sm leading-relaxed max-sm:whitespace-pre-wrap max-sm:[overflow-wrap:anywhere]"><code data-copy-source>{{ $code }}</code></pre>
            </div>
        @endif
    </div>
</section>
