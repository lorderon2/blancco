<?php

namespace App\Domain\Installations;

use Carbon\CarbonImmutable;
use DateTimeInterface;

final class Validity
{
    public static function firstDeadline(DateTimeInterface $created): CarbonImmutable
    {
        $day = CarbonImmutable::instance($created)->setTimezone('Europe/Warsaw')->startOfDay();
        $remainingDays = 3;

        while ($remainingDays > 0) {
            if (! $day->isWeekend() && ! self::isPolishHoliday($day)) {
                $remainingDays--;
            }
            $day = $day->addDay();
        }

        return $day->utc();
    }

    public static function retryDeadline(DateTimeInterface $success): CarbonImmutable
    {
        return CarbonImmutable::instance($success)->setTimezone('Europe/Warsaw')->startOfDay()->addDay()->utc();
    }

    private static function isPolishHoliday(CarbonImmutable $day): bool
    {
        if (in_array($day->format('m-d'), ['01-01', '01-06', '05-01', '05-03', '08-15', '11-01', '11-11', '12-25', '12-26'], true)
            || ($day->year >= 2025 && $day->format('m-d') === '12-24')) {
            return true;
        }

        $easter = self::easterSunday($day->year);

        return $day->equalTo($easter) || $day->equalTo($easter->addDay())
            || $day->equalTo($easter->addDays(49)) || $day->equalTo($easter->addDays(60));
    }

    /**
     * Gregorian Easter date using the Meeus/Jones/Butcher algorithm.
     */
    private static function easterSunday(int $year): CarbonImmutable
    {
        $goldenNumber = $year % 19;
        $century = intdiv($year, 100);
        $yearOfCentury = $year % 100;
        $centuryLeapYears = intdiv($century, 4);
        $solarCorrection = intdiv($century + 8, 25);
        $lunarCorrection = intdiv($century - $solarCorrection + 1, 3);
        $epact = (19 * $goldenNumber + $century - $centuryLeapYears - $lunarCorrection + 15) % 30;
        $weekdayCorrection = (32 + 2 * ($century % 4) + 2 * intdiv($yearOfCentury, 4) - $epact - $yearOfCentury % 4) % 7;
        $exception = intdiv($goldenNumber + 11 * $epact + 22 * $weekdayCorrection, 451);
        $monthAndDay = $epact + $weekdayCorrection - 7 * $exception + 114;

        return CarbonImmutable::createMidnightDate($year, intdiv($monthAndDay, 31), $monthAndDay % 31 + 1, 'Europe/Warsaw');
    }
}
