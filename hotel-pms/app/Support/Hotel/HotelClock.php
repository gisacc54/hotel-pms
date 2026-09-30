<?php

namespace App\Support\Hotel;

use Carbon\CarbonImmutable;

/**
 * Dates and times in the current hotel's time zone (rule 4, NFR-16). Timestamps are stored in
 * UTC; "today", stay dates and report ranges follow the hotel's calendar.
 */
final class HotelClock
{
    /**
     * Nights that can be priced, blocked or sold: today and the next 729 (Channex accepts
     * availability and rates up to 730 days ahead).
     */
    public const HORIZON_DAYS = 730;

    public function __construct(private readonly CurrentHotel $currentHotel) {}

    public function timezone(): string
    {
        return $this->currentHotel->hotel()->timezone;
    }

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone());
    }

    public function today(): CarbonImmutable
    {
        return $this->now()->startOfDay();
    }

    /**
     * The last night of the horizon (today + 729 in the hotel's calendar).
     */
    public function horizonEnd(): CarbonImmutable
    {
        return $this->today()->addDays(self::HORIZON_DAYS - 1);
    }

    /**
     * Hotel-local calendar dates (inclusive) as a UTC instant range [start, end).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function utcRange(string $fromDate, string $toDate): array
    {
        $timezone = $this->timezone();

        return [
            CarbonImmutable::createFromFormat('!Y-m-d', $fromDate, $timezone)->utc(),
            CarbonImmutable::createFromFormat('!Y-m-d', $toDate, $timezone)->addDay()->utc(),
        ];
    }
}
