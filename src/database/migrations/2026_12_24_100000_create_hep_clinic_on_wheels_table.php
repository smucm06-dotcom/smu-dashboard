<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Our visits to the Clinics on Wheels (Health & Population), one row per visit form, in the visit file's order.
    // Every column of the file is kept, answers as written ("Available", "Not available" and so on); "Null" is saved
    // as a blank. The form's Timestamp with
    // the district tells visits apart (two districts' teams can send a form in the same second): a re-uploaded visit
    // updates its row.
    //
    // Some columns are kept but never shown on the page or in its downloads (ClinicOnWheelsController::HIDDEN):
    // the ones the visit file marks "not used", such as contact details, staff names and the extra media links.
    public function up(): void
    {
        Schema::create('hep_clinic_on_wheels', function (Blueprint $table) {
            $table->id();

            $table->dateTime('form_timestamp');
            $table->date('visited_at');
            $table->string('district_agent', 100)->nullable();
            $table->string('district', 100);
            $table->string('cow_location', 255)->nullable();
            $table->string('vehicle_number', 150)->nullable();
            $table->string('operating_on_schedule', 50)->nullable();
            $table->string('location_on_schedule', 100)->nullable();
            $table->string('residents_aware', 150)->nullable();
            $table->string('all_staff_on_duty', 50)->nullable();
            $table->string('absent_staff', 255)->nullable();
            $table->mediumText('absent_staff_names')->nullable();
            $table->string('strip_blood_sugar', 50)->nullable();
            $table->string('med_amoxicillin_500mg_capsule', 50)->nullable();
            $table->string('med_omeprazole_20mg_capsule', 50)->nullable();
            $table->string('med_ciprofloxacin_hcl_500mg_tablet', 50)->nullable();
            $table->string('med_coc_pills_28_tablet_cycle', 50)->nullable();
            $table->string('strip_hb', 50)->nullable();
            $table->string('strip_hepatitis_b', 50)->nullable();
            $table->string('strip_hepatitis_c', 50)->nullable();
            $table->string('med_male_latex_condoms', 50)->nullable();
            $table->string('med_ors', 50)->nullable();
            $table->string('med_permethrin_lotion_60ml', 50)->nullable();
            $table->string('med_amoxicillin_250mg_5ml_syrup', 50)->nullable();
            $table->string('med_metronidazole_benzoate_200mg_5ml_syrup', 50)->nullable();
            $table->string('med_paracetamol_120mg_5ml_syrup', 50)->nullable();
            $table->string('med_cetirizine_10mg_tablet', 50)->nullable();
            $table->string('med_dexamethasone_0_5mg_tablet', 50)->nullable();
            $table->string('med_diclofenac_50mg_tablet', 50)->nullable();
            $table->string('med_ferrous_salt_folic_acid_tablet', 50)->nullable();
            $table->string('med_paracetamol_500mg_tablet', 50)->nullable();
            $table->string('med_amlodipine_5mg_tablet', 50)->nullable();
            $table->string('med_atenolol_50mg_tablet', 50)->nullable();
            $table->string('med_dimenhydrinate_50mg_tablet', 50)->nullable();
            $table->string('med_metformin_500mg_tablet', 50)->nullable();
            $table->string('med_metronidazole_400mg_tablet', 50)->nullable();
            $table->string('med_cetirizine_syrup', 50)->nullable();
            $table->string('med_cefixime_200mg_5ml_syrup', 50)->nullable();
            $table->string('med_acefylline_125mg_5ml_syrup', 50)->nullable();
            $table->string('med_ammonium_chloride_aminophylline_suspension_120ml', 50)->nullable();
            $table->string('med_polymyxin_b_sulphate_bacitracin_zinc_ointment', 50)->nullable();
            $table->string('med_multivitamin_tablet', 50)->nullable();
            $table->string('med_chloramphenicol_0_5pct_eye_drops', 50)->nullable();
            $table->string('eq_blood_pressure_apparatus', 50)->nullable();
            $table->string('eq_stethoscope', 50)->nullable();
            $table->string('eq_weighing_machine', 50)->nullable();
            $table->string('eq_hemoglobin_meter', 50)->nullable();
            $table->string('tablets_for_emr', 50)->nullable();
            $table->string('data_in_emr', 50)->nullable();
            $table->string('patient_reported_issues', 500)->nullable();
            $table->unsignedInteger('patients_asked')->nullable();
            $table->unsignedInteger('patients_satisfied')->nullable();
            $table->mediumText('satisfied_patients_contacts')->nullable();
            $table->mediumText('unsatisfied_patients_contacts')->nullable();
            $table->mediumText('wrong_emr_entries')->nullable();
            $table->mediumText('additional_remarks')->nullable();
            $table->string('overall_rating', 50)->nullable();
            $table->mediumText('image_links')->nullable();
            $table->mediumText('staff_biometric_images')->nullable();
            $table->mediumText('emr_record_images')->nullable();
            $table->mediumText('negative_media_files')->nullable();
            $table->mediumText('positive_media_files')->nullable();
            $table->string('respondent_email', 255)->nullable();

            $table->timestamps();

            $table->unique(['form_timestamp', 'district'], 'hep_cow_visits_timestamp_unique');
            // For the filters, the place search and the check for changes, so they stay fast as visits add up.
            $table->index('visited_at', 'hep_cow_visits_visit_index');
            $table->index(['district', 'visited_at'], 'hep_cow_visits_district_index');
            $table->index('updated_at', 'hep_cow_visits_updated_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hep_clinic_on_wheels');
    }
};
