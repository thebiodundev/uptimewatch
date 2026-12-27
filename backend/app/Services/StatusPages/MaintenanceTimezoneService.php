<?php

namespace App\Services\StatusPages;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Handles timezone-aware parsing, DST validation, UTC conversion, and localized display
 * for scheduled maintenance windows.
 *
 * DST Policy (documented in docs/ARCHITECTURE.md & docs/SECURITY.md):
 * - Nonexistent local wall-clock times during a spring-forward gap (e.g. 2026-03-29 01:30 in Europe/London)
 *   are REJECTED with an InvalidArgumentException so administrators never schedule an unintended shifted time.
 * - Ambiguous local wall-clock times during a fall-back overlap (e.g. 2026-10-25 01:30 in Europe/London)
 *   are deterministically resolved to the EARLIER (pre-transition DST) UTC occurrence, matching standard
 *   RFC 5545 calendar scheduling conventions.
 */
class MaintenanceTimezoneService
{
    public function isValidTimezone(string $timezone): bool
    {
        return in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL), true);
    }

    /**
     * Parse a local wall-clock datetime (e.g. "2026-06-15T14:30" or "2026-06-15 14:30:00")
     * in the given IANA timezone and convert it to UTC.
     *
     * Explicit ISO-8601 timestamps with an explicit offset or trailing "Z" are also accepted
     * and converted directly to UTC without local ambiguity.
     *
     * @return array{utc: CarbonImmutable, ambiguous: bool, offset_seconds: int}
     *
     * @throws InvalidArgumentException
     */
    public function parseLocalToUtc(string $rawValue, string $timezone): array
    {
        $value = trim($rawValue);
        if ($value === '') {
            throw new InvalidArgumentException('A date and time value is required.');
        }

        if (! $this->isValidTimezone($timezone)) {
            throw new InvalidArgumentException("The timezone [{$timezone}] is not a valid IANA timezone.");
        }

        // Explicit offset / Z timestamp: unambiguous instant
        if (preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', $value) === 1) {
            try {
                $parsed = CarbonImmutable::parse($value)->utc();
            } catch (\Throwable) {
                throw new InvalidArgumentException('The provided timestamp format is invalid.');
            }

            $inZone = $parsed->setTimezone($timezone);

            return [
                'utc' => $parsed,
                'ambiguous' => false,
                'offset_seconds' => $inZone->utcOffset() * 60,
            ];
        }

        // Normalize "YYYY-MM-DDTHH:MM" or "YYYY-MM-DD HH:MM[:SS]"
        $normalized = str_replace('T', ' ', $value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})(?::(\d{2}))?$/', $normalized, $matches) !== 1) {
            throw new InvalidArgumentException('Enter a valid local date and time (YYYY-MM-DDTHH:MM).');
        }

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];
        $hour = (int) $matches[4];
        $minute = (int) $matches[5];
        $second = isset($matches[6]) && $matches[6] !== '' ? (int) $matches[6] : 0;

        if (! checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
            throw new InvalidArgumentException('The provided calendar date or clock time is invalid.');
        }

        $wallClock = sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second);
        $tz = new DateTimeZone($timezone);

        // Step 1: Check for nonexistent wall-clock time (DST spring-forward gap)
        $native = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $wallClock, $tz);
        if ($native === false) {
            throw new InvalidArgumentException('Unable to parse the provided date and time.');
        }

        if ($native->format('Y-m-d H:i:s') !== $wallClock) {
            throw new InvalidArgumentException(
                "The local time {$wallClock} does not exist in timezone {$timezone} because of a daylight-saving transition.",
            );
        }

        // Step 2: Detect ambiguous wall-clock time (DST fall-back overlap) using timezone transitions
        $candidateTimestamp = $native->getTimestamp();
        $transitions = $tz->getTransitions($candidateTimestamp - 86400, $candidateTimestamp + 86400);

        $matchingOffsets = [];
        if (is_array($transitions)) {
            $checkedOffsets = [];
            foreach ($transitions as $transition) {
                if (! isset($transition['offset'])) {
                    continue;
                }
                $offset = (int) $transition['offset'];
                if (isset($checkedOffsets[$offset])) {
                    continue;
                }
                $checkedOffsets[$offset] = true;

                // Treat $wallClock as if it occurred at this specific UTC offset
                $utcNaive = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $wallClock, new DateTimeZone('UTC'));
                if ($utcNaive === false) {
                    continue;
                }

                $candidateUtcTs = $utcNaive->getTimestamp() - $offset;
                $verifiedLocal = (new DateTimeImmutable('@'.$candidateUtcTs))->setTimezone($tz);

                if (
                    $verifiedLocal->format('Y-m-d H:i:s') === $wallClock
                    && $verifiedLocal->getOffset() === $offset
                ) {
                    $matchingOffsets[$candidateUtcTs] = $offset;
                }
            }
        }

        if (count($matchingOffsets) >= 2) {
            // Ambiguous fall-back time: deterministically select the EARLIER UTC timestamp (pre-transition DST offset)
            ksort($matchingOffsets);
            $earlierUtcTs = array_key_first($matchingOffsets);
            $earlierOffset = $matchingOffsets[$earlierUtcTs];

            return [
                'utc' => CarbonImmutable::createFromTimestampUTC($earlierUtcTs),
                'ambiguous' => true,
                'offset_seconds' => $earlierOffset,
            ];
        }

        return [
            'utc' => CarbonImmutable::instance($native)->utc(),
            'ambiguous' => false,
            'offset_seconds' => $native->getOffset(),
        ];
    }

    public function formatForDisplay(CarbonInterface $utcTimestamp, string $timezone): string
    {
        $tz = $this->isValidTimezone($timezone) ? $timezone : 'UTC';

        return CarbonImmutable::instance($utcTimestamp)
            ->utc()
            ->setTimezone($tz)
            ->format('M j, Y H:i T');
    }

    public function formatForDateTimeLocalInput(CarbonInterface $utcTimestamp, string $timezone): string
    {
        $tz = $this->isValidTimezone($timezone) ? $timezone : 'UTC';

        return CarbonImmutable::instance($utcTimestamp)
            ->utc()
            ->setTimezone($tz)
            ->format('Y-m-d\TH:i');
    }
}
