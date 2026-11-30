<?php

namespace App\Dashboards\Initiatives\SpecializedHealthcare;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Tertiary Hospitals Patient Feedback: each hospital once, and the district it is in. The call files' DISTRICT is
// the patient's home district from April 2026 on (Quetta, Mardan, ...), so the page groups the calls by the
// hospital's district instead, found by rules from the files themselves, nothing typed in:
//   1. the district written in the hospital's name ("Nishtar Hospital, Multan", "..., DG Khan");
//   2. else the district of the hospitals whose names start with the same three words and name their district
//      (the Samli hospitals: "Syed Muhammad Hussain ... Samli, Murree");
//   3. else the district most of its calls give.
// A district is any DISTRICT value in the files. Its spellings are one district when they are the same letters
// ("Rahimyar Khan", "Rahim Yar Khan") or when single letters stand for the words they start ("D.G Khan", "Dera
// Ghazi Khan"); it is shown with the longest spelling. A hospital's spellings are one hospital when they are the
// same letters once an apostrophe s is left out ("Children's", "Children’s", a broken character) and it is shown
// with the spelling most of its calls use.
class TertiaryHospitalDistricts
{
    // ['hospitals' => [key => ['name', 'district', 'names' => [as written in the files], 'calls', 'how']],
    //  'districts' => [district => [hospital names as written in the files]]], for the call files uploaded now
    // ($version: TertiaryHospitalsDashboard::version()).
    public function map(string $version): array
    {
        return Cache::remember(
            'tertiary-hospitals-hospital-districts-'.$version,
            now()->addMonth(),
            fn () => $this->work()
        );
    }

    // The hospital a name as written in the files belongs to.
    public static function key(string $name): string
    {
        // An apostrophe s, however the apostrophe came out (’, a broken character, â€™), is left out.
        $name = (string) preg_replace("/(?:[^\x20-\x7E]+|')s\b/u", '', $name);

        return (string) preg_replace('/[^a-z0-9]/', '', strtolower($name));
    }

