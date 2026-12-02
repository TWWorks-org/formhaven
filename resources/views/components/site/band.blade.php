@props(['tone' => 'white', 'section' => null])
{{-- A full-width section of a public page: it pulls edge-to-edge across <main> (matching main's padding)
     and starts with a hairline rule. tone: white, tint (zinc-50) or dark (zinc-950).
     section: the short slug analytics counts this block's views under (view:<section>), unique on its page. --}}
<section @if ($section) data-section="{{ $section }}" @endif {{ $attributes->class([
    '-mx-6 border-t px-6 sm:-mx-8 sm:px-8 xl:-mx-12 xl:px-12',
    'border-zinc-200 bg-white text-zinc-900' => $tone === 'white',
    'border-zinc-200 bg-zinc-50 text-zinc-900' => $tone === 'tint',
    'border-zinc-800 bg-zinc-950 text-zinc-100' => $tone === 'dark',
]) }}>
    {{ $slot }}
</section>
