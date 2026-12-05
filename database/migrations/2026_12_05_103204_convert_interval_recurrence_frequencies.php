<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replace the monthly-resetting step-cron presets with true day-interval
 * frequencies (`@every 14d` and `@every 15d`).
 */
return new class extends Migration
{
    private const FREQUENCY_MAP = [
        '0 0 */14 * *' => '@every 14d',
        '0 5 */15 * *' => '@every 15d',
    ];

    public function up(): void
    {
        $this->remap(self::FREQUENCY_MAP);
    }

    public function down(): void
    {
        $this->remap(array_flip(self::FREQUENCY_MAP));
    }

    /**
     * @param  array<string, string>  $mapping
     */
    private function remap(array $mapping): void
    {
        foreach (['recurring_invoices', 'recurring_costs'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($mapping as $from => $to) {
                DB::table($table)->where('frequency', $from)->update(['frequency' => $to]);
            }
        }
    }
};