    private function work(): array
    {
        $rows = DB::table(TertiaryHospitalsSummary::DAILY)
            ->selectRaw('hospital_name, district, SUM(calls) AS calls')
            ->groupBy('hospital_name', 'district')
            ->get();

        // The districts: every DISTRICT value in the files, its spellings brought together.
        $spellings = [];
        foreach ($rows as $row) {
            $district = trim($row->district);
            if (self::letters($district) !== '') {
                $spellings[$district] = ($spellings[$district] ?? 0) + (int) $row->calls;
            }
        }
        $districtOf = $this->districtNames($spellings);

        // The hospitals: each one's spellings and its calls in each district.
        $hospitals = [];
        foreach ($rows as $row) {
            $key = self::key($row->hospital_name);
            $hospitals[$key] ??= ['spellings' => [], 'byDistrict' => [], 'calls' => 0];
            $h = &$hospitals[$key];
            $h['spellings'][$row->hospital_name] = ($h['spellings'][$row->hospital_name] ?? 0) + (int) $row->calls;
            $h['calls'] += (int) $row->calls;
            $district = $districtOf[trim($row->district)] ?? null;
            if ($district !== null) {
                $h['byDistrict'][$district] = ($h['byDistrict'][$district] ?? 0) + (int) $row->calls;
            }
            unset($h);
        }

        // The spellings of each district, as words, longest first so "Dera Ghazi Khan" is tried before "Khan".
        $districtWords = [];
        foreach ($districtOf as $spelling => $district) {
            $districtWords[] = [self::words($spelling), $district];
        }
        usort($districtWords, fn ($a, $b) => count($b[0]) <=> count($a[0]));

        $result = [];
        foreach ($hospitals as $key => $h) {
            arsort($h['spellings']);
            $name = array_key_first($h['spellings']);
            $result[$key] = [
                'name' => $name === '' ? 'Hospital not given' : $name,
                'names' => array_map('strval', array_keys($h['spellings'])),
                'calls' => $h['calls'],
                'district' => $this->nameDistrict($name, $districtWords),
                'how' => 'name',
                'byDistrict' => $h['byDistrict'],
            ];
        }

        // 2. Hospitals whose names start the same way as hospitals that name their district.
        $starts = [];
        foreach ($result as $key => $h) {
            if ($h['district'] !== null && ($start = self::start($h['name'])) !== null) {
                $starts[$start][$h['district']] = true;
            }
        }
        foreach ($result as $key => &$h) {
            if ($h['district'] === null && ($start = self::start($h['name'])) !== null && count($starts[$start] ?? []) === 1) {
                $h['district'] = array_key_first($starts[$start]);
                $h['how'] = 'same name';
            }
        }
        unset($h);

        // 3. The district most of its calls give.
        foreach ($result as $key => &$h) {
            if ($h['district'] === null) {
                arsort($h['byDistrict']);
                $h['district'] = array_key_first($h['byDistrict']) ?? TertiaryHospitalsDashboard::NO_DISTRICT;
                $h['how'] = $h['byDistrict'] === [] ? 'none' : 'calls';
            }
            unset($h['byDistrict']);
        }
        unset($h);

        uasort($result, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        $districts = [];
        foreach ($result as $h) {
            foreach ($h['names'] as $name) {
                $districts[$h['district']][] = $name;
            }
        }
        ksort($districts);

        return ['hospitals' => $result, 'districts' => $districts];
    }

    // Each spelling => the district's name. The spellings that are the same district are joined, and the
    // district takes the spelling with the most letters, then the most words, then the most calls.
    private function districtNames(array $spellings): array
    {
        $names = array_map('strval', array_keys($spellings));
        $parent = array_combine($names, $names);
        $find = function (string $name) use (&$parent, &$find) {
            return $parent[$name] === $name ? $name : ($parent[$name] = $find($parent[$name]));
        };

        foreach ($names as $i => $a) {
            foreach (array_slice($names, $i + 1) as $b) {
                if (self::letters($a) === self::letters($b) || self::sameWords(self::words($a), self::words($b))) {
                    $parent[$find($b)] = $find($a);
                }
            }
        }

        $groups = [];
        foreach ($names as $name) {
            $groups[$find($name)][] = $name;
        }

        $of = [];
        foreach ($groups as $group) {
            usort($group, fn ($a, $b) => strlen(self::letters($b)) <=> strlen(self::letters($a))
                ?: count(self::words($b)) <=> count(self::words($a))
                ?: $spellings[$b] <=> $spellings[$a]
                ?: strcmp($a, $b));
            foreach ($group as $name) {
                $of[$name] = $group[0];
            }
        }

        return $of;
    }

    // 1. The district named in the hospital's name: the last one when there are several (the town comes last,
    // as in "Nishtar Institute of Dentistry, Multan").
    private function nameDistrict(string $name, array $districtWords): ?string
    {
        $words = self::words($name);
        $found = null;
        $at = -1;

        foreach ($districtWords as [$spelling, $district]) {
            $n = count($spelling);
            for ($i = count($words) - $n; $i >= 0; $i--) {
                if (self::sameWords(array_slice($words, $i, $n), $spelling)) {
                    if ($i > $at) {
                        $at = $i;
                        $found = $district;
                    }
                    break;
                }
            }
        }

        return $found;
    }

    // Two names as words: the same words, where a single letter may stand for a word it starts (D.G = Dera
    // Ghazi), and at least one word written out in both.
    private static function sameWords(array $a, array $b): bool
    {
        if (count($a) !== count($b) || $a === []) {
            return false;
        }

        $whole = false;
        foreach ($a as $i => $x) {
            $y = $b[$i];
            if ($x === $y) {
                $whole = $whole || strlen($x) > 1;
            } elseif (! ((strlen($x) === 1 && str_starts_with($y, $x)) || (strlen($y) === 1 && str_starts_with($x, $y)))) {
                return false;
            }
        }

        return $whole;
    }

    // A name's words in small letters, leaving out notes in brackets. A short word in capitals (DG, RY) is the
    // letters of the words it stands for.
    private static function words(string $name): array
    {
        $name = (string) preg_replace('/\([^)]*\)/', ' ', $name);
        $words = [];
        foreach (preg_split('/[^A-Za-z]+/', $name, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (strlen($word) <= 3 && strtoupper($word) === $word && strlen($word) > 1) {
                array_push($words, ...str_split(strtolower($word)));
            } else {
                $words[] = strtolower($word);
            }
        }

        return $words;
    }

    // The first three words of a hospital's name, written out.
    private static function start(string $name): ?string
    {
        $words = preg_split('/[^A-Za-z]+/', strtolower((string) preg_replace('/\([^)]*\)/', ' ', $name)), -1, PREG_SPLIT_NO_EMPTY);

        return count($words) > 3 ? implode(' ', array_slice($words, 0, 3)) : null;
    }

    private static function letters(string $name): string
    {
        return (string) preg_replace('/[^a-z]/', '', strtolower($name));
    }
}
