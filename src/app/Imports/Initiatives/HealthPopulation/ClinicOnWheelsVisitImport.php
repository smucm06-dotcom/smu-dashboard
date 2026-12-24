<?php

namespace App\Imports\Initiatives\HealthPopulation;

use App\Imports\Initiatives\SchoolEducation\PsrpVisitImport;
use App\Imports\LargeSpreadsheetReader;
use App\Models\Initiatives\HealthPopulation\ClinicOnWheelsVisit;

// Our visit file for the Clinics on Wheels (sheet Visits). Reading, checking and saving work as for the other visit
// files: every row is checked first, and one bad row means nothing is saved. Every column of the file is kept,
// answers as written; "Null" is saved as a blank. A visit is matched on the form's Timestamp (to the second)
// and its district, as two districts' teams can send a form in the same second; a re-uploaded visit updates its row.
class ClinicOnWheelsVisitImport extends PsrpVisitImport
{
    // The longest free text kept, well above the 32,767 characters an Excel cell can hold.
    private const LONG_TEXT = 65535;

    // Every column of the visit file, in its order. The label is the file's own heading, and the page takes its
    // table, details and download headings from here too, so a downloaded file can be uploaded again. The medicines
    // (med_), test strips (strip_) and equipment (eq_) are one column per item; items() gives their names.
    private const COLUMNS = [
        'form_timestamp' => ['label' => 'Timestamp', 'type' => 'datetime', 'required' => true, 'headings' => []],
        'visited_at' => ['label' => 'Visit Date', 'type' => 'date', 'required' => true, 'headings' => []],
        'district_agent' => ['label' => 'District Agent', 'type' => 'text', 'max' => 100, 'headings' => []],
        'district' => ['label' => 'District', 'type' => 'text', 'max' => 100, 'required' => true, 'headings' => []],
        'cow_location' => ['label' => 'COW Location', 'type' => 'text', 'max' => 255, 'headings' => []],
        'vehicle_number' => ['label' => 'COW Vehicle Number', 'type' => 'text', 'max' => 150, 'headings' => []],
        'operating_on_schedule' => ['label' => 'Operating as per Schedule', 'type' => 'text', 'max' => 50, 'headings' => []],
        'location_on_schedule' => ['label' => 'Location as per Schedule', 'type' => 'text', 'max' => 100, 'headings' => []],
        'residents_aware' => ['label' => 'Residents Aware of the Facility', 'type' => 'text', 'max' => 150, 'headings' => []],
        'all_staff_on_duty' => ['label' => 'All Staff on Duty', 'type' => 'text', 'max' => 50, 'headings' => []],
        'absent_staff' => ['label' => 'Absent Staff', 'type' => 'text', 'max' => 255, 'headings' => []],
        'absent_staff_names' => ['label' => 'Absent Staff Names and Designations', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'strip_blood_sugar' => ['label' => 'Medicine: Blood Sugar Strips', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_amoxicillin_500mg_capsule' => ['label' => 'Medicine: Amoxicillin 500mg Capsule', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_omeprazole_20mg_capsule' => ['label' => 'Medicine: Omeprazole 20mg Capsule', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_ciprofloxacin_hcl_500mg_tablet' => ['label' => 'Medicine: Ciprofloxacin HCl 500mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_coc_pills_28_tablet_cycle' => ['label' => 'Medicine: COC Pills (28-tablet cycle)', 'type' => 'text', 'max' => 50, 'headings' => []],
        'strip_hb' => ['label' => 'Medicine: HB Strips', 'type' => 'text', 'max' => 50, 'headings' => []],
        'strip_hepatitis_b' => ['label' => 'Medicine: Hepatitis B Strips', 'type' => 'text', 'max' => 50, 'headings' => []],
        'strip_hepatitis_c' => ['label' => 'Medicine: Hepatitis C Strips', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_male_latex_condoms' => ['label' => 'Medicine: Male Latex Condoms', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_ors' => ['label' => 'Medicine: ORS', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_permethrin_lotion_60ml' => ['label' => 'Medicine: Permethrin Lotion 60ml', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_amoxicillin_250mg_5ml_syrup' => ['label' => 'Medicine: Amoxicillin 250mg/5ml Syrup', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_metronidazole_benzoate_200mg_5ml_syrup' => ['label' => 'Medicine: Metronidazole Benzoate 200mg/5ml Syrup', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_paracetamol_120mg_5ml_syrup' => ['label' => 'Medicine: Paracetamol 120mg/5ml Syrup', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_cetirizine_10mg_tablet' => ['label' => 'Medicine: Cetirizine 10mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_dexamethasone_0_5mg_tablet' => ['label' => 'Medicine: Dexamethasone 0.5mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_diclofenac_50mg_tablet' => ['label' => 'Medicine: Diclofenac 50mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_ferrous_salt_folic_acid_tablet' => ['label' => 'Medicine: Ferrous Salt + Folic Acid Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_paracetamol_500mg_tablet' => ['label' => 'Medicine: Paracetamol 500mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_amlodipine_5mg_tablet' => ['label' => 'Medicine: Amlodipine 5mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_atenolol_50mg_tablet' => ['label' => 'Medicine: Atenolol 50mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_dimenhydrinate_50mg_tablet' => ['label' => 'Medicine: Dimenhydrinate 50mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_metformin_500mg_tablet' => ['label' => 'Medicine: Metformin 500mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_metronidazole_400mg_tablet' => ['label' => 'Medicine: Metronidazole 400mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_cetirizine_syrup' => ['label' => 'Medicine: Cetirizine Syrup', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_cefixime_200mg_5ml_syrup' => ['label' => 'Medicine: Cefixime 200mg/5ml Syrup', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_acefylline_125mg_5ml_syrup' => ['label' => 'Medicine: Acefylline 125mg/5ml Syrup', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_ammonium_chloride_aminophylline_suspension_120ml' => ['label' => 'Medicine: Ammonium Chloride + Aminophylline Suspension 120ml', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_polymyxin_b_sulphate_bacitracin_zinc_ointment' => ['label' => 'Medicine: Polymyxin B Sulphate + Bacitracin Zinc Ointment', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_multivitamin_tablet' => ['label' => 'Medicine: Multivitamin Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_chloramphenicol_0_5pct_eye_drops' => ['label' => 'Medicine: Chloramphenicol 0.5% Eye Drops', 'type' => 'text', 'max' => 50, 'headings' => []],
        'eq_blood_pressure_apparatus' => ['label' => 'Equipment: Blood Pressure Apparatus', 'type' => 'text', 'max' => 50, 'headings' => []],
        'eq_stethoscope' => ['label' => 'Equipment: Stethoscope', 'type' => 'text', 'max' => 50, 'headings' => []],
        'eq_weighing_machine' => ['label' => 'Equipment: Weighing Machine', 'type' => 'text', 'max' => 50, 'headings' => []],
        'eq_hemoglobin_meter' => ['label' => 'Equipment: Hemoglobin Meter', 'type' => 'text', 'max' => 50, 'headings' => []],
        'tablets_for_emr' => ['label' => 'Tablets Available for EMR', 'type' => 'text', 'max' => 50, 'headings' => []],
        'data_in_emr' => ['label' => 'All Service Data Recorded in EMR', 'type' => 'text', 'max' => 50, 'headings' => []],
        'patient_reported_issues' => ['label' => 'Issues Reported by Patients', 'type' => 'text', 'max' => 500, 'headings' => []],
        'patients_asked' => ['label' => 'Patients Asked for Feedback', 'type' => 'integer', 'headings' => []],
        'patients_satisfied' => ['label' => 'Satisfied Patients', 'type' => 'integer', 'headings' => []],
        'satisfied_patients_contacts' => ['label' => 'Satisfied Patients Names and Contacts', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'unsatisfied_patients_contacts' => ['label' => 'Unsatisfied Patients Names and Contacts', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'wrong_emr_entries' => ['label' => 'Wrong Entries Found in EMR', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'additional_remarks' => ['label' => 'Additional Remarks', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'overall_rating' => ['label' => 'Overall Rating', 'type' => 'text', 'max' => 50, 'headings' => []],
        'image_links' => ['label' => 'Visit Pictures (Drive links)', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'staff_biometric_images' => ['label' => 'Staff Biometric Pictures (Drive links)', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'emr_record_images' => ['label' => 'EMR Record Pictures (Drive links)', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'negative_media_files' => ['label' => 'Negative Feedback Audio/Video (Drive links)', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'positive_media_files' => ['label' => 'Positive Feedback Audio/Video (Drive links)', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'respondent_email' => ['label' => 'Respondent Email', 'type' => 'text', 'max' => 255, 'headings' => []],
    ];

    public function __construct(LargeSpreadsheetReader $reader)
    {
        parent::__construct($reader);
    }

    protected function columns(): array
    {
        return self::COLUMNS;
    }

    protected function model(): string
    {
        return ClinicOnWheelsVisit::class;
    }

    protected function keyColumns(): array
    {
        return ['form_timestamp', 'district'];
    }

    protected function repeatedKeyMessage(int $row): string
    {
        return "Same Timestamp and District as row {$row}. Each visit form has its own Timestamp; keep only one of these rows.";
    }

    protected function headingsNotFoundMessage(): string
    {
        return 'The column headings could not be found. The file needs the Timestamp, Visit Date and District columns.';
    }

    // The visit date is not part of the key, but every visit needs it, so its column must be there.
    protected function findHeader(array $rows): ?array
    {
        $header = parent::findHeader($rows);

        return $header !== null && in_array('visited_at', $header['columns'], true) ? $header : null;
    }

    protected function parse(mixed $value, array $column, ?string $dateOrder): ?string
    {
        // The records table's CSV download puts an apostrophe before text starting with = + - or @, so
        // spreadsheets don't run it as a formula. Uploading that file again gives the text back as it was.
        if ($column['type'] === 'text' && is_string($value) && preg_match('/^\'[=+\-@]/', $value) === 1) {
            $value = substr($value, 1);
        }

        return parent::parse(is_string($value) ? trim($value) : $value, $column, $dateOrder);
    }

    // The file's headings: [column => heading].
    public static function labels(): array
    {
        return array_map(fn ($column) => $column['label'], self::COLUMNS);
    }

    // The item columns of a kind ("med", "strip", "eq"): [column => item name].
    public static function items(string $kind): array
    {
        $items = array_filter(self::labels(), fn ($column) => str_starts_with($column, $kind.'_'), ARRAY_FILTER_USE_KEY);

        return array_map(fn ($label) => explode(': ', $label, 2)[1], $items);
    }
}
