<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Models\Initiatives\SchoolEducation\NsseSchool;
use App\Models\Initiatives\SchoolEducation\NsseVisit;

// How a Nawaz Sharif School of Eminence campus is recognised in the files that don't carry the department's school
// code. The visit file has SMU's own number for each campus (NSSE-001) and the campus address; the response file
// has a site name, which is part of the address, and the district. The design matched them this way:
// - A visit is the department's campus with the same address (letters and digits compared, nothing else). All
//   visits with the same SMU number are the same campus.
// - A report is the campus in its district whose address shares the most words with the site name, when no other
//   campus there shares as many. Words that say nothing about the place ("road", "near", "school") don't count.
class NsseCampuses
{
    private const COMMON_WORDS = ['road', 'main', 'near', 'the', 'and', 'school', 'site', 'pakistan', 'nawaz', 'sharif', 'eminence', 'campus'];

    // An address as it is compared: lower-case letters and digits only.
    public static function addressKey(?string $address): ?string
    {
        $key = (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower((string) $address));

        return $key === '' ? null : substr($key, 0, 255);
    }

    // The words of a site name or address that tell places apart.
    public static function words(?string $text): array
    {
        preg_match_all('/[a-z0-9+]+/', mb_strtolower((string) $text), $found);

        return array_values(array_unique(array_filter(
            $found[0],
            fn ($word) => strlen($word) > 2 && ! in_array($word, self::COMMON_WORDS, true)
        )));
    }

    // The code of the campus a report's site name is on, from $campuses: [['code' =>, 'district' =>, 'address' =>,
    // 'tehsil' =>], …]. Only campuses in the report's district are looked at: the one with the same address, else
    // the one sharing the most words with the site name (its tehsil counts too), if no other shares as many.
    public static function match(?string $site, ?string $district, array $campuses): ?string
    {
        $district = mb_strtolower(trim((string) $district));
        $here = array_values(array_filter($campuses, fn ($campus) => mb_strtolower(trim((string) $campus['district'])) === $district));
        $key = self::addressKey($site);

        foreach ($here as $campus) {
            if ($key !== null && self::addressKey($campus['address']) === $key) {
                return $campus['code'];
            }
        }

        $words = self::words($site);
        $scores = [];

        foreach ($here as $campus) {
            $scores[$campus['code']] = count(array_intersect($words, self::words($campus['address'].' '.($campus['tehsil'] ?? ''))));
        }

        arsort($scores);
        $best = array_slice($scores, 0, 2, true);
        $first = reset($best);

        if ($first === false || $first < 1 || (count($best) > 1 && next($best) === $first)) {
            return null;
        }

        return (string) array_key_first($best);
    }

    // Every campus a report can be on: the department's list, then campuses SMU visited that are not on it (by
    // their SMU number), with the district each is shown under.
    public static function all(): array
    {
        $campuses = [];
        $listed = [];

        foreach (NsseSchool::query()->toBase()->orderBy('id')->get(['school_code', 'district', 'tehsil', 'campus_address', 'address_key']) as $school) {
            $campuses[] = ['code' => $school->school_code, 'district' => $school->district, 'address' => $school->campus_address, 'tehsil' => $school->tehsil];

            if ($school->address_key !== null) {
                $listed[$school->address_key] = true;
            }
        }

        // A visited campus whose visits all have an address not on the list.
        $visited = [];

        foreach (NsseVisit::query()->toBase()->orderByDesc('round')->orderByDesc('id')->get(['school_id', 'district', 'tehsil', 'site', 'site_key']) as $visit) {
            $visited[$visit->school_id] ??= ['code' => $visit->school_id, 'district' => $visit->district, 'address' => $visit->site, 'tehsil' => $visit->tehsil, 'listed' => false];

            if ($visit->site_key !== null && isset($listed[$visit->site_key])) {
                $visited[$visit->school_id]['listed'] = true;
            }
        }

        foreach ($visited as $campus) {
            if (! $campus['listed']) {
                unset($campus['listed']);
                $campuses[] = $campus;
            }
        }

        return $campuses;
    }
}
