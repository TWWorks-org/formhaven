{{-- Sample bills for common form counts, from App\Support\Bill, so a reader or an agent without JavaScript still gets real totals. Below sm each row stacks, with its column name in front of each figure (data-label). Clicking a row jumps the calculator above to that form count. --}}
@php
    $p = config('billing.per_form');
    $bill = \App\Support\Bill::class;
    $head = 'border-b border-zinc-200 px-5 py-3.5 font-medium';
    $cell = 'px-5 py-3.5 text-right whitespace-nowrap max-sm:flex max-sm:justify-between max-sm:gap-4 max-sm:py-1 max-sm:before:font-mono max-sm:before:text-[0.6875rem] max-sm:before:tracking-[0.1em] max-sm:before:text-zinc-500 max-sm:before:uppercase max-sm:before:content-[attr(data-label)]';
@endphp
<div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white shadow-xs">
    <table class="w-full text-left tabular-nums max-sm:block max-sm:[&>tbody]:block">
        <caption class="sr-only">What your bill comes to</caption>
        <thead class="bg-zinc-50 font-mono text-[0.6875rem] tracking-[0.1em] text-zinc-500 uppercase max-sm:hidden">
            <tr>
                <th scope="col" class="{{ $head }}">Forms</th>
                <th scope="col" class="{{ $head }} text-right">Submissions included a month</th>
                <th scope="col" class="{{ $head }} text-right">Billed monthly</th>
                <th scope="col" class="{{ $head }} text-right">Billed yearly</th>
            </tr>
        </thead>
        <tbody>
            @foreach ([$p['min_forms'], $p['full_price_forms'], 25, 50, 100] as $forms)
                <tr
                    data-sample-forms="{{ $forms }}"
                    tabindex="0"
                    role="button"
                    aria-label="Load {{ $forms }} forms into calculator"
                    @class([
                        'cursor-pointer border-zinc-200 font-mono text-[0.9375rem] transition-colors hover:bg-zinc-50 focus-visible:bg-zinc-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-zinc-900 not-last:border-b max-sm:block max-sm:py-3',
                        'bg-green-50/70' => $forms === 25,
                    ])>
                    <td class="px-5 py-3.5 font-semibold whitespace-nowrap text-zinc-900 max-sm:block max-sm:pb-1.5 max-sm:font-sans max-sm:after:content-['_forms']">{{ $forms === $p['min_forms'] ? '1 to '.$forms : $forms }}</td>
                    <td data-label="Included a month" class="{{ $cell }} text-zinc-600">{{ number_format($forms * $p['submissions']) }}</td>
                    <td data-label="Billed monthly" class="{{ $cell }} text-zinc-900">{{ $bill::format($bill::monthly($forms)) }} a month</td>
                    <td data-label="Billed yearly" class="{{ $cell }} font-semibold text-zinc-900">{{ $bill::format($bill::yearly($forms)) }} a year</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
