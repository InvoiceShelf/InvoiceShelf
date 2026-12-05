<?php

namespace App\Support\Recurrence;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Cron\CronExpression;

/**
 * When a recurring schedule next falls due.
 *
 * A frequency is either a cron expression or a day-interval expression such as
 * `@every 14d`, read in the company's time zone so schedules run at the start
 * of the company's day and not the server's. Moments go in and come out in the
 * application's zone, which is how the next-run columns are stored and compared
 * with `now()`.
 */
final class Cadence
{
    private const MAX_INTERVAL_DAYS = 3650;

    public static function isValid(?string $frequency): bool
    {
        return is_string($frequency)
            && (self::intervalDays($frequency) !== null || CronExpression::isValidExpression($frequency));
    }

    /**
     * The first occurrence strictly after the given moment.
     *
     * When the clocks go back, the hour before the change happens twice, and
     * the cron library finds a fixed time in it (02:30) in both passes. Like
     * cron itself, a schedule runs once at a wall-clock time: an occurrence
     * reading the same local time as the moment it follows is skipped.
     */
    public static function next(string $frequency, CarbonInterface|string $after, string $timezone): CarbonImmutable
    {
        $from = self::moment($after, $timezone);
        $interval = self::intervalDays($frequency);

        if ($interval !== null) {
            return $from->startOfDay()
                ->addDays($interval)
                ->startOfDay()
                ->setTimezone(config('app.timezone', 'UTC'));
        }

        $cron = new CronExpression($frequency);
        $next = CarbonImmutable::instance($cron->getNextRunDate($from, 0, false, $timezone));

        if ($next->setTimezone($timezone)->format('Y-m-d H:i') === $from->format('Y-m-d H:i')) {
            $next = CarbonImmutable::instance($cron->getNextRunDate($next, 0, false, $timezone));
        }

        return $next->setTimezone(config('app.timezone', 'UTC'));
    }

    /**
     * The first occurrence at or after the given moment.
     */
    public static function onOrAfter(string $frequency, CarbonInterface|string $moment, string $timezone): CarbonImmutable
    {
        $from = self::moment($moment, $timezone);
        $interval = self::intervalDays($frequency);

        if ($interval !== null) {
            $today = $from->startOfDay();
            $candidate = $today->greaterThanOrEqualTo($from)
                ? $today
                : $today->addDays($interval)->startOfDay();

            return $candidate->setTimezone(config('app.timezone', 'UTC'));
        }

        return self::next($frequency, $from->subSecond(), $timezone);
    }

    /**
     * The last occurrence at or before the given moment.
     *
     * For day-interval frequencies, an optional anchor fixes the cadence phase;
     * without one, the start of the moment's local day is returned.
     */
    public static function latestAtOrBefore(
        string $frequency,
        CarbonInterface|string $moment,
        string $timezone,
        CarbonInterface|string|null $anchor = null,
    ): CarbonImmutable {
        $target = self::moment($moment, $timezone);
        $interval = self::intervalDays($frequency);

        if ($interval !== null) {
            if ($anchor === null) {
                return $target->startOfDay()->setTimezone(config('app.timezone', 'UTC'));
            }

            $origin = self::moment($anchor, $timezone)->startOfDay();
            $originDate = CarbonImmutable::createFromFormat('!Y-m-d', $origin->toDateString(), 'UTC');
            $targetDate = CarbonImmutable::createFromFormat('!Y-m-d', $target->toDateString(), 'UTC');
            $diffDays = (int) $originDate->diffInDays($targetDate, false);
            $steps = $diffDays >= 0
                ? intdiv($diffDays, $interval)
                : (int) floor($diffDays / $interval);

            $candidate = $origin->addDays($steps * $interval)->startOfDay();

            if ($candidate->greaterThan($target)) {
                $candidate = $origin->addDays(($steps - 1) * $interval)->startOfDay();
            }

            return $candidate->setTimezone(config('app.timezone', 'UTC'));
        }

        $previous = (new CronExpression($frequency))->getPreviousRunDate($target, 0, true, $timezone);

        return CarbonImmutable::instance($previous)->setTimezone(config('app.timezone', 'UTC'));
    }

    /**
     * The next occurrences after the given moment, for a preview.
     *
     * @return list<CarbonImmutable>
     */
    public static function upcoming(
        string $frequency,
        CarbonInterface|string $after,
        string $timezone,
        int $count = 5,
        bool $inclusive = false,
    ): array {
        if ($count <= 0) {
            return [];
        }

        $moment = $inclusive
            ? self::onOrAfter($frequency, $after, $timezone)
            : self::next($frequency, $after, $timezone);

        $dates = [$moment];

        for ($i = 1; $i < $count; $i++) {
            $moment = self::next($frequency, $moment, $timezone);
            $dates[] = $moment;
        }

        return $dates;
    }

    private static function intervalDays(string $frequency): ?int
    {
        if (preg_match('/^@every\s+([1-9]\d*)d$/i', trim($frequency), $matches) !== 1) {
            return null;
        }

        $days = (int) $matches[1];

        return $days >= 1 && $days <= self::MAX_INTERVAL_DAYS ? $days : null;
    }

    /**
     * A moment in the company's zone. A bare date (`2026-10-01`) is the start
     * of that day where the company is, which is what a person means by a
     * schedule's start date; anything with a time is a stored moment in the
     * application's zone.
     */
    private static function moment(CarbonInterface|string $value, string $timezone): CarbonImmutable
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return CarbonImmutable::parse($value, $timezone)->startOfDay();
        }

        return CarbonImmutable::parse($value, config('app.timezone', 'UTC'))->setTimezone($timezone);
    }

    /**
     * The calendar date of a moment where the company is: the date a document
     * generated for that occurrence carries.
     */
    public static function localDate(CarbonInterface|string $moment, string $timezone): string
    {
        return CarbonImmutable::parse($moment, config('app.timezone', 'UTC'))->setTimezone($timezone)->toDateString();
    }
}
