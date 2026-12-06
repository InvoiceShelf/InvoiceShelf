<?php

namespace App\Support\Recurrence;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Cron\CronExpression;

/**
 * When a recurring schedule next falls due.
 *
 * A frequency is either a cron expression or a day interval such as
 * `@every 14d`, read in the company's time zone so schedules run at the start
 * of the company's day and not the server's. Moments go in and come out in the
 * application's zone, which is how the next-run columns are stored and compared
 * with `now()`.
 *
 * A cron expression names its own dates. A day interval only says how far
 * apart they are, so it counts from a start date: a schedule that starts on
 * 26 October and runs every 14 days runs on 26 October, 9 November and so on,
 * whenever its next run is worked out. Callers pass the schedule's start date
 * as `$startDate`; without one the interval counts from the moment given, which
 * is what a preview with no start date wants.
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
    public static function next(
        string $frequency,
        CarbonInterface|string $after,
        string $timezone,
        CarbonInterface|string|null $startDate = null,
    ): CarbonImmutable {
        $from = self::moment($after, $timezone);
        $interval = self::intervalDays($frequency);

        if ($interval !== null) {
            return self::onInterval($interval, $from, $startDate, $timezone, inclusive: false)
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
    public static function onOrAfter(
        string $frequency,
        CarbonInterface|string $moment,
        string $timezone,
        CarbonInterface|string|null $startDate = null,
    ): CarbonImmutable {
        $from = self::moment($moment, $timezone);
        $interval = self::intervalDays($frequency);

        if ($interval !== null) {
            return self::onInterval($interval, $from, $startDate, $timezone, inclusive: true)
                ->setTimezone(config('app.timezone', 'UTC'));
        }

        return self::next($frequency, $from->subSecond(), $timezone);
    }

    /**
     * The last occurrence at or before the given moment.
     *
     * A day interval counts from `$startDate`, or from the moment's own day
     * when there is none. Steps before the start date count as well, so the
     * answer is always at or before the moment; the runner never goes back
     * past the run that fell due.
     */
    public static function latestAtOrBefore(
        string $frequency,
        CarbonInterface|string $moment,
        string $timezone,
        CarbonInterface|string|null $startDate = null,
    ): CarbonImmutable {
        $target = self::moment($moment, $timezone);
        $interval = self::intervalDays($frequency);

        if ($interval !== null) {
            if ($startDate === null) {
                return $target->startOfDay()->setTimezone(config('app.timezone', 'UTC'));
            }

            $origin = self::moment($startDate, $timezone)->startOfDay();
            $diffDays = self::daysBetween($origin, $target);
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
     * The next occurrences after the given moment, or from it when
     * `$inclusive`, for a preview.
     *
     * @return list<CarbonImmutable>
     */
    public static function upcoming(
        string $frequency,
        CarbonInterface|string $after,
        string $timezone,
        int $count = 5,
        bool $inclusive = false,
        CarbonInterface|string|null $startDate = null,
    ): array {
        if ($count <= 0) {
            return [];
        }

        $moment = $inclusive
            ? self::onOrAfter($frequency, $after, $timezone, $startDate)
            : self::next($frequency, $after, $timezone, $startDate);

        $dates = [$moment];

        for ($i = 1; $i < $count; $i++) {
            $moment = self::next($frequency, $moment, $timezone, $startDate);
            $dates[] = $moment;
        }

        return $dates;
    }

    /**
     * The days of a day interval, or null when the frequency is not one.
     *
     * Only the exact form `@every <N>d` is accepted, lower case with one
     * space, because the value is stored as given and the schedule forms
     * recognise a preset by comparing it as a string.
     */
    private static function intervalDays(string $frequency): ?int
    {
        if (preg_match('/^@every ([1-9]\d{0,3})d\z/', $frequency, $matches) !== 1) {
            return null;
        }

        $days = (int) $matches[1];

        return $days <= self::MAX_INTERVAL_DAYS ? $days : null;
    }

    /**
     * The first day of a day interval strictly after the moment, or at or
     * after it when `$inclusive`, at the start of the company's day.
     *
     * Days are counted from the start date (the moment's own day without
     * one) and never fall before it. Steps are added to the start date
     * rather than to each other, so a day the clocks change on cannot
     * shift the ones after it.
     */
    private static function onInterval(
        int $interval,
        CarbonImmutable $moment,
        CarbonInterface|string|null $startDate,
        string $timezone,
        bool $inclusive,
    ): CarbonImmutable {
        $origin = ($startDate === null ? $moment : self::moment($startDate, $timezone))->startOfDay();

        if ($origin->greaterThan($moment) || ($inclusive && $origin->equalTo($moment))) {
            return $origin;
        }

        $steps = intdiv(self::daysBetween($origin, $moment), $interval);

        do {
            $candidate = $origin->addDays($steps * $interval)->startOfDay();
            $steps++;
        } while ($inclusive ? $candidate->lessThan($moment) : $candidate->lessThanOrEqualTo($moment));

        return $candidate;
    }

    /**
     * Calendar days from one moment's local date to another's, counted on
     * bare dates so a 23 or 25 hour day still counts as one.
     */
    private static function daysBetween(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $fromDate = CarbonImmutable::createFromFormat('!Y-m-d', $from->toDateString(), 'UTC');
        $toDate = CarbonImmutable::createFromFormat('!Y-m-d', $to->toDateString(), 'UTC');

        return (int) $fromDate->diffInDays($toDate, false);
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
