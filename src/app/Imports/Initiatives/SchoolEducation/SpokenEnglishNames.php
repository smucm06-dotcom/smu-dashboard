<?php

namespace App\Imports\Initiatives\SchoolEducation;

// How the Spoken English page writes the districts and names in its files. Districts are put in one spelling, as the
// design does, so the list, the visits and the replies agree (D.G Khan is Dera Ghazi Khan; TAUNSA SHARIF is Taunsa, the
// district it became). Names written in capitals are shown in title case, as the design shows them.
class SpokenEnglishNames
{
    // [district in lower-case letters only => as the page writes it], for spellings the shared list doesn't have.
    private const DISTRICTS = [
        'dgkhan' => 'Dera Ghazi Khan',
        'mandibahaudin' => 'Mandi Bahauddin',
        'rajanpur' => 'Rajanpur',
        'taunsasharif' => 'Taunsa',
    ];

    public static function district(mixed $value): ?string
    {
        $name = PsrpPhase1Districts::normalize($value);

        return $name === null ? null : (self::DISTRICTS[(string) preg_replace('/[^a-z]+/', '', strtolower($name))] ?? $name);
    }

    // Text written in capitals, in title case: each run of letters starts with a capital and goes on in small
    // letters (DSSS is Dsss, D.G.KHAN is D.G.Khan). Text with any small letter is shown as written.
    public static function title(?string $text): ?string
    {
        if ($text === null || preg_match('/\p{Ll}/u', $text) === 1 || preg_match('/\p{Lu}/u', $text) !== 1) {
            return $text;
        }

        return (string) preg_replace_callback('/\p{L}+/u', fn ($m) => mb_strtoupper(mb_substr($m[0], 0, 1)).mb_strtolower(mb_substr($m[0], 1)), $text);
    }
}
