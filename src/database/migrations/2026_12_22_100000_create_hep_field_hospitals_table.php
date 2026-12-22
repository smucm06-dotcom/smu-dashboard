<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Our visits to the districts' field hospitals (Health & Population), one row per visit form, in the visit file's
    // order. Every column of the file is kept, answers as written ("Available", "Not available", "Clean" and so on); "Null" is
    // saved as a blank. The form's Timestamp tells visits apart: a re-uploaded visit updates its row.
    //
    // Some columns are kept but never shown on the page or in its downloads (FieldHospitalsController::HIDDEN):
    // contact details, staff names, remarks and the extra media links.
    public function up(): void
    {
        Schema::create('hep_field_hospitals', function (Blueprint $table) {
            $table->id();

            $table->dateTime('form_timestamp');
            $table->date('visited_at');
            $table->string('email_address', 255)->nullable();
            $table->string('district_agent', 100)->nullable();
            $table->string('district', 100);
            $table->string('uc_and_location', 255)->nullable();
            $table->string('vehicle_number', 100)->nullable();
            $table->string('visit_time', 50)->nullable();
            $table->string('hospital_type', 50)->nullable();
            $table->string('operating_on_schedule', 50)->nullable();
            $table->string('at_designated_location', 100)->nullable();
            $table->string('optimal_location_awareness', 100)->nullable();
            $table->string('staff_on_duty', 50)->nullable();
            $table->string('absent_staff', 100)->nullable();
            $table->mediumText('absent_staff_names')->nullable();
            $table->string('med_acetylsalicylic_acid_ec_75mg_tablet', 50)->nullable();
            $table->string('med_albendazole_u_s_p_200mg_suspension_5ml', 50)->nullable();
            $table->string('med_aluminum_magnesium_simethicone_suspension', 50)->nullable();
            $table->string('med_amlodipine_5mg_tablet', 50)->nullable();
            $table->string('med_ammonium_chloride_diphenhydramine_suspension', 50)->nullable();
            $table->string('med_amoxicillin_trihydrate_500mg_capsule', 50)->nullable();
            $table->string('med_amoxicillin_trihydrate_250mg_5ml_suspension', 50)->nullable();
            $table->string('med_artemether_lumefantrine_15_90mg_suspension', 50)->nullable();
            $table->string('med_atenolol_50mg_tablet', 50)->nullable();
            $table->string('med_auto_disposable_syringe_5cc_pack', 50)->nullable();
            $table->string('med_captopril_25mg_tablet', 50)->nullable();
            $table->string('med_cefixime_400mg_capsule', 50)->nullable();
            $table->string('med_cefixime_200mg_5ml_suspension', 50)->nullable();
            $table->string('med_ceftriaxone_sodium_1g_injection', 50)->nullable();
            $table->string('med_cetirizine_10mg_tablet', 50)->nullable();
            $table->string('med_chlorpheniramine_maleate_4mg_tablet', 50)->nullable();
            $table->string('med_ciprofloxacin_hcl_500mg_tablet', 50)->nullable();
            $table->string('med_clotrimazole_10pctw_v_vaginal_cream', 50)->nullable();
            $table->string('med_co_trimoxazole_80_400mg_suspension', 50)->nullable();
            $table->string('med_co_trimoxazole_160_800mg_tablet', 50)->nullable();
            $table->string('med_dexamethasone_4mg_ml_injection', 50)->nullable();
            $table->string('med_dextromethorphan_diphenhydramine_syrup', 50)->nullable();
            $table->string('med_diclofenac_sodium_75mg_injection', 50)->nullable();
            $table->string('med_diclofenac_sodium_50mg_tablet', 50)->nullable();
            $table->string('med_dimenhydrinate_12_5mg_4ml_syrup', 50)->nullable();
            $table->string('med_drotaverine_40mg_tablet', 50)->nullable();
            $table->string('med_ferrous_salt_folic_acid_tablet', 50)->nullable();
            $table->string('med_folic_acid_5mg_tablet', 50)->nullable();
            $table->string('med_hydrocortisone_sodium_succinate_250mg_injection', 50)->nullable();
            $table->string('med_ibuprofen_100mg_5ml_suspension', 50)->nullable();
            $table->string('med_iv_canula_drap_approved_22g_pack', 50)->nullable();
            $table->string('med_iv_canula_drap_approved_24g_pack', 50)->nullable();
            $table->string('med_metformin_hydrochloride_500mg_tablet', 50)->nullable();
            $table->string('med_metoclopramide_hydrochloride_10mg_tablet', 50)->nullable();
            $table->string('med_metronidazole_500mg_100ml_infusion', 50)->nullable();
            $table->string('med_metronidazole_benzoate_200mg_5ml_syrup', 50)->nullable();
            $table->string('med_metronidazole_400mg_tablet', 50)->nullable();
            $table->string('med_montelukast_10mg_tablet', 50)->nullable();
            $table->string('med_omeprazole_20mg_capsule', 50)->nullable();
            $table->string('med_paracetamol_120mg_5ml_syrup', 50)->nullable();
            $table->string('med_paracetamol_500mg_tablet', 50)->nullable();
            $table->string('med_permethrin_5pct_lotion', 50)->nullable();
            $table->string('med_polymyxin_bacitracin_eye_ointment', 50)->nullable();
            $table->string('med_polymyxin_bacitracin_skin_ointment', 50)->nullable();
            $table->string('med_salbutamol_sulfate_2mg_5ml_syrup', 50)->nullable();
            $table->string('med_tobramycin_dexamethasone_0_3pct_eye_drop', 50)->nullable();
            $table->string('med_zinc_sulphate_20mg_5ml_syrup', 50)->nullable();
            $table->string('eq_blood_pressure_apparatus', 50)->nullable();
            $table->string('eq_ultrasound_machine', 50)->nullable();
            $table->string('eq_ecg_machine', 50)->nullable();
            $table->string('eq_x_ray_machine', 50)->nullable();
            $table->string('eq_semi_automatic_chemistry_analyzer', 50)->nullable();
            $table->string('eq_electrolyte_analyzer', 50)->nullable();
            $table->string('eq_autoclave', 50)->nullable();
            $table->string('essential_medicines_equipment_available', 50)->nullable();
            $table->string('lab_tests_available', 50)->nullable();
            $table->mediumText('unavailable_tests')->nullable();
            $table->string('tablets_for_emr', 50)->nullable();
            $table->string('data_in_emr', 50)->nullable();
            $table->string('clean_washrooms', 50)->nullable();
            $table->string('clean_mo_wmo_rooms', 50)->nullable();
            $table->string('clean_x_ray_room', 50)->nullable();
            $table->string('clean_medicine_dispensation_station', 50)->nullable();
            $table->string('patient_satisfaction', 50)->nullable();
            $table->string('patient_reported_issues', 500)->nullable();
            $table->unsignedInteger('patients_asked')->nullable();
            $table->unsignedInteger('patients_satisfied')->nullable();
            $table->mediumText('satisfied_patients_contacts')->nullable();
            $table->mediumText('unsatisfied_patients_contacts')->nullable();
            $table->mediumText('fake_emr_entries')->nullable();
            $table->mediumText('additional_remarks')->nullable();
            $table->string('overall_rating', 50)->nullable();
            $table->mediumText('image_links')->nullable();
            $table->mediumText('emr_record_images')->nullable();
            $table->mediumText('negative_media_files')->nullable();
            $table->mediumText('positive_media_files')->nullable();

            $table->timestamps();

            $table->unique('form_timestamp', 'hep_fh_visits_timestamp_unique');
            $table->index('visited_at', 'hep_fh_visits_visit_index');
            $table->index('district', 'hep_fh_visits_district_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hep_field_hospitals');
    }
};
