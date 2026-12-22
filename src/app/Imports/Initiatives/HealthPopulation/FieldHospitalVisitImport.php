<?php

namespace App\Imports\Initiatives\HealthPopulation;

use App\Imports\Initiatives\SchoolEducation\PsrpVisitImport;
use App\Models\Initiatives\HealthPopulation\FieldHospitalVisit;

// Our visit file for the field hospitals (sheet Visits). Reading, checking and saving work as for the other visit
// files: every row is checked first, and one bad row means nothing is saved. Every column of the file is kept,
// answers as written; "Null" is saved as a blank. A visit is matched on the form's Timestamp (to the second), so a
// re-uploaded visit updates its row, even when its date was corrected.
class FieldHospitalVisitImport extends PsrpVisitImport
{
    // The longest free text kept, well above the 32,767 characters an Excel cell can hold.
    private const LONG_TEXT = 65535;

    // Each column's label is the visit file's own heading, and also its heading in the records table's CSV download,
    // so that file can be uploaded again. Medicines, equipment and cleanliness are one column per item, headed
    // "Medicine: …", "Equipment: …" and "Cleanliness: …"; the page reads the item names from these labels.
    private const COLUMNS = [
        'form_timestamp' => ['label' => 'Timestamp', 'type' => 'datetime', 'required' => true, 'headings' => []],
        'visited_at' => ['label' => 'Visit Date', 'type' => 'date', 'required' => true, 'headings' => []],
        'email_address' => ['label' => 'Email Address', 'type' => 'text', 'max' => 255, 'headings' => []],
        'district_agent' => ['label' => 'District Agent', 'type' => 'text', 'max' => 100, 'headings' => []],
        'district' => ['label' => 'District', 'type' => 'text', 'max' => 100, 'required' => true, 'headings' => []],
        'uc_and_location' => ['label' => 'UC and Location', 'type' => 'text', 'max' => 255, 'headings' => []],
        'vehicle_number' => ['label' => 'Vehicle Number', 'type' => 'text', 'max' => 100, 'headings' => []],
        'visit_time' => ['label' => 'Visit Time', 'type' => 'text', 'max' => 50, 'headings' => []],
        'hospital_type' => ['label' => 'Type of Field Hospital', 'type' => 'text', 'max' => 50, 'headings' => []],
        'operating_on_schedule' => ['label' => 'Operating on Schedule', 'type' => 'text', 'max' => 50, 'headings' => []],
        'at_designated_location' => ['label' => 'At Designated Location', 'type' => 'text', 'max' => 100, 'headings' => []],
        'optimal_location_awareness' => ['label' => 'Optimal Location & Awareness', 'type' => 'text', 'max' => 100, 'headings' => []],
        'staff_on_duty' => ['label' => 'Staff on Duty', 'type' => 'text', 'max' => 50, 'headings' => []],
        'absent_staff' => ['label' => 'Absent Staff', 'type' => 'text', 'max' => 100, 'headings' => []],
        'absent_staff_names' => ['label' => 'Names & Designations of Absent Staff', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'med_acetylsalicylic_acid_ec_75mg_tablet' => ['label' => 'Medicine: Acetylsalicylic acid EC 75mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_albendazole_u_s_p_200mg_suspension_5ml' => ['label' => 'Medicine: Albendazole U.S.P 200MG Suspension 5ML', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_aluminum_magnesium_simethicone_suspension' => ['label' => 'Medicine: Aluminum Hydroxide + Magnesium Trisilicate/Hydroxide + Simethicone Suspension', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_amlodipine_5mg_tablet' => ['label' => 'Medicine: Amlodipine 5mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_ammonium_chloride_diphenhydramine_suspension' => ['label' => 'Medicine: Ammonium Chloride + Diphenhydramine + others Suspension', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_amoxicillin_trihydrate_500mg_capsule' => ['label' => 'Medicine: Amoxicillin (trihydrate) 500mg Capsule', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_amoxicillin_trihydrate_250mg_5ml_suspension' => ['label' => 'Medicine: Amoxicillin (trihydrate) 250mg/5ml Suspension', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_artemether_lumefantrine_15_90mg_suspension' => ['label' => 'Medicine: Artemether + Lumefantrine 15+90mg Suspension', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_atenolol_50mg_tablet' => ['label' => 'Medicine: Atenolol 50mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_auto_disposable_syringe_5cc_pack' => ['label' => 'Medicine: Auto Disposable Syringe 5cc Pack', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_captopril_25mg_tablet' => ['label' => 'Medicine: Captopril 25mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_cefixime_400mg_capsule' => ['label' => 'Medicine: Cefixime 400mg Capsule', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_cefixime_200mg_5ml_suspension' => ['label' => 'Medicine: Cefixime 200mg/5ml Suspension', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_ceftriaxone_sodium_1g_injection' => ['label' => 'Medicine: Ceftriaxone (Sodium) 1G Injection', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_cetirizine_10mg_tablet' => ['label' => 'Medicine: Cetirizine 10mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_chlorpheniramine_maleate_4mg_tablet' => ['label' => 'Medicine: Chlorpheniramine Maleate 4mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_ciprofloxacin_hcl_500mg_tablet' => ['label' => 'Medicine: Ciprofloxacin HCl 500mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_clotrimazole_10pctw_v_vaginal_cream' => ['label' => 'Medicine: Clotrimazole 10%w/v Vaginal Cream', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_co_trimoxazole_80_400mg_suspension' => ['label' => 'Medicine: Co-trimoxazole (80/400mg) Suspension', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_co_trimoxazole_160_800mg_tablet' => ['label' => 'Medicine: Co-trimoxazole (160/800mg) Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_dexamethasone_4mg_ml_injection' => ['label' => 'Medicine: Dexamethasone 4mg/ml Injection', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_dextromethorphan_diphenhydramine_syrup' => ['label' => 'Medicine: Dextromethorphan + Diphenhydramine + others Syrup', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_diclofenac_sodium_75mg_injection' => ['label' => 'Medicine: Diclofenac (Sodium) 75mg Injection', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_diclofenac_sodium_50mg_tablet' => ['label' => 'Medicine: Diclofenac (Sodium) 50mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_dimenhydrinate_12_5mg_4ml_syrup' => ['label' => 'Medicine: Dimenhydrinate 12.5mg/4ml Syrup', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_drotaverine_40mg_tablet' => ['label' => 'Medicine: Drotaverine 40mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_ferrous_salt_folic_acid_tablet' => ['label' => 'Medicine: Ferrous salt + Folic Acid Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_folic_acid_5mg_tablet' => ['label' => 'Medicine: Folic Acid 5mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_hydrocortisone_sodium_succinate_250mg_injection' => ['label' => 'Medicine: Hydrocortisone (Sodium succinate) 250mg Injection', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_ibuprofen_100mg_5ml_suspension' => ['label' => 'Medicine: Ibuprofen 100mg/5ml Suspension', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_iv_canula_drap_approved_22g_pack' => ['label' => 'Medicine: IV Canula (DRAP approved) 22G Pack', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_iv_canula_drap_approved_24g_pack' => ['label' => 'Medicine: IV Canula (DRAP approved) 24G Pack', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_metformin_hydrochloride_500mg_tablet' => ['label' => 'Medicine: Metformin (hydrochloride) 500mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_metoclopramide_hydrochloride_10mg_tablet' => ['label' => 'Medicine: Metoclopramide (hydrochloride) 10mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_metronidazole_500mg_100ml_infusion' => ['label' => 'Medicine: Metronidazole 500mg/100ml Infusion', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_metronidazole_benzoate_200mg_5ml_syrup' => ['label' => 'Medicine: Metronidazole (benzoate) 200mg/5ml Syrup', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_metronidazole_400mg_tablet' => ['label' => 'Medicine: Metronidazole 400mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_montelukast_10mg_tablet' => ['label' => 'Medicine: Montelukast 10mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_omeprazole_20mg_capsule' => ['label' => 'Medicine: Omeprazole 20mg Capsule', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_paracetamol_120mg_5ml_syrup' => ['label' => 'Medicine: Paracetamol 120mg/5ml Syrup', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_paracetamol_500mg_tablet' => ['label' => 'Medicine: Paracetamol 500mg Tablet', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_permethrin_5pct_lotion' => ['label' => 'Medicine: Permethrin 5% Lotion', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_polymyxin_bacitracin_eye_ointment' => ['label' => 'Medicine: Polymyxin B (Sulphate) + Bacitracin Zinc Eye Ointment', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_polymyxin_bacitracin_skin_ointment' => ['label' => 'Medicine: Polymyxin B (Sulphate) + Bacitracin Zinc Skin Ointment', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_salbutamol_sulfate_2mg_5ml_syrup' => ['label' => 'Medicine: Salbutamol (Sulfate) 2mg/5ml Syrup', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_tobramycin_dexamethasone_0_3pct_eye_drop' => ['label' => 'Medicine: Tobramycin + Dexamethasone 0.3% Eye Drop', 'type' => 'text', 'max' => 50, 'headings' => []],
        'med_zinc_sulphate_20mg_5ml_syrup' => ['label' => 'Medicine: Zinc Sulphate 20mg/5ml Syrup', 'type' => 'text', 'max' => 50, 'headings' => []],
        'eq_blood_pressure_apparatus' => ['label' => 'Equipment: Blood Pressure Apparatus', 'type' => 'text', 'max' => 50, 'headings' => []],
        'eq_ultrasound_machine' => ['label' => 'Equipment: Ultrasound Machine', 'type' => 'text', 'max' => 50, 'headings' => []],
        'eq_ecg_machine' => ['label' => 'Equipment: ECG Machine', 'type' => 'text', 'max' => 50, 'headings' => []],
        'eq_x_ray_machine' => ['label' => 'Equipment: X-Ray Machine', 'type' => 'text', 'max' => 50, 'headings' => []],
        'eq_semi_automatic_chemistry_analyzer' => ['label' => 'Equipment: Semi-Automatic Chemistry Analyzer', 'type' => 'text', 'max' => 50, 'headings' => []],
        'eq_electrolyte_analyzer' => ['label' => 'Equipment: Electrolyte Analyzer', 'type' => 'text', 'max' => 50, 'headings' => []],
        'eq_autoclave' => ['label' => 'Equipment: Autoclave', 'type' => 'text', 'max' => 50, 'headings' => []],
        'essential_medicines_equipment_available' => ['label' => 'Essential Medicines & Equipment Available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'lab_tests_available' => ['label' => '11 Lab Tests Available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'unavailable_tests' => ['label' => 'Unavailable Tests', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'tablets_for_emr' => ['label' => 'Tablets for EMR', 'type' => 'text', 'max' => 50, 'headings' => []],
        'data_in_emr' => ['label' => 'Data in EMR', 'type' => 'text', 'max' => 50, 'headings' => []],
        'clean_washrooms' => ['label' => 'Cleanliness: Washrooms', 'type' => 'text', 'max' => 50, 'headings' => []],
        'clean_mo_wmo_rooms' => ['label' => 'Cleanliness: MO/WMO Rooms', 'type' => 'text', 'max' => 50, 'headings' => []],
        'clean_x_ray_room' => ['label' => 'Cleanliness: X-Ray Room', 'type' => 'text', 'max' => 50, 'headings' => []],
        'clean_medicine_dispensation_station' => ['label' => 'Cleanliness: Medicine Dispensation Station', 'type' => 'text', 'max' => 50, 'headings' => []],
        'patient_satisfaction' => ['label' => 'Patient Satisfaction', 'type' => 'text', 'max' => 50, 'headings' => []],
        'patient_reported_issues' => ['label' => 'Reported Issues by Patients', 'type' => 'text', 'max' => 500, 'headings' => []],
        'patients_asked' => ['label' => 'Patients Asked for Feedback', 'type' => 'integer', 'headings' => []],
        'patients_satisfied' => ['label' => 'Satisfied Patients', 'type' => 'integer', 'headings' => []],
        'satisfied_patients_contacts' => ['label' => 'Satisfied Patients Name & Contact', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'unsatisfied_patients_contacts' => ['label' => 'Unsatisfied Patients Name & Contact', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'fake_emr_entries' => ['label' => 'Fake Entries on EMR', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'additional_remarks' => ['label' => 'Additional Remarks', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'overall_rating' => ['label' => 'Overall Rating', 'type' => 'text', 'max' => 50, 'headings' => []],
        'image_links' => ['label' => 'Images', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'emr_record_images' => ['label' => 'EMR Record Images', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'negative_media_files' => ['label' => 'Negative Audio/Video Files', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'positive_media_files' => ['label' => 'Positive Audio/Video Files', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
    ];

    protected function columns(): array
    {
        return self::COLUMNS;
    }

    protected function model(): string
    {
        return FieldHospitalVisit::class;
    }

    protected function keyColumns(): array
    {
        return ['form_timestamp'];
    }

    protected function repeatedKeyMessage(int $row): string
    {
        return "Same Timestamp as row {$row}. Each visit form has its own Timestamp; keep only one of these rows.";
    }

    protected function headingsNotFoundMessage(): string
    {
        return 'The column headings could not be found. The file needs the Timestamp, Visit Date and District columns.';
    }

    // The visit date and district are not part of the key, but every visit needs them, so their columns must be there.
    protected function findHeader(array $rows): ?array
    {
        $header = parent::findHeader($rows);

        return $header !== null && in_array('visited_at', $header['columns'], true) && in_array('district', $header['columns'], true) ? $header : null;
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

    // The labels, by column: the records table's columns and CSV headings.
    public static function labels(): array
    {
        return array_map(fn ($column) => $column['label'], self::COLUMNS);
    }

    // The item columns of a kind ("Medicine", "Equipment", "Cleanliness"): [column => item name].
    public static function items(string $kind): array
    {
        $items = [];

        foreach (self::COLUMNS as $column => $definition) {
            if (str_starts_with($definition['label'], $kind.': ')) {
                $items[$column] = substr($definition['label'], strlen($kind) + 2);
            }
        }

        return $items;
    }
}
