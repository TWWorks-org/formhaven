@php($trial = config('billing.trial_days'))
@php($code = implode("\n", array_filter([
    '<form action="'.url('/f/YOUR_FORM_ID').'" method="POST">',
    ...array_map(fn ($h) => '  <input type="hidden" name="'.$h[0].'" value="'.$h[1].'">', $page['hidden'] ?? []),
    $page['notice'] ? '  <p>'.$page['notice'].'</p>' : null,
    ...array_map(fn ($f) => match ($f[2]) {
        'textarea' => '  <label>'.$f[1]."\n    <textarea name=\"{$f[0]}\"".($f[3] ? ' required' : '').'></textarea></label>',
        // The empty first option keeps a required list from sending until the visitor picks one.
        'select' => '  <label>'.$f[1]."\n    <select name=\"{$f[0]}\"".($f[3] ? ' required' : '').">\n      <option value=\"\">Choose one</option>\n"
            .implode('', array_map(fn ($o) => "      <option>{$o}</option>\n", $f[4])).'    </select></label>',
        default => '  <label>'.$f[1]."\n    <input type=\"{$f[2]}\" name=\"{$f[0]}\"".($f[3] ? ' required' : '').'></label>',
    }, $page['fields']),
    '  <input type="text" name="_gotcha" style="display:none" tabindex="-1" autocomplete="off">',
    isset($page['footnote']) ? '  <p>'.$page['footnote'][0].' <a href="/privacy">'.$page['footnote'][1].'</a>.</p>' : null,
    '  <button type="submit">'.$page['submit'].'</button>',
    '</form>',
])))
<x-layouts.site :title="$page['title'].': FormHaven'" :description="$page['description']">
    <x-slot:jsonLd>
        @include('partials.schema-breadcrumbs', ['items' => [['Home', route('home')], ['Form templates', route('templates.index')], [$page['name'], route('templates.show', $slug)]]])
        @include('partials.schema-faq', ['questions' => $page['faq']])
    </x-slot:jsonLd>
    <nav aria-label="Breadcrumb" class="-mx-6 border-b border-zinc-800/80 bg-zinc-950 px-6 py-3 font-mono text-xs text-zinc-400 sm:-mx-8 sm:px-8 xl:-mx-12 xl:px-12"><a href="{{ route('templates.index') }}" class="text-zinc-300 hover:text-white hover:underline">Form templates</a> / <span class="text-zinc-200">{{ $page['name'] }}</span></nav>

    <x-site.hero
        :title="$page['h1']"
        :subtitle="$page['intro']"
        :cta="['href' => route('register'), 'label' => 'Get your form address', 'note' => $trial.' days free, no card. Paste the address where the code says YOUR_FORM_ID.']"
        code-label="{{ $slug }}.html"
        :code="$code" />

    <section data-section="preview" class="-mx-6 grid gap-10 border-y border-zinc-200 bg-zinc-50 px-6 py-14 sm:-mx-8 sm:px-8 lg:grid-cols-2 xl:-mx-12 xl:px-12">
        <div class="flex flex-col gap-4">
            <h2 class="text-2xl font-semibold tracking-tight">What your visitors see</h2>
            <p class="max-w-xl text-zinc-700">Unstyled, so it takes your site's own CSS. Every field has a label and a name, which is all FormHaven needs.</p>
        </div>
        <div class="flex flex-col gap-3.5 rounded-xl border border-zinc-200 bg-white p-6" aria-label="Preview">
            @if ($page['notice'])
                <p class="text-sm text-zinc-700">{{ $page['notice'] }}</p>
            @endif
            @foreach ($page['fields'] as [$name, $label, $type, $required])
                <label class="flex flex-col gap-1.5 text-sm font-medium">{{ $label }}@if ($required) <span class="sr-only">(required)</span>@endif
                    @if ($type === 'textarea')
                        <textarea rows="2" disabled class="rounded-lg border border-zinc-300 bg-white px-3 py-2.5"></textarea>
                    @elseif ($type === 'select')
                        <select disabled class="rounded-lg border border-zinc-300 bg-white px-3 py-2.5"><option>Choose one</option></select>
                    @else
                        <input type="{{ $type }}" disabled class="rounded-lg border border-zinc-300 bg-white px-3 py-2.5">
                    @endif
                </label>
            @endforeach
            @isset($page['footnote'])
                <p class="text-sm text-zinc-700">{{ $page['footnote'][0] }} <span class="underline">{{ $page['footnote'][1] }}</span>.</p>
            @endisset
            <span class="self-start rounded-lg bg-zinc-900 px-4 py-2.5 text-sm font-medium text-white">{{ $page['submit'] }}</span>
        </div>
    </section>

    @isset($page['field_notes'])
        <section data-section="field-notes" class="flex flex-wrap gap-10 py-14">
            <h2 class="flex-[1_1_16rem] text-2xl font-semibold tracking-tight">Why each field is there</h2>
            {{-- Headings, not a <dl>: a <dl> on these pages is the FAQ, and its schema is built from it. --}}
            <div class="grid min-w-0 flex-[3_1_32rem] gap-6">
                @foreach ($page['field_notes'] as [$field, $why])
                    <div><h3 class="font-semibold">{{ $field }}</h3><p class="mt-1 max-w-3xl text-zinc-700">{{ $why }}</p></div>
                @endforeach
            </div>
        </section>
    @endisset

    <section data-section="variations" @class(['flex flex-col gap-6 py-14', 'border-t border-zinc-200' => isset($page['field_notes'])])>
        <h2 class="text-2xl font-semibold tracking-tight">Variations</h2>
        <div class="grid gap-5 md:grid-cols-3">
            @foreach ($page['variations'] as [$heading, $text])
                <div class="rounded-xl border border-zinc-200 p-6"><h3 class="font-semibold">{{ $heading }}</h3><p class="mt-1.5 text-zinc-700">{{ $text }}</p></div>
            @endforeach
        </div>
    </section>

    @isset($page['setup'])
        {{-- What to do after the paste: each step links the page that covers it in full. --}}
        <section data-section="setup" class="-mx-6 flex flex-col gap-6 border-y border-zinc-200 bg-zinc-50 px-6 py-14 sm:-mx-8 sm:px-8 xl:-mx-12 xl:px-12">
            <h2 class="text-2xl font-semibold tracking-tight">{{ $page['setup']['heading'] }}</h2>
            <div class="grid gap-5 md:grid-cols-3">
                @foreach ($page['setup']['items'] as [$heading, $text, [$label, $route, $param]])
                    <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-6">
                        <h3 class="font-semibold">{{ $heading }}</h3>
                        <p class="text-zinc-700">{{ $text }}</p>
                        <a href="{{ $param ? route($route, $param) : route($route) }}" {{ \App\Support\Umami::click('setup', $route === 'pricing' ? 'pricing' : 'docs') }} class="mt-auto font-medium underline">{{ $label }}</a>
                    </div>
                @endforeach
            </div>
        </section>
    @endisset

    <section data-section="faq" @class(['flex flex-wrap gap-10 py-14', 'border-t border-zinc-200' => ! isset($page['setup'])])>
        <h2 class="flex-[1_1_16rem] text-2xl font-semibold tracking-tight">Questions about this form</h2>
        <dl class="grid min-w-0 flex-[3_1_32rem] gap-6">
            @foreach ($page['faq'] as [$q, $a])
                <div><dt class="font-semibold">{{ $q }}</dt><dd class="mt-1 max-w-3xl text-zinc-700">{{ $a }}</dd></div>
            @endforeach
        </dl>
    </section>

    @if ($others)
        <section data-section="related" class="flex flex-col gap-5 border-t border-zinc-200 py-14">
            <h2 class="text-2xl font-semibold tracking-tight">More form templates</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($others as $otherSlug => $other)
                    <a href="{{ route('templates.show', $otherSlug) }}" class="flex flex-col gap-1 rounded-xl border border-zinc-200 p-5 hover:border-zinc-400"><span class="font-semibold">{{ $other['name'] }}</span><span class="text-sm text-zinc-600">{{ $other['card'] }}</span></a>
                @endforeach
            </div>
        </section>
    @endif

    <x-site.cta-band title="Get your form address in a minute" />
</x-layouts.site>
