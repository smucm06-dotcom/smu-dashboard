<?php

namespace App\Http\Controllers\Initiatives\HealthPopulation;

use App\Dashboards\Initiatives\HealthPopulation\FieldHospitalsDashboard;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Initiatives\SchoolEducation\Concerns\ManagesPsrpVisits;
use App\Imports\Initiatives\HealthPopulation\FieldHospitalVisitImport;
use App\Models\Initiative;
use App\Models\Initiatives\HealthPopulation\FieldHospitalVisit;
use App\Support\InitiativeCards\HasCardFigures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

// Field Hospitals (Health & Population): the findings design, with the uploads and the records table at the end of
// the page, as on the other initiative pages.
class FieldHospitalsController extends Controller implements HasCardFigures
{
    // Upload, filters and CSV download work the same as on the other initiative pages.
    use ManagesPsrpVisits;

    private const TABLE = 'hep_field_hospitals';

    // Kept in the database but never shown on the page, in a visit's details or in any download: contact details,
    // staff names, the agent's email, remarks and the extra media links, as the visit file marks them unused.
    public const HIDDEN = [
        'email_address',
        'district_agent',
        'visit_time',
        'absent_staff_names',
        'essential_medicines_equipment_available',
        'unavailable_tests',
        'patient_reported_issues',
        'satisfied_patients_contacts',
        'unsatisfied_patients_contacts',
        'additional_remarks',
        'emr_record_images',
        'negative_media_files',
        'positive_media_files',
    ];

