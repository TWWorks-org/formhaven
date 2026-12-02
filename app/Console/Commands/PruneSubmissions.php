<?php

namespace App\Console\Commands;

use App\Actions\RehearseRefusal;
use App\Models\Form;
use App\Models\Submission;
use Illuminate\Console\Command;

class PruneSubmissions extends Command
{
    protected $signature = 'submissions:prune';

    protected $description = 'Delete submissions older than their form\'s retention period';

    public function handle(): int
    {
        $deleted = 0;

        Form::query()->each(function (Form $form) use (&$deleted) {
            $deleted += $form->submissions()
                ->where('created_at', '<', now()->subDays($form->retention_days))
                ->delete();
        });

        $this->info("Deleted {$deleted} expired submissions.");

        // A rehearsal nobody sent again or removed is gone after a day, whatever the form keeps.
        $rehearsals = Submission::rehearsals()
            ->where('created_at', '<', now()->subHours(RehearseRefusal::KEPT_HOURS))
            ->delete();

        $this->info("Deleted {$rehearsals} old rehearsals.");

        return self::SUCCESS;
    }
}
