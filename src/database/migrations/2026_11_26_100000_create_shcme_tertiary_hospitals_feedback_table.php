<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Tertiary Hospitals Patient Feedback (Specialized Healthcare & Medical Education): every row of the call
    // center's feedback files, kept as typed. Each file adds its rows to the earlier files' (its Sr. No may start
    // again at 1), and every row counts: the same patient may be called again on another date.
    public function up(): void
    {
        Schema::create('shcme_tertiary_hospitals_feedback', function (Blueprint $table) {
            $table->id();

            // The calls file the row came from. Removing the file removes its rows.
            $table->foreignId('initiative_file_id');
            $table->foreign('initiative_file_id', 'shcme_thf_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->cascadeOnDelete();

            // Excel: SR. NO, NAME, PHONE, DISTRICT, MRN (numbers kept as text, so every digit stays)
            $table->unsignedInteger('sr_no');
            $table->string('name')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('mrn', 50)->nullable();

            // Excel: DATE, the patient's visit to the hospital (not the call). An Excel date is kept as dd-mm-yyyy
            // (13-02-2026), anything else as written in the file. visit_on is the same day as a date, for the
            // page's From and To filter; it is empty when DATE cannot be read as a day.
            $table->string('visit_date', 100)->nullable();
            $table->date('visit_on')->nullable();

            // Excel: HOSPITAL NAME, TEHSIL, CLINIC, SECTION, DEPARTMENT
            $table->string('hospital_name')->nullable();
            $table->string('tehsil', 100)->nullable();
            $table->string('clinic')->nullable();
            $table->string('section')->nullable();
            $table->string('department')->nullable();

            // Excel: CALL STATUS as typed (C, NC, W, Powered off ...), and what it means (TertiaryHospitalCall::RESULTS).
            $table->string('call_status', 100)->nullable();
            $table->string('call_result', 30)->nullable();

            // Excel: the call's questions and Remarks, as chosen in the form (Yes, No, Medicine issue ...)
            $table->string('doctor_behavior_good', 100)->nullable();
            $table->string('free_medicines_received', 100)->nullable();
            $table->string('satisfied_with_service', 100)->nullable();
            $table->string('remarks')->nullable();

            $table->timestamps();

            $table->unique(['initiative_file_id', 'sr_no'], 'shcme_thf_file_sr_unique');
            $table->index('district', 'shcme_thf_district_index');
            $table->index('hospital_name', 'shcme_thf_hospital_index');
            $table->index('call_result', 'shcme_thf_result_index');
            // Phone with district, so counting each patient's calls (in all and by district) reads only the index.
            $table->index(['phone', 'district'], 'shcme_thf_phone_index');
            // Visit date with phone and district, so the page's date filter counts each patient's calls from the
            // index alone.
            $table->index(['visit_on', 'phone', 'district'], 'shcme_thf_visit_on_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shcme_tertiary_hospitals_feedback');
    }
};
