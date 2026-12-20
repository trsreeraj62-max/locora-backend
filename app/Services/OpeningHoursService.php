<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Computes accurate real-time Open / Closed / Unknown status from structured
 * 7-day weekly opening hours in the Asia/Kolkata timezone (supporting multiple
 * sessions per day, closed days, 24-hour days, and overnight sessions).
 * Never guesses or invents opening hours.
 */
class OpeningHoursService
{
    public const DAYS = [
        'monday',
        'tuesday',
        'wednesday',
        'thursday',
        'friday',
        'saturday',
        'sunday',
    ];

    public const TIMEZONE = 'Asia/Kolkata';

    /**
     * Validate structured weekly_hours array and return list of error messages (empty if valid).
     */
    public function validate(?string $hoursStatus, ?array $weeklyHours): array
    {
        if ($hoursStatus !== 'known') {
            return [];
        }

        if (! is_array($weeklyHours) || empty($weeklyHours)) {
            return ['Provide opening hours for the week or select "Hours not known".'];
        }

        $errors = [];
        foreach (self::DAYS as $day) {
            if (! isset($weeklyHours[$day]) || ! is_array($weeklyHours[$day])) {
                continue;
            }
            $entry = $weeklyHours[$day];
            $status = $entry['status'] ?? 'unknown';

            if (! in_array($status, ['open', 'closed', '24_hours', 'unknown'], true)) {
                $errors[] = "Invalid status for {$day}.";
                continue;
            }

            if ($status === 'open') {
                $sessions = $entry['sessions'] ?? [];
                if (! is_array($sessions) || count($sessions) === 0) {
                    $errors[] = "Add at least one opening session for " . ucfirst($day) . '.';
                    continue;
                }
                foreach ($sessions as $idx => $s) {
                    $open = $s['open'] ?? null;
                    $close = $s['close'] ?? null;
                    if (! $this->isValidTime($open) || ! $this->isValidTime($close)) {
                        $errors[] = "Invalid time format on " . ucfirst($day) . " (session " . ($idx + 1) . "). Use HH:MM.";
                    } elseif ($open === $close) {
                        $errors[] = "Opening and closing time cannot be identical on " . ucfirst($day) . '. Use 24-hour option instead.';
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * Evaluate current Open / Closed / Unknown status in Asia/Kolkata.
     */
    public function computeStatus(?string $hoursStatus, ?array $weeklyHours, ?Carbon $now = null): array
    {
        $localNow = ($now ? $now->copy() : now())->setTimezone(self::TIMEZONE);
        $todayKey = strtolower($localNow->format('l'));
        $yesterdayKey = strtolower($localNow->copy()->subDay()->format('l'));
        $currentMinutes = ($localNow->hour * 60) + $localNow->minute;

        if ($hoursStatus !== 'known' || ! is_array($weeklyHours) || empty($weeklyHours)) {
            return [
                'is_open' => null,
                'status' => 'unknown',
                'label' => 'Hours not available',
                'timezone' => self::TIMEZONE,
                'today' => $todayKey,
            ];
        }

        // 1. Check overnight sessions carried over from yesterday (e.g. 18:00 - 02:00).
        $yesterday = $weeklyHours[$yesterdayKey] ?? null;
        if (is_array($yesterday) && ($yesterday['status'] ?? null) === 'open') {
            foreach ($yesterday['sessions'] ?? [] as $session) {
                $open = $this->toMinutes($session['open'] ?? null);
                $close = $this->toMinutes($session['close'] ?? null);
                if ($open !== null && $close !== null && $close < $open) {
                    if ($currentMinutes < $close) {
                        return [
                            'is_open' => true,
                            'status' => 'open',
                            'label' => 'Open now',
                            'timezone' => self::TIMEZONE,
                            'today' => $todayKey,
                        ];
                    }
                }
            }
        }

        // 2. Check today's schedule.
        $today = $weeklyHours[$todayKey] ?? null;
        if (! is_array($today) || ! isset($today['status']) || $today['status'] === 'unknown') {
            return [
                'is_open' => null,
                'status' => 'unknown',
                'label' => 'Hours not available',
                'timezone' => self::TIMEZONE,
                'today' => $todayKey,
            ];
        }

        if ($today['status'] === '24_hours') {
            return [
                'is_open' => true,
                'status' => 'open',
                'label' => 'Open 24 hours',
                'timezone' => self::TIMEZONE,
                'today' => $todayKey,
            ];
        }

        if ($today['status'] === 'closed') {
            return [
                'is_open' => false,
                'status' => 'closed',
                'label' => 'Closed now',
                'timezone' => self::TIMEZONE,
                'today' => $todayKey,
            ];
        }

        foreach ($today['sessions'] ?? [] as $session) {
            $open = $this->toMinutes($session['open'] ?? null);
            $close = $this->toMinutes($session['close'] ?? null);
            if ($open === null || $close === null) {
                continue;
            }
            if ($close > $open) {
                if ($currentMinutes >= $open && $currentMinutes < $close) {
                    return [
                        'is_open' => true,
                        'status' => 'open',
                        'label' => 'Open now',
                        'timezone' => self::TIMEZONE,
                        'today' => $todayKey,
                    ];
                }
            } elseif ($close < $open) {
                // Overnight session starting today.
                if ($currentMinutes >= $open) {
                    return [
                        'is_open' => true,
                        'status' => 'open',
                        'label' => 'Open now',
                        'timezone' => self::TIMEZONE,
                        'today' => $todayKey,
                    ];
                }
            }
        }

        return [
            'is_open' => false,
            'status' => 'closed',
            'label' => 'Closed now',
            'timezone' => self::TIMEZONE,
            'today' => $todayKey,
        ];
    }

    private function isValidTime(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }

    private function toMinutes(mixed $value): ?int
    {
        if (! $this->isValidTime($value)) {
            return null;
        }
        [$h, $m] = explode(':', $value);
        return ((int) $h * 60) + (int) $m;
    }
}
