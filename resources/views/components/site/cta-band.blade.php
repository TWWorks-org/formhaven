@props(['title', 'text' => null, 'button' => null])
{{-- The closing Obsidian Sovereign call to action on every public page: pages pass copy, the action is always the trial.
     It is the last block in <main>: it runs edge to edge and cancels main's bottom padding, so it meets the footer. --}}
@php($trial = config('billing.trial_days'))
<section data-section="final-cta" class="relative -mx-6 mt-16 -mb-20 overflow-hidden border-t border-zinc-800 bg-zinc-950 px-6 py-16 text-white sm:-mx-8 sm:px-8 sm:py-20 xl:-mx-12 xl:px-12">
    <div aria-hidden="true" class="vault-dots pointer-events-none absolute inset-0"></div>
    <div class="relative z-10 flex flex-wrap items-center justify-between gap-8">
        <div class="flex min-w-0 flex-col gap-2">
            <h2 class="text-2xl font-semibold tracking-tight text-balance sm:text-[2.125rem] sm:leading-tight">{{ $title }}</h2>
            <p class="max-w-2xl text-zinc-300">{{ $text ?? $trial.' days free, no card. Then '.\App\Support\Bill::format(config('billing.per_form.monthly_eur')).' per form a month, '.\App\Support\Bill::format(config('billing.per_form.lower_monthly_eur')).' from the '.\App\Support\Bill::firstLowerForm().' form.' }}</p>
        </div>
        <a href="{{ route('register') }}" {{ \App\Support\Umami::click('final-cta', 'signup') }} class="rounded-md bg-white px-6 py-3.5 font-semibold whitespace-nowrap text-zinc-950 transition hover:bg-zinc-200">{{ $button ?? 'Start your '.$trial.'-day trial' }}</a>
    </div>
</section>
