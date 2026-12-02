<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What happened to one form in one month, counted at the moment it happened, so the monthly
 * report (App\Support\MonthlyReport) still has it after the failure is sent again and the
 * messages are pruned. The earliest row's created_at is when counting started for the form.
 */
class FormMonthlyCount extends Model
{
    public const COUNTERS = ['received', 'spam', 'sent', 'resent', 'refused', 'held'];

    protected $guarded = [];

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public static function monthOf(CarbonInterface $at): string
    {
        return $at->copy()->utc()->format('Y-m');
    }

    /** When counting started for this form, or null when it has no row at all. */
    public static function countingSince(int $formId): ?CarbonInterface
    {
        $first = static::where('form_id', $formId)->orderBy('created_at')->value('created_at');

        return $first ? Carbon::parse($first) : null;
    }

    /** The row that marks when counting starts for a new form. */
    public static function start(Form $form): void
    {
        self::safely(fn () => static::query()->insertOrIgnore([
            'form_id' => $form->id, 'month' => static::monthOf(now()), 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    /**
     * Add (or, with a negative delta, take away) to the counters of the month of $at; never below zero.
     * Something that happened before counting started for the form is left out: its month was never
     * counted, so a correction or a late Send again must not make up a partial row for it.
     *
     * Never throws: this sits next to receiving and sending, which must not fail because of a count.
     *
     * @param  array<string, int>  $deltas  counter => delta, counters from COUNTERS
     */
    public static function bump(int $formId, CarbonInterface $at, array $deltas): void
    {
        self::safely(function () use ($formId, $at, $deltas) {
            $deltas = array_intersect_key($deltas, array_flip(self::COUNTERS));

            if ($deltas === []) {
                return;
            }

            $since = static::countingSince($formId);
            if ($since !== null && $at->lt($since)) {
                return;
            }

            $now = now();
            $insert = ['form_id' => $formId, 'month' => static::monthOf($at), 'created_at' => $now, 'updated_at' => $now];
            $update = ['updated_at' => $now];

            foreach ($deltas as $counter => $delta) {
                $insert[$counter] = max(0, (int) $delta);
                $update[$counter] = DB::raw('max(0, form_monthly_counts.'.$counter.' + ('.(int) $delta.'))');
            }

            static::query()->upsert([$insert], ['form_id', 'month'], $update);
        });
    }

    private static function safely(callable $count): void
    {
        try {
            $count();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
