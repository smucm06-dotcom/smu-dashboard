<?php

namespace App\Console\Commands;

use App\Dashboards\Initiatives\SpecializedHealthcare\TertiaryHospitalsDashboard;
use App\Dashboards\Initiatives\SpecializedHealthcare\TertiaryHospitalsSummary;
use App\Models\InitiativeFile;
use Illuminate\Console\Command;

// Fills the Tertiary Hospitals summary tables from the calls already saved: once after the summary tables are
// added, or at any time to count every file again. New uploads are counted on their own.
class SummarizeTertiaryHospitals extends Command
{
    protected $signature = 'tertiary-hospitals:summarize';

    protected $description = 'Count every Tertiary Hospitals call file into the page\'s summary tables again';

    public function handle(TertiaryHospitalsSummary $summary, TertiaryHospitalsDashboard $dashboard): int
    {
        $started = microtime(true);
        $this->info('Counting every call file into the summary tables…');

        $files = $summary->rebuild(function (?InitiativeFile $file) {
            $this->line('  counted: '.($file?->original_name ?? 'a file').' ('.number_format((int) $file?->row_count).' calls)');
        });

        $this->info('Working out the page\'s figures…');
        $dashboard->warm();

        $this->info(sprintf('Done: %d files in %d seconds.', $files, round(microtime(true) - $started)));

        return self::SUCCESS;
    }
}