    // Every shown column of our visit file, in its order. The headings are the visit import's labels, so the CSV
    // download can be uploaded again (the hidden columns, not in it, are left as they are).
    private const VISIT_COLUMNS = [
        'form_timestamp' => ['label' => 'Timestamp', 'type' => 'date'],
        'visited_at' => ['label' => 'Visit Date', 'type' => 'date', 'csv_format' => 'Y-m-d'],
        'district' => ['label' => 'District', 'type' => 'text'],
        'uc_and_location' => ['label' => 'UC and Location', 'type' => 'text'],
        'vehicle_number' => ['label' => 'Vehicle Number', 'type' => 'text'],
        'hospital_type' => ['label' => 'Type of Field Hospital', 'type' => 'text'],
        'operating_on_schedule' => ['label' => 'Operating on Schedule', 'type' => 'text'],
        'at_designated_location' => ['label' => 'At Designated Location', 'type' => 'text'],
        'optimal_location_awareness' => ['label' => 'Optimal Location & Awareness', 'type' => 'text'],
        'staff_on_duty' => ['label' => 'Staff on Duty', 'type' => 'text'],
        'absent_staff' => ['label' => 'Absent Staff', 'type' => 'text'],
        'med_acetylsalicylic_acid_ec_75mg_tablet' => ['label' => 'Medicine: Acetylsalicylic acid EC 75mg Tablet', 'type' => 'text'],
        'med_albendazole_u_s_p_200mg_suspension_5ml' => ['label' => 'Medicine: Albendazole U.S.P 200MG Suspension 5ML', 'type' => 'text'],
        'med_aluminum_magnesium_simethicone_suspension' => ['label' => 'Medicine: Aluminum Hydroxide + Magnesium Trisilicate/Hydroxide + Simethicone Suspension', 'type' => 'text'],
        'med_amlodipine_5mg_tablet' => ['label' => 'Medicine: Amlodipine 5mg Tablet', 'type' => 'text'],
        'med_ammonium_chloride_diphenhydramine_suspension' => ['label' => 'Medicine: Ammonium Chloride + Diphenhydramine + others Suspension', 'type' => 'text'],
        'med_amoxicillin_trihydrate_500mg_capsule' => ['label' => 'Medicine: Amoxicillin (trihydrate) 500mg Capsule', 'type' => 'text'],
        'med_amoxicillin_trihydrate_250mg_5ml_suspension' => ['label' => 'Medicine: Amoxicillin (trihydrate) 250mg/5ml Suspension', 'type' => 'text'],
        'med_artemether_lumefantrine_15_90mg_suspension' => ['label' => 'Medicine: Artemether + Lumefantrine 15+90mg Suspension', 'type' => 'text'],
        'med_atenolol_50mg_tablet' => ['label' => 'Medicine: Atenolol 50mg Tablet', 'type' => 'text'],
        'med_auto_disposable_syringe_5cc_pack' => ['label' => 'Medicine: Auto Disposable Syringe 5cc Pack', 'type' => 'text'],
        'med_captopril_25mg_tablet' => ['label' => 'Medicine: Captopril 25mg Tablet', 'type' => 'text'],
        'med_cefixime_400mg_capsule' => ['label' => 'Medicine: Cefixime 400mg Capsule', 'type' => 'text'],
        'med_cefixime_200mg_5ml_suspension' => ['label' => 'Medicine: Cefixime 200mg/5ml Suspension', 'type' => 'text'],
        'med_ceftriaxone_sodium_1g_injection' => ['label' => 'Medicine: Ceftriaxone (Sodium) 1G Injection', 'type' => 'text'],
        'med_cetirizine_10mg_tablet' => ['label' => 'Medicine: Cetirizine 10mg Tablet', 'type' => 'text'],
        'med_chlorpheniramine_maleate_4mg_tablet' => ['label' => 'Medicine: Chlorpheniramine Maleate 4mg Tablet', 'type' => 'text'],
        'med_ciprofloxacin_hcl_500mg_tablet' => ['label' => 'Medicine: Ciprofloxacin HCl 500mg Tablet', 'type' => 'text'],
        'med_clotrimazole_10pctw_v_vaginal_cream' => ['label' => 'Medicine: Clotrimazole 10%w/v Vaginal Cream', 'type' => 'text'],
        'med_co_trimoxazole_80_400mg_suspension' => ['label' => 'Medicine: Co-trimoxazole (80/400mg) Suspension', 'type' => 'text'],
        'med_co_trimoxazole_160_800mg_tablet' => ['label' => 'Medicine: Co-trimoxazole (160/800mg) Tablet', 'type' => 'text'],
        'med_dexamethasone_4mg_ml_injection' => ['label' => 'Medicine: Dexamethasone 4mg/ml Injection', 'type' => 'text'],
        'med_dextromethorphan_diphenhydramine_syrup' => ['label' => 'Medicine: Dextromethorphan + Diphenhydramine + others Syrup', 'type' => 'text'],
        'med_diclofenac_sodium_75mg_injection' => ['label' => 'Medicine: Diclofenac (Sodium) 75mg Injection', 'type' => 'text'],
        'med_diclofenac_sodium_50mg_tablet' => ['label' => 'Medicine: Diclofenac (Sodium) 50mg Tablet', 'type' => 'text'],
        'med_dimenhydrinate_12_5mg_4ml_syrup' => ['label' => 'Medicine: Dimenhydrinate 12.5mg/4ml Syrup', 'type' => 'text'],
        'med_drotaverine_40mg_tablet' => ['label' => 'Medicine: Drotaverine 40mg Tablet', 'type' => 'text'],
        'med_ferrous_salt_folic_acid_tablet' => ['label' => 'Medicine: Ferrous salt + Folic Acid Tablet', 'type' => 'text'],
        'med_folic_acid_5mg_tablet' => ['label' => 'Medicine: Folic Acid 5mg Tablet', 'type' => 'text'],
        'med_hydrocortisone_sodium_succinate_250mg_injection' => ['label' => 'Medicine: Hydrocortisone (Sodium succinate) 250mg Injection', 'type' => 'text'],
        'med_ibuprofen_100mg_5ml_suspension' => ['label' => 'Medicine: Ibuprofen 100mg/5ml Suspension', 'type' => 'text'],
        'med_iv_canula_drap_approved_22g_pack' => ['label' => 'Medicine: IV Canula (DRAP approved) 22G Pack', 'type' => 'text'],
        'med_iv_canula_drap_approved_24g_pack' => ['label' => 'Medicine: IV Canula (DRAP approved) 24G Pack', 'type' => 'text'],
        'med_metformin_hydrochloride_500mg_tablet' => ['label' => 'Medicine: Metformin (hydrochloride) 500mg Tablet', 'type' => 'text'],
        'med_metoclopramide_hydrochloride_10mg_tablet' => ['label' => 'Medicine: Metoclopramide (hydrochloride) 10mg Tablet', 'type' => 'text'],
        'med_metronidazole_500mg_100ml_infusion' => ['label' => 'Medicine: Metronidazole 500mg/100ml Infusion', 'type' => 'text'],
        'med_metronidazole_benzoate_200mg_5ml_syrup' => ['label' => 'Medicine: Metronidazole (benzoate) 200mg/5ml Syrup', 'type' => 'text'],
        'med_metronidazole_400mg_tablet' => ['label' => 'Medicine: Metronidazole 400mg Tablet', 'type' => 'text'],
        'med_montelukast_10mg_tablet' => ['label' => 'Medicine: Montelukast 10mg Tablet', 'type' => 'text'],
        'med_omeprazole_20mg_capsule' => ['label' => 'Medicine: Omeprazole 20mg Capsule', 'type' => 'text'],
        'med_paracetamol_120mg_5ml_syrup' => ['label' => 'Medicine: Paracetamol 120mg/5ml Syrup', 'type' => 'text'],
        'med_paracetamol_500mg_tablet' => ['label' => 'Medicine: Paracetamol 500mg Tablet', 'type' => 'text'],
        'med_permethrin_5pct_lotion' => ['label' => 'Medicine: Permethrin 5% Lotion', 'type' => 'text'],
        'med_polymyxin_bacitracin_eye_ointment' => ['label' => 'Medicine: Polymyxin B (Sulphate) + Bacitracin Zinc Eye Ointment', 'type' => 'text'],
        'med_polymyxin_bacitracin_skin_ointment' => ['label' => 'Medicine: Polymyxin B (Sulphate) + Bacitracin Zinc Skin Ointment', 'type' => 'text'],
        'med_salbutamol_sulfate_2mg_5ml_syrup' => ['label' => 'Medicine: Salbutamol (Sulfate) 2mg/5ml Syrup', 'type' => 'text'],
        'med_tobramycin_dexamethasone_0_3pct_eye_drop' => ['label' => 'Medicine: Tobramycin + Dexamethasone 0.3% Eye Drop', 'type' => 'text'],
        'med_zinc_sulphate_20mg_5ml_syrup' => ['label' => 'Medicine: Zinc Sulphate 20mg/5ml Syrup', 'type' => 'text'],
        'eq_blood_pressure_apparatus' => ['label' => 'Equipment: Blood Pressure Apparatus', 'type' => 'text'],
        'eq_ultrasound_machine' => ['label' => 'Equipment: Ultrasound Machine', 'type' => 'text'],
        'eq_ecg_machine' => ['label' => 'Equipment: ECG Machine', 'type' => 'text'],
        'eq_x_ray_machine' => ['label' => 'Equipment: X-Ray Machine', 'type' => 'text'],
        'eq_semi_automatic_chemistry_analyzer' => ['label' => 'Equipment: Semi-Automatic Chemistry Analyzer', 'type' => 'text'],
        'eq_electrolyte_analyzer' => ['label' => 'Equipment: Electrolyte Analyzer', 'type' => 'text'],
        'eq_autoclave' => ['label' => 'Equipment: Autoclave', 'type' => 'text'],
        'lab_tests_available' => ['label' => '11 Lab Tests Available', 'type' => 'text'],
        'tablets_for_emr' => ['label' => 'Tablets for EMR', 'type' => 'text'],
        'data_in_emr' => ['label' => 'Data in EMR', 'type' => 'text'],
        'clean_washrooms' => ['label' => 'Cleanliness: Washrooms', 'type' => 'text'],
        'clean_mo_wmo_rooms' => ['label' => 'Cleanliness: MO/WMO Rooms', 'type' => 'text'],
        'clean_x_ray_room' => ['label' => 'Cleanliness: X-Ray Room', 'type' => 'text'],
        'clean_medicine_dispensation_station' => ['label' => 'Cleanliness: Medicine Dispensation Station', 'type' => 'text'],
        'patient_satisfaction' => ['label' => 'Patient Satisfaction', 'type' => 'text'],
        'patients_asked' => ['label' => 'Patients Asked for Feedback', 'type' => 'number'],
        'patients_satisfied' => ['label' => 'Satisfied Patients', 'type' => 'number'],
        'fake_emr_entries' => ['label' => 'Fake Entries on EMR', 'type' => 'text'],
        'overall_rating' => ['label' => 'Overall Rating', 'type' => 'text'],
        'image_links' => ['label' => 'Images', 'type' => 'text'],
    ];

