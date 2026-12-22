<?php

namespace App\Dashboards\Initiatives\HealthPopulation;

use App\Imports\Initiatives\SchoolEducation\PsrpPhase1Districts;

// Punjab's districts and where each district's headquarters is, for the field hospitals' map. A field hospital moves
// from place to place within its district, so its pin sits at the district headquarters, as in the design. The
// design's own points are used for its 31 districts; the others are the district headquarters towns.
class FieldHospitalDistricts
{
    private const HEADQUARTERS = [
        'Attock' => [33.766, 72.36],
        'Bahawalnagar' => [29.998, 73.254],
        'Bahawalpur' => [29.395, 71.683],
        'Bhakkar' => [31.627, 71.065],
        'Chakwal' => [32.933, 72.858],
        'Chiniot' => [31.72, 72.979],
        'Dera Ghazi Khan' => [30.046, 70.64],
        'Faisalabad' => [31.418, 73.079],
        'Gujranwala' => [32.161, 74.188],
        'Gujrat' => [32.574, 74.079],
        'Hafizabad' => [32.071, 73.688],
        'Jhang' => [31.27, 72.318],
        'Jhelum' => [32.94, 73.727],
        'Kasur' => [31.116, 74.447],
        'Khanewal' => [30.301, 71.932],
        'Khushab' => [32.296, 72.352],
        'Kot Addu' => [30.469, 70.967],
        'Lahore' => [31.549, 74.343],
        'Layyah' => [30.964, 70.939],
        'Lodhran' => [29.54, 71.633],
        'Mandi Bahauddin' => [32.586, 73.491],
        'Mianwali' => [32.585, 71.543],
        'Multan' => [30.196, 71.475],
        'Murree' => [33.907, 73.394],
        'Muzaffargarh' => [30.072, 71.193],
        'Nankana Sahib' => [31.45, 73.707],
        'Narowal' => [32.102, 74.873],
        'Okara' => [30.81, 73.446],
        'Pakpattan' => [30.344, 73.387],
        'Rahim Yar Khan' => [28.42, 70.296],
        'Rajanpur' => [29.104, 70.33],
        'Rawalpindi' => [33.6, 73.048],
        'Sahiwal' => [30.664, 73.106],
        'Sargodha' => [32.083, 72.671],
        'Sheikhupura' => [31.713, 73.985],
        'Sialkot' => [32.492, 74.531],
        'Talagang' => [32.928, 72.416],
        'Taunsa' => [30.704, 70.65],
        'Toba Tek Singh' => [30.974, 72.483],
        'Vehari' => [30.045, 72.352],
        'Wazirabad' => [32.443, 74.12],
    ];

    // How many districts Punjab has.
    public static function count(): int
    {
        return count(self::HEADQUARTERS);
    }

    // [latitude, longitude] of a district's headquarters, as the visit file writes the district ("D.G. Khan" is
    // Dera Ghazi Khan), or null for a name not on the list: such a hospital still counts everywhere, without a pin.
    public static function headquarters(string $district): ?array
    {
        $name = PsrpPhase1Districts::normalize(trim($district));

        foreach (self::HEADQUARTERS as $known => $point) {
            if (strcasecmp($known, (string) $name) === 0) {
                return $point;
            }
        }

        return null;
    }
}
