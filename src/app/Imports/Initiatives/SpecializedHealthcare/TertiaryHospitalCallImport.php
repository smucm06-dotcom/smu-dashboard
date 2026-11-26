<?php

namespace App\Imports\Initiatives\SpecializedHealthcare;

use App\Imports\CallCenter\RowImport;
use App\Models\Initiatives\SpecializedHealthcare\TertiaryHospitalCall;
use DateTimeInterface;

// Tertiary Hospitals Patient Feedback: our calls file, the call center's feedback calls to hospital patients.
// Every row is added to the rows of the earlier files and kept as typed. DATE is the patient's visit to the
// hospital, kept as written in the file.
class TertiaryHospitalCallImport extends RowImport
{
    protected function table(): string
    {
        return (new TertiaryHospitalCall)->getTable();
    }

    protected function keyColumn(): string
    {
        return 'sr_no';
    }

    protected function columns(): array
    {
        return [
            'sr_no' => ['headings' => ['SR. NO', 'Sr No', 'Sr #', 'S. No', 'Serial No'], 'type' => 'int', 'required' => true],
            'name' => ['headings' => ['NAME', 'Patient Name', 'Name of Patient'], 'type' => 'text', 'required' => true],
            'phone' => ['headings' => ['PHONE', 'Phone No', 'Phone Number', 'Contact No'], 'type' => 'text', 'max' => 50, 'required' => true],
            'district' => ['headings' => ['DISTRICT'], 'type' => 'text', 'max' => 100],
            'mrn' => ['headings' => ['MRN', 'MR No', 'MR Number'], 'type' => 'text', 'max' => 50],
            'visit_date' => ['headings' => ['DATE', 'Visit Date'], 'type' => 'when', 'max' => 100, 'required' => true],
            'hospital_name' => ['headings' => ['HOSPITAL NAME', 'Hospital'], 'type' => 'text', 'required' => true],
            'tehsil' => ['headings' => ['TEHSIL'], 'type' => 'text', 'max' => 100],
            'clinic' => ['headings' => ['CLINIC'], 'type' => 'text'],
            'section' => ['headings' => ['SECTION'], 'type' => 'text'],
            'department' => ['headings' => ['DEPARTMENT'], 'type' => 'text'],
            'call_status' => ['headings' => ['CALL STATUS'], 'type' => 'text', 'max' => 100, 'required' => true],
            'doctor_behavior_good' => ['headings' => ["DOCTOR'S BEHAVIOR GOOD?", "Doctor's Behaviour Good?"], 'type' => 'text', 'max' => 100],
            'free_medicines_received' => ['headings' => ['FREE MEDICINES RECEIVED?'], 'type' => 'text', 'max' => 100],
            'satisfied_with_service' => ['headings' => ["SATISFIED WITH HOSPITAL'S SERVICE?"], 'type' => 'text', 'max' => 100],
            'remarks' => ['headings' => ['REMARKS'], 'type' => 'text'],
        ];
    }

    // The DATE cell as written: a cell Excel holds as a date as 2025-01-24 10:59:25 (or 2025-06-02 with no time),
    // anything else exactly as in the file. It is not read as a date.
    protected function clean(mixed $value, array $column): array
    {
        if ($column['type'] !== 'when') {
            return parent::clean($value, $column);
        }

        if (is_string($value) && in_array(strtolower(trim($value)), self::BLANKS, true)) {
            return [null, null];
        }

        $text = match (true) {
            $value === null => null,
            $value instanceof DateTimeInterface => $value->format($value->format('H:i:s') === '00:00:00' ? 'Y-m-d' : 'Y-m-d H:i:s'),
            is_float($value) && floor($value) === $value => sprintf('%.0f', $value),
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            default => (string) $value,
        };

        if ($text !== null && mb_strlen($text) > $column['max']) {
            return [null, 'Longer than '.number_format($column['max']).' characters.'];
        }

        return [$text, null];
    }

    // What the Call Status means.
    protected function extra(array $row): array
    {
        return ['call_result' => TertiaryHospitalCall::result($row['call_status'])];
    }
}