    // Everything shown for a visit when its row is opened (the photo links are on the map).
    private const VISIT_DETAILS = [
        'form_timestamp' => 'Timestamp',
        'visited_at' => 'Visit Date',
        'district' => 'District',
        'uc_and_location' => 'UC and Location',
        'vehicle_number' => 'Vehicle Number',
        'hospital_type' => 'Type of Field Hospital',
        'operating_on_schedule' => 'Operating on Schedule',
        'at_designated_location' => 'At Designated Location',
        'optimal_location_awareness' => 'Optimal Location & Awareness',
        'staff_on_duty' => 'Staff on Duty',
        'absent_staff' => 'Absent Staff',
        'med_acetylsalicylic_acid_ec_75mg_tablet' => 'Medicine: Acetylsalicylic acid EC 75mg Tablet',
        'med_albendazole_u_s_p_200mg_suspension_5ml' => 'Medicine: Albendazole U.S.P 200MG Suspension 5ML',
        'med_aluminum_magnesium_simethicone_suspension' => 'Medicine: Aluminum Hydroxide + Magnesium Trisilicate/Hydroxide + Simethicone Suspension',
        'med_amlodipine_5mg_tablet' => 'Medicine: Amlodipine 5mg Tablet',
        'med_ammonium_chloride_diphenhydramine_suspension' => 'Medicine: Ammonium Chloride + Diphenhydramine + others Suspension',
        'med_amoxicillin_trihydrate_500mg_capsule' => 'Medicine: Amoxicillin (trihydrate) 500mg Capsule',
        'med_amoxicillin_trihydrate_250mg_5ml_suspension' => 'Medicine: Amoxicillin (trihydrate) 250mg/5ml Suspension',
        'med_artemether_lumefantrine_15_90mg_suspension' => 'Medicine: Artemether + Lumefantrine 15+90mg Suspension',
        'med_atenolol_50mg_tablet' => 'Medicine: Atenolol 50mg Tablet',
        'med_auto_disposable_syringe_5cc_pack' => 'Medicine: Auto Disposable Syringe 5cc Pack',
        'med_captopril_25mg_tablet' => 'Medicine: Captopril 25mg Tablet',
        'med_cefixime_400mg_capsule' => 'Medicine: Cefixime 400mg Capsule',
        'med_cefixime_200mg_5ml_suspension' => 'Medicine: Cefixime 200mg/5ml Suspension',
        'med_ceftriaxone_sodium_1g_injection' => 'Medicine: Ceftriaxone (Sodium) 1G Injection',
        'med_cetirizine_10mg_tablet' => 'Medicine: Cetirizine 10mg Tablet',
        'med_chlorpheniramine_maleate_4mg_tablet' => 'Medicine: Chlorpheniramine Maleate 4mg Tablet',
        'med_ciprofloxacin_hcl_500mg_tablet' => 'Medicine: Ciprofloxacin HCl 500mg Tablet',
        'med_clotrimazole_10pctw_v_vaginal_cream' => 'Medicine: Clotrimazole 10%w/v Vaginal Cream',
        'med_co_trimoxazole_80_400mg_suspension' => 'Medicine: Co-trimoxazole (80/400mg) Suspension',
        'med_co_trimoxazole_160_800mg_tablet' => 'Medicine: Co-trimoxazole (160/800mg) Tablet',
        'med_dexamethasone_4mg_ml_injection' => 'Medicine: Dexamethasone 4mg/ml Injection',
        'med_dextromethorphan_diphenhydramine_syrup' => 'Medicine: Dextromethorphan + Diphenhydramine + others Syrup',
        'med_diclofenac_sodium_75mg_injection' => 'Medicine: Diclofenac (Sodium) 75mg Injection',
        'med_diclofenac_sodium_50mg_tablet' => 'Medicine: Diclofenac (Sodium) 50mg Tablet',
        'med_dimenhydrinate_12_5mg_4ml_syrup' => 'Medicine: Dimenhydrinate 12.5mg/4ml Syrup',
        'med_drotaverine_40mg_tablet' => 'Medicine: Drotaverine 40mg Tablet',
        'med_ferrous_salt_folic_acid_tablet' => 'Medicine: Ferrous salt + Folic Acid Tablet',
        'med_folic_acid_5mg_tablet' => 'Medicine: Folic Acid 5mg Tablet',
        'med_hydrocortisone_sodium_succinate_250mg_injection' => 'Medicine: Hydrocortisone (Sodium succinate) 250mg Injection',
        'med_ibuprofen_100mg_5ml_suspension' => 'Medicine: Ibuprofen 100mg/5ml Suspension',
        'med_iv_canula_drap_approved_22g_pack' => 'Medicine: IV Canula (DRAP approved) 22G Pack',
        'med_iv_canula_drap_approved_24g_pack' => 'Medicine: IV Canula (DRAP approved) 24G Pack',
        'med_metformin_hydrochloride_500mg_tablet' => 'Medicine: Metformin (hydrochloride) 500mg Tablet',
        'med_metoclopramide_hydrochloride_10mg_tablet' => 'Medicine: Metoclopramide (hydrochloride) 10mg Tablet',
        'med_metronidazole_500mg_100ml_infusion' => 'Medicine: Metronidazole 500mg/100ml Infusion',
        'med_metronidazole_benzoate_200mg_5ml_syrup' => 'Medicine: Metronidazole (benzoate) 200mg/5ml Syrup',
        'med_metronidazole_400mg_tablet' => 'Medicine: Metronidazole 400mg Tablet',
        'med_montelukast_10mg_tablet' => 'Medicine: Montelukast 10mg Tablet',
        'med_omeprazole_20mg_capsule' => 'Medicine: Omeprazole 20mg Capsule',
        'med_paracetamol_120mg_5ml_syrup' => 'Medicine: Paracetamol 120mg/5ml Syrup',
        'med_paracetamol_500mg_tablet' => 'Medicine: Paracetamol 500mg Tablet',
        'med_permethrin_5pct_lotion' => 'Medicine: Permethrin 5% Lotion',
        'med_polymyxin_bacitracin_eye_ointment' => 'Medicine: Polymyxin B (Sulphate) + Bacitracin Zinc Eye Ointment',
        'med_polymyxin_bacitracin_skin_ointment' => 'Medicine: Polymyxin B (Sulphate) + Bacitracin Zinc Skin Ointment',
        'med_salbutamol_sulfate_2mg_5ml_syrup' => 'Medicine: Salbutamol (Sulfate) 2mg/5ml Syrup',
        'med_tobramycin_dexamethasone_0_3pct_eye_drop' => 'Medicine: Tobramycin + Dexamethasone 0.3% Eye Drop',
        'med_zinc_sulphate_20mg_5ml_syrup' => 'Medicine: Zinc Sulphate 20mg/5ml Syrup',
        'eq_blood_pressure_apparatus' => 'Equipment: Blood Pressure Apparatus',
        'eq_ultrasound_machine' => 'Equipment: Ultrasound Machine',
        'eq_ecg_machine' => 'Equipment: ECG Machine',
        'eq_x_ray_machine' => 'Equipment: X-Ray Machine',
        'eq_semi_automatic_chemistry_analyzer' => 'Equipment: Semi-Automatic Chemistry Analyzer',
        'eq_electrolyte_analyzer' => 'Equipment: Electrolyte Analyzer',
        'eq_autoclave' => 'Equipment: Autoclave',
        'lab_tests_available' => '11 Lab Tests Available',
        'tablets_for_emr' => 'Tablets for EMR',
        'data_in_emr' => 'Data in EMR',
        'clean_washrooms' => 'Cleanliness: Washrooms',
        'clean_mo_wmo_rooms' => 'Cleanliness: MO/WMO Rooms',
        'clean_x_ray_room' => 'Cleanliness: X-Ray Room',
        'clean_medicine_dispensation_station' => 'Cleanliness: Medicine Dispensation Station',
        'patient_satisfaction' => 'Patient Satisfaction',
        'patients_asked' => 'Patients Asked for Feedback',
        'patients_satisfied' => 'Satisfied Patients',
        'fake_emr_entries' => 'Fake Entries on EMR',
        'overall_rating' => 'Overall Rating',
    ];

