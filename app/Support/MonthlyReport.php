<?php

namespace App\Support;

use App\Models\DeliveryFailure;
use App\Models\Form;
use App\Models\FormMonthlyCount;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One form's month in numbers and in a line an agency can paste into its client's monthly report.
 * The dashboard, REST and MCP all show this.
 *
 * The line claims only what the code knows. A sent email means the mail provider accepted it for
 * sending, never that anyone received or read it. "Still waiting" is read from the failures that
 * exist now, so it stays true for a past month after Send again. A month before counting started
 * has no report at all, and a month counting started in part of is labelled from that day.
 */
class MonthlyReport
{
    /** The last full month and the month so far, each null where nothing was counted. */
    public static function recent(Form $form): array
    {
        $now = now()->utc();

        return [
            'last_month' => self::for($form, $now->copy()->startOfMonth()->subMonthNoOverflow()),
            'this_month' => self::for($form, $now),
        ];
    }

    /**
     * Batch-loads recent() for a collection of forms in at most 3 queries instead of up to 6 per form.
     *
     * @param  Collection<int, Form>  $forms
     * @return array<int, array{last_month: ?array, this_month: ?array}>
     */
    public static function recentForForms(Collection $forms): array
    {
        if ($forms->isEmpty()) {
            return [];
        }

        $now = now()->utc();
        $lastStart = $now->copy()->startOfMonth()->subMonthNoOverflow();
        $thisStart = $now->copy()->startOfMonth();
        $lastEnd = $lastStart->copy()->endOfMonth();
        $thisEnd = $thisStart->copy()->endOfMonth();

        $formIds = $forms->pluck('id')->all();
        $sinces = FormMonthlyCount::whereIn('form_id', $formIds)
            ->selectRaw('form_id, min(created_at) as since')
            ->groupBy('form_id')
            ->pluck('since', 'form_id')
            ->map(fn ($at) => Carbon::parse($at)->utc());

        $activeIds = $sinces->filter(fn (CarbonInterface $since) => $since->lte($thisEnd))->keys()->all();

        $rows = $activeIds === [] ? collect() : FormMonthlyCount::whereIn('form_id', $activeIds)
            ->whereIn('month', [FormMonthlyCount::monthOf($lastStart), FormMonthlyCount::monthOf($thisStart)])
            ->get()
            ->keyBy(fn (FormMonthlyCount $row) => $row->form_id.':'.$row->month);

        // Fetch open submission failures across the 2-month window in one query, then count per form/month in PHP.
        $failures = $activeIds === [] ? collect() : DeliveryFailure::whereIn('form_id', $activeIds)
            ->whereNotNull('submission_id')
            ->whereRaw('coalesce(first_failed_at, created_at) between ? and ?', [$lastStart->toDateTimeString(), $thisEnd->toDateTimeString()])
            ->whereHas('submission', fn ($query) => $query->where('data', '!=', '[]'))
            ->get(['form_id', DB::raw('coalesce(first_failed_at, created_at) as failed_at')])
            ->groupBy('form_id');

        $countWaiting = function (int $formId, CarbonInterface $start, CarbonInterface $end, ?CarbonInterface $since) use ($now, $failures): int {
            if ($start->gt($now) || $since === null || $since->gt($end)) {
                return 0;
            }
            $fromStr = ($since->gt($start) ? $since : $start)->toDateTimeString();
            $endStr = $end->toDateTimeString();

            return ($failures->get($formId) ?? collect())
                ->filter(fn ($row) => $row->failed_at >= $fromStr && $row->failed_at <= $endStr)
                ->count();
        };

        $lastKey = FormMonthlyCount::monthOf($lastStart);
        $thisKey = FormMonthlyCount::monthOf($thisStart);
        $reports = [];

        foreach ($forms as $form) {
            $since = $sinces->get($form->id);
            $reports[$form->id] = [
                'last_month' => self::buildMonth($form, $lastStart, $now, $since, $rows->get($form->id.':'.$lastKey), $countWaiting($form->id, $lastStart, $lastEnd, $since)),
                'this_month' => self::buildMonth($form, $thisStart, $now, $since, $rows->get($form->id.':'.$thisKey), $countWaiting($form->id, $thisStart, $thisEnd, $since)),
            ];
        }

        return $reports;
    }

    /**
     * @return ?array{month: string, period: string, from: string, to: string, complete: bool, counts: array<string, int>, line: string}
     */
    public static function for(Form $form, CarbonInterface $month): ?array
    {
        $start = $month->copy()->utc()->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $now = now()->utc();
        $since = FormMonthlyCount::countingSince($form->id)?->utc();

        if ($start->gt($now) || $since === null || $since->gt($end)) {
            return null;
        }

        $from = $since->gt($start) ? $since : $start;
        $row = FormMonthlyCount::where('form_id', $form->id)->where('month', FormMonthlyCount::monthOf($start))->first();

        // Emails that first failed or were held in this period and are still not sent: the failure row
        // is deleted by Send again (a new one keeps first_failed_at when it fails again) and goes with
        // a pruned message, and a message whose answers are gone cannot be sent again.
        $waiting = DeliveryFailure::where('form_id', $form->id)->whereNotNull('submission_id')
            ->whereRaw('coalesce(first_failed_at, created_at) between ? and ?', [$from->toDateTimeString(), $end->toDateTimeString()])
            ->whereHas('submission', fn ($query) => $query->where('data', '!=', '[]'))
            ->count();

        return self::buildMonth($form, $start, $now, $since, $row, $waiting);
    }

