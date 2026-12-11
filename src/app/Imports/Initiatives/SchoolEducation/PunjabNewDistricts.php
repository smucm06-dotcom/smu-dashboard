<?php

namespace App\Imports\Initiatives\SchoolEducation;

// Punjab's districts made from a tehsil of an older district. Department files often still list such a school
// under the old district, with the new district's name as its tehsil (Muzaffargarh, tehsil Kot Adu). A page
// that shows the districts as they are now puts those schools under the new district. This is a general list
// of place names, like the spellings in PsrpPhase1Districts, not data from any one file.
class PunjabNewDistricts
{
    // [tehsil, as a key (see key()) => the district made from it].
    private const FROM_TEHSIL = [
        'kotadu' => 'Kot Addu',
        'taunsa' => 'Taunsa',
        'taunsasharif' => 'Taunsa',
        'mure' => 'Murree',
        'talagang' => 'Talagang',
        'wazirabad' => 'Wazirabad',
    ];

    // The district made from this tehsil, or null when it is still part of its old district.
    public static function of(?string $tehsil): ?string
    {
        return $tehsil === null ? null : (self::FROM_TEHSIL[self::key($tehsil)] ?? null);
    }

    // [tehsil as written => the district made from it], for the tehsils given that became districts.
    public static function forTehsils(iterable $tehsils): array
    {
        $map = [];

        foreach ($tehsils as $tehsil) {
            if (is_string($tehsil) && ($district = self::of($tehsil)) !== null) {
                $map[$tehsil] = $district;
            }
        }

        return $map;
    }

    // A name for matching spellings: letters and digits only, in lower case, with a doubled letter written once,
    // so "KOT ADU" and "Kot Addu" match.
    public static function key(string $name): string
    {
        $plain = preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name)) ?? '';

        return (string) preg_replace('/(\p{L})\1+/u', '$1', $plain);
    }
}
