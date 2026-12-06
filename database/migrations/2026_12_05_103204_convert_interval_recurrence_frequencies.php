<?php

use App\Domains\Accounts\Models\CompanySetting;
use App\Support\Recurrence\Cadence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replace the "Every 2 Weeks" and "Every 15 days" presets with day intervals.
 *
 * The presets were the cron expressions `0 0 *\/14 * *` and `0 5 *\/15 * *`,
 * whose day-of-month step starts again every month, so they ran on the 1st,
 * 15th and 29th (and at 05:00 on the 1st, 16th and 31st), two or three days
 * apart at the end of most months. Both become `@every 14d` and `@every 15d`.
 *
 * A day interval counts from the schedule's start date, so a converted
 * schedule's next run moves onto those days. One that is already running moves
 * to the first of them on or after the next run it shows now, so it never runs
 * sooner than its screen says. One whose start date is still ahead starts the
 * way a new schedule with the interval would: an invoice one interval after the
 * start date, a bill or expense on the start date itself.
 */
return new class extends Migration
{
    private const FREQUENCY_MAP = [
        '0 0 */14 * *' => '@every 14d',
        '0 5 */15 * *' => '@every 15d',
    ];

    /**
     * Each schedule table, its next-run column, and whether its first run may
     * fall on the start date itself.
     */
    private const TABLES = [
        'recurring_invoices' => ['next_invoice_at', false],
        'recurring_costs' => ['next_run_at', true],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => [$nextRunColumn, $runsOnStartDate]) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach (self::FREQUENCY_MAP as $from => $to) {
                DB::table($table)
                    ->where('frequency', $from)
                    ->orderBy('id')
                    ->chunkById(100, function ($rows) use ($table, $nextRunColumn, $runsOnStartDate, $to): void {
                        foreach ($rows as $row) {
                            DB::table($table)->where('id', $row->id)->update([
                                'frequency' => $to,
                                $nextRunColumn => $this->nextRunOnInterval($to, $row->{$nextRunColumn}, $row, $runsOnStartDate),
                            ]);
                        }
                    });
            }
        }
    }

    /**
     * Only the frequencies go back. The next runs stay on the interval's
     * days, which the old cron expressions move on from after one run.
     */
    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach (self::FREQUENCY_MAP as $from => $to) {
                DB::table($table)->where('frequency', $to)->update(['frequency' => $from]);
            }
        }
    }

    private function nextRunOnInterval(string $frequency, ?string $nextRun, object $row, bool $runsOnStartDate): ?string
    {
        if ($nextRun === null || $row->starts_at === null) {
            return $nextRun;
        }

        $timezone = CompanySetting::timeZone($row->company_id);
        $startDate = substr((string) $row->starts_at, 0, 10);

        if ($startDate > CarbonImmutable::now($timezone)->toDateString()) {
            $first = $runsOnStartDate
                ? Cadence::onOrAfter($frequency, $startDate, $timezone, $startDate)
                : Cadence::next($frequency, $startDate, $timezone, $startDate);

            return $first->format('Y-m-d H:i:s');
        }

        return Cadence::onOrAfter($frequency, $nextRun, $timezone, $startDate)->format('Y-m-d H:i:s');
    }
};
