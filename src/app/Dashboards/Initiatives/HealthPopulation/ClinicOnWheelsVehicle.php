<?php

namespace App\Dashboards\Initiatives\HealthPopulation;

// Tells the Clinics on Wheels apart by the vehicle number on the visit form. The same vehicle is typed many ways
// ("LEG 17 2261", "2261 LEG 17", "LEG-2261"), so only its number is used; the letters and the registration year are
// not. A clinic written by a code name ("Hazro-25-1-COW") keeps that name.
class ClinicOnWheelsVehicle
{
    // "Hazro-25-1-COW" or "Hazro COW USG": the town, then the clinic's number or USG for the ultrasound vehicle.
    private const CODE_NAME = '/\b([A-Za-z]{4,}(?: [A-Za-z]{4,})*)[\s.-]+(?:\d{2}[\s.-]+(\d{1,2})[\s.-]*COW|COW[\s.-]+(USG))\b/i';

    // Towns the forms have typed two ways.
    private const TOWN_SPELLINGS = ['Haxzo' => 'Hazro'];

    // A two-digit number up to this one is read as the registration year (2010 to 2026), not the vehicle's number.
    private const YEARS = [10, 26];

    // The clinic's key within its district, or null when no usable number was written ("Null", "Not available").
    public static function key(string $written): ?string
    {
        $code = preg_match(self::CODE_NAME, $written, $name, PREG_OFFSET_CAPTURE) === 1 ? $name[0][1] : null;
        $number = null;

        preg_match_all('/\d+/', $written, $found, PREG_OFFSET_CAPTURE);

        foreach ($found[0] as [$digits, $at]) {
            $isNumber = strlen($digits) >= 3
                // A short number counts right after the letters ("LEG-45"), unless it is a year.
                || (strlen($digits) === 2
                    && ((int) $digits < self::YEARS[0] || (int) $digits > self::YEARS[1])
                    && preg_match('/[A-Za-z][\s#:.-]*$/', substr($written, 0, $at)) === 1);

            if ($isNumber) {
                $number = [$digits, $at];

                break;
            }
        }

        if ($code !== null && ($number === null || $code < $number[1])) {
            $town = ucwords(strtolower($name[1][0]));
            $town = self::TOWN_SPELLINGS[$town] ?? $town;

            return ($name[2][0] ?? '') !== '' ? $town.' COW-'.$name[2][0] : $town.' ultrasound';
        }

        return $number === null ? null : str_pad(ltrim($number[0], '0'), 3, '0', STR_PAD_LEFT);
    }

    // The clinic's vehicle as its visits write it most often; the first written on a tie.
    public static function label(array $written): string
    {
        $counts = array_count_values(array_filter($written, fn ($text) => $text !== ''));

        return $counts === [] ? '' : (string) array_search(max($counts), $counts, true);
    }
}