    /**
     * @return ?array{month: string, period: string, from: string, to: string, complete: bool, counts: array<string, int>, line: string}
     */
    private static function buildMonth(Form $form, CarbonInterface $start, CarbonInterface $now, ?CarbonInterface $since, ?FormMonthlyCount $row, int $waiting): ?array
    {
        $end = $start->copy()->endOfMonth();

        if ($start->gt($now) || $since === null || $since->gt($end)) {
            return null;
        }

        $from = $since->gt($start) ? $since : $start;
        $to = $end->gt($now) ? $now : $end;
        $complete = $end->lte($now);
        $count = fn (string $counter) => (int) ($row?->{$counter} ?? 0);

        $counts = [
            'received' => $count('received'),
            'spam' => $count('spam'),
            'emails_sent' => $count('sent'),
            'emails_sent_again' => $count('resent'),
            'emails_refused' => $count('refused'),
            'emails_held' => $count('held'),
            'emails_waiting' => $waiting,
        ];

        $period = self::period($from, $to, $start, $complete);

        return [
            'month' => $start->format('Y-m'),
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'complete' => $complete,
            'counts' => $counts,
            'line' => self::line($form->name, $period, $counts),
        ];
    }

    /** "October 2026" for a whole month, else the days it covers: "25 to 30 November 2026", "1 to 12 December 2026". */
    private static function period(CarbonInterface $from, CarbonInterface $to, CarbonInterface $start, bool $complete): string
    {
        if ($complete && $from->eq($start)) {
            return $start->format('F Y');
        }

        return $from->isSameDay($to) ? $from->format('j F Y') : $from->format('j').' to '.$to->format('j F Y');
    }

    /** @param  array<string, int>  $c */
    public static function line(string $name, string $period, array $c): string
    {
        $n = fn (int $count, string $one, string $many) => number_format($count).' '.($count === 1 ? $one : $many);
        $was = fn (int $count) => $count === 1 ? 'was' : 'were';

        $sentences = [match (true) {
            $c['received'] === 0 && $c['spam'] === 0 => "{$name}, {$period}: no messages came in.",
            $c['received'] === 0 => "{$name}, {$period}: no real messages came in, and ".$n($c['spam'], 'spam message', 'spam messages').' '.$was($c['spam']).' filtered out.',
            $c['spam'] === 0 => "{$name}, {$period}: ".$n($c['received'], 'message', 'messages').' received, no spam.',
            default => "{$name}, {$period}: ".$n($c['received'], 'message', 'messages').' received, '.$n($c['spam'], 'spam message', 'spam messages').' filtered out.',
        }];

        $failed = $c['emails_refused'] + $c['emails_held'];

        if ($c['emails_sent'] > 0) {
            $sentences[] = $n($c['emails_sent'], 'notification email', 'notification emails').' '.$was($c['emails_sent']).' accepted for sending by the mail provider.';
        } elseif ($c['received'] > 0 && $failed === 0) {
            $sentences[] = 'No notification emails went out.';
        }

        if ($c['emails_refused'] > 0) {
            $sentences[] = $n($c['emails_refused'], 'email', 'emails').' could not be sent to '.($c['emails_refused'] === 1 ? 'its address.' : 'their addresses.');
        }

        if ($c['emails_held'] > 0) {
            $sentences[] = $n($c['emails_held'], 'email', 'emails').' '.$was($c['emails_held']).' held back by the daily email limit.';
        }

        if ($failed > 0) {
            // Each failed email is counted once, in the month it first failed, and so is its resend.
            $again = min($c['emails_sent_again'], $failed);
            $waiting = $c['emails_waiting'];

            if ($waiting === 0 && $again === $failed) {
                $sentences[] = $failed === 1 ? 'It was sent again later.' : 'All '.number_format($failed).' were sent again later.';
            } else {
                if ($again > 0) {
                    $sentences[] = number_format($again).' of them '.$was($again).' sent again later.';
                }
                if ($waiting > 0) {
                    $sentences[] = ($failed === 1 ? 'It still waits' : number_format($waiting).' still '.($waiting === 1 ? 'waits' : 'wait')).' to be sent again, and '.($waiting === 1 ? 'the message is' : 'the messages are').' saved.';
                }
            }
        }

        return implode(' ', $sentences);
    }
}