    // The shown columns of our visit file, under its own headings, in its order and with its formats, for the map's
    // download. Blanks are written as the file writes them: "Null".
    private const FILE_COLUMNS = [
        'form_timestamp' => ['label' => 'Timestamp', 'type' => 'date', 'excel_format' => 'yyyy-mm-dd hh:mm:ss'],
        'visited_at' => ['label' => 'Visit Date', 'type' => 'date', 'excel_format' => 'yyyy-mm-dd'],
        'district' => ['label' => 'District', 'type' => 'text'],
        'uc_and_location' => ['label' => 'UC and Location', 'type' => 'text', 'blank' => 'Null'],
        'vehicle_number' => ['label' => 'Vehicle Number', 'type' => 'text', 'blank' => 'Null'],
        'hospital_type' => ['label' => 'Type of Field Hospital', 'type' => 'text', 'blank' => 'Null'],
        'operating_on_schedule' => ['label' => 'Operating on Schedule', 'type' => 'text', 'blank' => 'Null'],
        'at_designated_location' => ['label' => 'At Designated Location', 'type' => 'text', 'blank' => 'Null'],
        'optimal_location_awareness' => ['label' => 'Optimal Location & Awareness', 'type' => 'text', 'blank' => 'Null'],
        'staff_on_duty' => ['label' => 'Staff on Duty', 'type' => 'text', 'blank' => 'Null'],
        'absent_staff' => ['label' => 'Absent Staff', 'type' => 'text', 'blank' => 'Null'],
        'med_acetylsalicylic_acid_ec_75mg_tablet' => ['label' => 'Medicine: Acetylsalicylic acid EC 75mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_albendazole_u_s_p_200mg_suspension_5ml' => ['label' => 'Medicine: Albendazole U.S.P 200MG Suspension 5ML', 'type' => 'text', 'blank' => 'Null'],
        'med_aluminum_magnesium_simethicone_suspension' => ['label' => 'Medicine: Aluminum Hydroxide + Magnesium Trisilicate/Hydroxide + Simethicone Suspension', 'type' => 'text', 'blank' => 'Null'],
        'med_amlodipine_5mg_tablet' => ['label' => 'Medicine: Amlodipine 5mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_ammonium_chloride_diphenhydramine_suspension' => ['label' => 'Medicine: Ammonium Chloride + Diphenhydramine + others Suspension', 'type' => 'text', 'blank' => 'Null'],
        'med_amoxicillin_trihydrate_500mg_capsule' => ['label' => 'Medicine: Amoxicillin (trihydrate) 500mg Capsule', 'type' => 'text', 'blank' => 'Null'],
        'med_amoxicillin_trihydrate_250mg_5ml_suspension' => ['label' => 'Medicine: Amoxicillin (trihydrate) 250mg/5ml Suspension', 'type' => 'text', 'blank' => 'Null'],
        'med_artemether_lumefantrine_15_90mg_suspension' => ['label' => 'Medicine: Artemether + Lumefantrine 15+90mg Suspension', 'type' => 'text', 'blank' => 'Null'],
        'med_atenolol_50mg_tablet' => ['label' => 'Medicine: Atenolol 50mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_auto_disposable_syringe_5cc_pack' => ['label' => 'Medicine: Auto Disposable Syringe 5cc Pack', 'type' => 'text', 'blank' => 'Null'],
        'med_captopril_25mg_tablet' => ['label' => 'Medicine: Captopril 25mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_cefixime_400mg_capsule' => ['label' => 'Medicine: Cefixime 400mg Capsule', 'type' => 'text', 'blank' => 'Null'],
        'med_cefixime_200mg_5ml_suspension' => ['label' => 'Medicine: Cefixime 200mg/5ml Suspension', 'type' => 'text', 'blank' => 'Null'],
        'med_ceftriaxone_sodium_1g_injection' => ['label' => 'Medicine: Ceftriaxone (Sodium) 1G Injection', 'type' => 'text', 'blank' => 'Null'],
        'med_cetirizine_10mg_tablet' => ['label' => 'Medicine: Cetirizine 10mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_chlorpheniramine_maleate_4mg_tablet' => ['label' => 'Medicine: Chlorpheniramine Maleate 4mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_ciprofloxacin_hcl_500mg_tablet' => ['label' => 'Medicine: Ciprofloxacin HCl 500mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_clotrimazole_10pctw_v_vaginal_cream' => ['label' => 'Medicine: Clotrimazole 10%w/v Vaginal Cream', 'type' => 'text', 'blank' => 'Null'],
        'med_co_trimoxazole_80_400mg_suspension' => ['label' => 'Medicine: Co-trimoxazole (80/400mg) Suspension', 'type' => 'text', 'blank' => 'Null'],
        'med_co_trimoxazole_160_800mg_tablet' => ['label' => 'Medicine: Co-trimoxazole (160/800mg) Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_dexamethasone_4mg_ml_injection' => ['label' => 'Medicine: Dexamethasone 4mg/ml Injection', 'type' => 'text', 'blank' => 'Null'],
        'med_dextromethorphan_diphenhydramine_syrup' => ['label' => 'Medicine: Dextromethorphan + Diphenhydramine + others Syrup', 'type' => 'text', 'blank' => 'Null'],
        'med_diclofenac_sodium_75mg_injection' => ['label' => 'Medicine: Diclofenac (Sodium) 75mg Injection', 'type' => 'text', 'blank' => 'Null'],
        'med_diclofenac_sodium_50mg_tablet' => ['label' => 'Medicine: Diclofenac (Sodium) 50mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_dimenhydrinate_12_5mg_4ml_syrup' => ['label' => 'Medicine: Dimenhydrinate 12.5mg/4ml Syrup', 'type' => 'text', 'blank' => 'Null'],
        'med_drotaverine_40mg_tablet' => ['label' => 'Medicine: Drotaverine 40mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_ferrous_salt_folic_acid_tablet' => ['label' => 'Medicine: Ferrous salt + Folic Acid Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_folic_acid_5mg_tablet' => ['label' => 'Medicine: Folic Acid 5mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_hydrocortisone_sodium_succinate_250mg_injection' => ['label' => 'Medicine: Hydrocortisone (Sodium succinate) 250mg Injection', 'type' => 'text', 'blank' => 'Null'],
        'med_ibuprofen_100mg_5ml_suspension' => ['label' => 'Medicine: Ibuprofen 100mg/5ml Suspension', 'type' => 'text', 'blank' => 'Null'],
        'med_iv_canula_drap_approved_22g_pack' => ['label' => 'Medicine: IV Canula (DRAP approved) 22G Pack', 'type' => 'text', 'blank' => 'Null'],
        'med_iv_canula_drap_approved_24g_pack' => ['label' => 'Medicine: IV Canula (DRAP approved) 24G Pack', 'type' => 'text', 'blank' => 'Null'],
        'med_metformin_hydrochloride_500mg_tablet' => ['label' => 'Medicine: Metformin (hydrochloride) 500mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_metoclopramide_hydrochloride_10mg_tablet' => ['label' => 'Medicine: Metoclopramide (hydrochloride) 10mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_metronidazole_500mg_100ml_infusion' => ['label' => 'Medicine: Metronidazole 500mg/100ml Infusion', 'type' => 'text', 'blank' => 'Null'],
        'med_metronidazole_benzoate_200mg_5ml_syrup' => ['label' => 'Medicine: Metronidazole (benzoate) 200mg/5ml Syrup', 'type' => 'text', 'blank' => 'Null'],
        'med_metronidazole_400mg_tablet' => ['label' => 'Medicine: Metronidazole 400mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_montelukast_10mg_tablet' => ['label' => 'Medicine: Montelukast 10mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_omeprazole_20mg_capsule' => ['label' => 'Medicine: Omeprazole 20mg Capsule', 'type' => 'text', 'blank' => 'Null'],
        'med_paracetamol_120mg_5ml_syrup' => ['label' => 'Medicine: Paracetamol 120mg/5ml Syrup', 'type' => 'text', 'blank' => 'Null'],
        'med_paracetamol_500mg_tablet' => ['label' => 'Medicine: Paracetamol 500mg Tablet', 'type' => 'text', 'blank' => 'Null'],
        'med_permethrin_5pct_lotion' => ['label' => 'Medicine: Permethrin 5% Lotion', 'type' => 'text', 'blank' => 'Null'],
        'med_polymyxin_bacitracin_eye_ointment' => ['label' => 'Medicine: Polymyxin B (Sulphate) + Bacitracin Zinc Eye Ointment', 'type' => 'text', 'blank' => 'Null'],
        'med_polymyxin_bacitracin_skin_ointment' => ['label' => 'Medicine: Polymyxin B (Sulphate) + Bacitracin Zinc Skin Ointment', 'type' => 'text', 'blank' => 'Null'],
        'med_salbutamol_sulfate_2mg_5ml_syrup' => ['label' => 'Medicine: Salbutamol (Sulfate) 2mg/5ml Syrup', 'type' => 'text', 'blank' => 'Null'],
        'med_tobramycin_dexamethasone_0_3pct_eye_drop' => ['label' => 'Medicine: Tobramycin + Dexamethasone 0.3% Eye Drop', 'type' => 'text', 'blank' => 'Null'],
        'med_zinc_sulphate_20mg_5ml_syrup' => ['label' => 'Medicine: Zinc Sulphate 20mg/5ml Syrup', 'type' => 'text', 'blank' => 'Null'],
        'eq_blood_pressure_apparatus' => ['label' => 'Equipment: Blood Pressure Apparatus', 'type' => 'text', 'blank' => 'Null'],
        'eq_ultrasound_machine' => ['label' => 'Equipment: Ultrasound Machine', 'type' => 'text', 'blank' => 'Null'],
        'eq_ecg_machine' => ['label' => 'Equipment: ECG Machine', 'type' => 'text', 'blank' => 'Null'],
        'eq_x_ray_machine' => ['label' => 'Equipment: X-Ray Machine', 'type' => 'text', 'blank' => 'Null'],
        'eq_semi_automatic_chemistry_analyzer' => ['label' => 'Equipment: Semi-Automatic Chemistry Analyzer', 'type' => 'text', 'blank' => 'Null'],
        'eq_electrolyte_analyzer' => ['label' => 'Equipment: Electrolyte Analyzer', 'type' => 'text', 'blank' => 'Null'],
        'eq_autoclave' => ['label' => 'Equipment: Autoclave', 'type' => 'text', 'blank' => 'Null'],
        'lab_tests_available' => ['label' => '11 Lab Tests Available', 'type' => 'text', 'blank' => 'Null'],
        'tablets_for_emr' => ['label' => 'Tablets for EMR', 'type' => 'text', 'blank' => 'Null'],
        'data_in_emr' => ['label' => 'Data in EMR', 'type' => 'text', 'blank' => 'Null'],
        'clean_washrooms' => ['label' => 'Cleanliness: Washrooms', 'type' => 'text', 'blank' => 'Null'],
        'clean_mo_wmo_rooms' => ['label' => 'Cleanliness: MO/WMO Rooms', 'type' => 'text', 'blank' => 'Null'],
        'clean_x_ray_room' => ['label' => 'Cleanliness: X-Ray Room', 'type' => 'text', 'blank' => 'Null'],
        'clean_medicine_dispensation_station' => ['label' => 'Cleanliness: Medicine Dispensation Station', 'type' => 'text', 'blank' => 'Null'],
        'patient_satisfaction' => ['label' => 'Patient Satisfaction', 'type' => 'text', 'blank' => 'Null'],
        'patients_asked' => ['label' => 'Patients Asked for Feedback', 'type' => 'number', 'blank' => 'Null'],
        'patients_satisfied' => ['label' => 'Satisfied Patients', 'type' => 'number', 'blank' => 'Null'],
        'fake_emr_entries' => ['label' => 'Fake Entries on EMR', 'type' => 'text', 'blank' => 'Null'],
        'overall_rating' => ['label' => 'Overall Rating', 'type' => 'text', 'blank' => 'Null'],
        'image_links' => ['label' => 'Images', 'type' => 'text', 'blank' => 'Null'],
    ];

    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    // Sent by the page when only the records table needs refreshing.
    private const RECORDS_HEADER = 'X-Psrp-Records';

    public function show(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        $filters = $this->filters($request);
        $table = $this->tableOptions($request);

        $records = [
            'initiative' => $initiative,
            'filters' => $filters,
            'table' => $table,
            'totals' => ['visits' => FieldHospitalVisit::count()],
            'dataChecks' => [],
            'records' => $this->visitRecords($filters, $table)
                ->paginate($table['per_page'])
                ->withQueryString()
                ->fragment('psrp-records'),
            'districtRows' => null,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'exportUrl' => route(
                'initiatives.field-hospitals.export',
                ['initiative' => $initiative] + $request->except(['page', 'per_page'])
            ),
            'hasDistrictTab' => false,
            'searchHint' => 'District, place or vehicle number',
            'detailFields' => self::VISIT_DETAILS,
            'detailDateFormat' => 'j M Y',
            'nameColumn' => 'uc_and_location',
            'untitledVisit' => static fn ($visit) => 'Field Hospital '.$visit->district,
            'visitLabel' => static fn ($row) => trim(($row->uc_and_location ?: 'Visit').', '.$row->district, ', '),
            'tableLabel' => 'Field hospital visits table',
        ];

        if ($request->hasHeader(self::RECORDS_HEADER)) {
            return response()
                ->view('initiatives.school_education.psrp_shared.records', $records)
                ->header('Vary', self::RECORDS_HEADER);
        }

        // The controller is called with the request and initiative only, so the dashboard is made here.
        return response()
            ->view('initiatives.health_population.field_hospitals.show', $records + [
                'topbar' => $this->topbar($initiative, app(FieldHospitalsDashboard::class)),
                'files' => $initiative->filesByType(),
            ])
            ->header('Vary', self::RECORDS_HEADER);
    }

    // Everything the page's figures, map and tables are worked out from.
    public function data(Request $request, Initiative $initiative, FieldHospitalsDashboard $dashboard)
    {
        $this->ensureThisInitiative($initiative);

        return $this->dashboardData($request, $dashboard);
    }

    public function export(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        $table = $this->tableOptions($request);

        return $this->downloadCsv(
            $this->visitRecords($this->filters($request), $table)->cursor(),
            $table['columns'],
            'field-hospitals-visits-'.now()->format('Y-m-d').'.csv'
        );
    }

    // The visits of the field hospitals on the map with the chosen problem or response, as rows of our visit file.
    public function mapDownload(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        return $this->downloadMapSchools($request, FieldHospitalVisit::class, self::FILE_COLUMNS, 'field-hospitals', 'form_timestamp');
    }

    public function import(Request $request, Initiative $initiative, FieldHospitalVisitImport $import)
    {
        $this->ensureThisInitiative($initiative);

        return $this->uploadVisits($request, $initiative, $import);
    }

    // The card on the department's page shows this page's banner figures, counted the same way.
    public function cardFigures(Initiative $initiative): array
    {
        return $this->topbar($initiative, app(FieldHospitalsDashboard::class))['stats'];
    }

    public function cardFiguresVersion(): string
    {
        return app(FieldHospitalsDashboard::class)->version();
    }

    // The design's five cards, with the line under each. They show all of Punjab here, and the page's script
    // keeps them in step with its filters.
    private function topbar(Initiative $initiative, FieldHospitalsDashboard $dashboard): array
    {
        $cards = $dashboard->headline($dashboard->data());

        $labels = [
            'total' => 'Field hospitals visited',
            // Named as on the other pages, so the department page's card shows it too.
            'visited' => 'SMU visits',
            'issues' => 'Visits with a problem',
            'replied' => 'Department responses',
            'twice' => 'Followed up',
        ];

        $stats = [];
        foreach ($labels as $key => $label) {
            [$value, $info] = $cards[$key];
            $stats[] = ['label' => $label, 'value' => $value, 'info' => $info, 'id' => 'c-'.$key]
                // The design marks this card as the Impact one.
                + ($key === 'twice' ? ['tag' => 'Impact'] : []);
        }

        return [
            'title' => $initiative->name,
            // The design's opening paragraph, shortened to two lines.
            'description' => 'Each district has one Large or Small mobile field hospital that moves from one union council to the next, with doctors, medicines, lab tests and an electronic patient record (EMR). '
                .'SMU field teams visit it again and again; the problems they find go to the department, which responds.',
            'stats' => $stats,
        ];
    }

    private function ensureThisInitiative(Initiative $initiative): void
    {
        abort_unless($initiative->is_active && $initiative->table_name === self::TABLE, 404);
    }

    private function tableOptions(Request $request): array
    {
        $sort = $this->text($request, 'sort');
        $perPage = (int) $this->text($request, 'per_page');

        return [
            'tab' => 'visits',
            'columns' => self::VISIT_COLUMNS,
            'sort' => array_key_exists($sort, self::VISIT_COLUMNS) ? $sort : array_key_first(self::VISIT_COLUMNS),
            'dir' => $this->text($request, 'dir') === 'desc' ? 'desc' : 'asc',
            'search' => mb_substr($this->text($request, 'search'), 0, 100),
            'check' => '',
            'per_page' => in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 25,
        ];
    }

    // Our visits in the district and dates chosen. Only the shown columns are read.
    private function visits(array $filters): Builder
    {
        return FieldHospitalVisit::query()
            ->select(['id', ...array_keys(self::VISIT_COLUMNS)])
            ->when($filters['district'] !== '', fn ($query) => $query->where('district', $filters['district']))
            ->when($filters['from'] !== '', fn ($query) => $query->where('visited_at', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn ($query) => $query->where('visited_at', '<=', $filters['to']));
    }

    private function visitRecords(array $filters, array $table): Builder
    {
        $search = addcslashes($table['search'], '\\%_');

        return $this->visits($filters)
            ->when($table['search'] !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('district', 'like', "%{$search}%")
                        ->orWhere('uc_and_location', 'like', "%{$search}%")
                        ->orWhere('vehicle_number', 'like', "%{$search}%");
                });
            })
            ->orderBy($table['sort'], $table['dir'])
            ->orderBy('form_timestamp')
            ->orderBy('id');
    }
}
