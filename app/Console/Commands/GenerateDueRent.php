<?php

namespace App\Console\Commands;

use App\Support\RentSchedule;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateDueRent extends Command
{
    protected $signature = 'rent:generate-due {--as-of= : Generate for the month containing this date (default: today)}';

    protected $description = 'Renew agreements that renew automatically, then create the expected monthly rent payments (idempotent)';

    public function handle(): int
    {
        $asOf = $this->option('as-of') ? Carbon::parse($this->option('as-of')) : now();
        // First, so an agreement renewing today is covered by the generator below
        $renewed = RentSchedule::renewDue();
        if ($renewed) {
            $this->info(sprintf('%d agreement(s) renewed for another year.', $renewed));
        }
        $created = RentSchedule::generateDue($asOf);

        $this->info(sprintf('%d payment(s) generated for %s.', $created, $asOf->format('F Y')));

        return self::SUCCESS;
    }
}
