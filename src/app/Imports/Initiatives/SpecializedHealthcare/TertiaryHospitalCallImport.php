<?php

namespace App\Imports\Initiatives\SpecializedHealthcare;

use App\Dashboards\Initiatives\SpecializedHealthcare\TertiaryHospitalsSummary;
use App\Imports\CallCenter\RowImport;
use App\Imports\CallCenter\UploadProgress;
use App\Models\InitiativeFile;
use App\Models\Initiatives\SpecializedHealthcare\TertiaryHospitalCall;
use DateTimeInterface;

// Tertiary Hospitals Patient Feedback: our calls file, the call center's feedback calls to hospital patients.
// Every row is added to the rows of the earlier files and kept as typed. DATE is the patient's visit to the
// hospital: a cell Excel holds as a date is saved as dd-mm-yyyy (the user's format), anything else as written.
class TertiaryHospitalCallImport extends RowImport
{
    // The file's rows are saved, then counted into the page's summary tables in the same transaction, so a file
    // is either saved with its totals or not at all.
    public function import(string $path, string $extension, InitiativeFile $file, UploadProgress $progress): array
    {
        $result = parent::import($path, $extension, $file, $progress);
        app(TertiaryHospitalsSummary::class)->addFile($file->id);

        return $result;
    }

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

    // The DATE cell: one Excel holds as a date as dd-mm-yyyy, e.g. 13-02-2026 (the format the user asked for, so
    // the time of day is left out), anything else exactly as in the file.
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
            $value instanceof DateTimeInterface => $value->format('d-m-Y'),
            is_float($value) && floor($value) === $value => sprintf('%.0f', $value),
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            default => (string) $value,
        };

        if ($text !== null && mb_strlen($text) > $column['max']) {
            return [null, 'Longer than '.number_format($column['max']).' characters.'];
        }

        return [$text, null];
    }

    // What the Call Status means, and the visit's day for the date filter.
    protected function extra(array $row): array
    {
        return [
            'call_result' => TertiaryHospitalCall::result($row['call_status']),
            'visit_on' => TertiaryHospitalCall::visitDay($row['visit_date']),
        ];
    }
}
