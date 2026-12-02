@props(['dot' => false, 'dark' => false])
{{-- The small monospace label above a heading. dot: the pulsing green status dot (rendered as a pill on dark surfaces); dark: for obsidian bands. --}}
<p {{ $attributes->class([
    'font-mono text-xs',
    'inline-flex w-fit items-center gap-2.5 rounded-full border border-zinc-800 bg-zinc-900 px-3 py-1.5 tracking-[0.02em] text-zinc-300' => $dark && $dot,
    'flex items-center gap-2.5 tracking-[0.12em] text-zinc-400 uppercase' => $dark && ! $dot,
    'flex items-center gap-2.5 tracking-[0.12em] text-zinc-600 uppercase' => ! $dark,
]) }}>
    @if ($dot)<span aria-hidden="true" class="vault-led inline-block size-2 flex-none rounded-full bg-green-500"></span>@endif
    {{ $slot }}
</p>
