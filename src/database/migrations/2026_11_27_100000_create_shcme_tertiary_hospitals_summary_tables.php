<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Tertiary Hospitals Patient Feedback: the page's totals, counted once for each call file when it is uploaded
    // (TertiaryHospitalsSummary), so the page adds up a few thousand rows instead of millions of calls. The calls
    // table (shcme_tertiary_hospitals_feedback) stays as it is and is still where every call is kept. A blank
    // DISTRICT or HOSPITAL NAME is kept here as '' (not null), so the rows can be grouped and matched.
    public function up(): void
    {
        // One row for each call file, district, hospital and visit day, with that day's calls already counted.
        Schema::create('shcme_thf_daily', function (Blueprint $table) {
            $table->id();

            // Deleting the call file deletes its totals with its calls.
            $table->foreignId('initiative_file_id');
            $table->foreign('initiative_file_id', 'shcme_thf_daily_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->cascadeOnDelete();

            $table->string('district', 100)->default('');
            $table->string('hospital_name')->default('');
            // The patient's visit (DATE), or null when DATE is not a day.
            $table->date('visit_on')->nullable();

            $table->unsignedInteger('calls')->default(0);

            // The calls by what their CALL STATUS means (TertiaryHospitalCall::RESULTS), and with no CALL STATUS.
            $table->unsignedInteger('out_connected')->default(0);
            $table->unsignedInteger('out_not_connected')->default(0);
            $table->unsignedInteger('out_wrong_number')->default(0);
            $table->unsignedInteger('out_powered_off')->default(0);
            $table->unsignedInteger('out_person_not_available')->default(0);
            $table->unsignedInteger('out_did_not_visit')->default(0);
            $table->unsignedInteger('out_other')->default(0);
            $table->unsignedInteger('out_none')->default(0);

            // Calls where the patient answered any question, and the answers to each question.
            $table->unsignedInteger('fb')->default(0);
            $table->unsignedInteger('sat_yes')->default(0);
            $table->unsignedInteger('sat_no')->default(0);
            $table->unsignedInteger('sat_all')->default(0);
            $table->unsignedInteger('doc_yes')->default(0);
            $table->unsignedInteger('doc_no')->default(0);
            $table->unsignedInteger('doc_all')->default(0);
            $table->unsignedInteger('med_yes')->default(0);
            $table->unsignedInteger('med_all')->default(0);

            // The records table's data checks: no CALL STATUS, an answer not written exactly Yes or No, and no PHONE.
            $table->unsignedInteger('chk_no_status')->default(0);
            $table->unsignedInteger('chk_other_answer')->default(0);
            $table->unsignedInteger('chk_no_phone')->default(0);

            $table->index(['visit_on', 'district'], 'shcme_thf_daily_visit_index');
            $table->index('district', 'shcme_thf_daily_district_index');
        });

        // The Remarks and the free medicines answers, counted the same way: one row for each answer as written
        // (whatever its capitals) on each file, district, hospital and visit day.
        Schema::create('shcme_thf_daily_answers', function (Blueprint $table) {
            $table->id();

            $table->foreignId('initiative_file_id');
            $table->foreign('initiative_file_id', 'shcme_thf_answers_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->cascadeOnDelete();

            $table->string('district', 100)->default('');
            $table->string('hospital_name')->default('');
            $table->date('visit_on')->nullable();

            // remarks or medicines
            $table->string('question', 20);
            $table->string('answer');
            $table->unsignedInteger('n')->default(0);

            $table->index(['question', 'visit_on'], 'shcme_thf_answers_visit_index');
        });

        // One row for each patient (PHONE) in each district, with how many times they were called in all the call
        // files. Uploading a file adds its calls; deleting a file takes them away again.
        Schema::create('shcme_thf_patients', function (Blueprint $table) {
            $table->string('phone', 50);
            $table->string('district', 100)->default('');
            $table->unsignedInteger('calls')->default(0);

            $table->primary(['phone', 'district']);
            $table->index(['district', 'calls'], 'shcme_thf_patients_district_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shcme_thf_patients');
        Schema::dropIfExists('shcme_thf_daily_answers');
        Schema::dropIfExists('shcme_thf_daily');
    }
};
