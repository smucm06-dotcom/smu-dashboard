<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The department's reply to each finding in our reports, one row per finding, as its response sheet has them,
    // matched by the sheet's record_id. Every response file is kept: an upload adds the new findings and updates the
    // changed ones, so deleting a file leaves its replies, with no file.
    public function up(): void
    {
        Schema::create('spoken_english_initiative_pef_responses', function (Blueprint $table) {
            $table->id();

            $table->foreignId('initiative_file_id')->nullable();
            $table->foreign('initiative_file_id', 'spoken_english_responses_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->nullOnDelete();

            // Excel: record_id, sr_no, school_name, school_code, pef_school_code, district, tehsil, finding_category,
            // smu_finding, smu_visit_date, department_response, department_response_date, data_note.
            // "Null" in the sheet is saved as a blank.
            $table->string('record_id', 30)->unique('spoken_english_responses_record_unique');
            $table->unsignedInteger('source_sr')->nullable();
            $table->string('school_name')->nullable();
            // The school on the department's list; blank where the sheet couldn't name it.
            $table->string('school_code', 30)->nullable();
            $table->string('pef_school_code', 100)->nullable();
            // In the list's spelling (Taunsa Sharif as Taunsa).
            $table->string('district', 100)->nullable();
            $table->string('tehsil', 100)->nullable();
            $table->string('finding_category')->nullable();
            // Findings and replies can run long. These hold the longest an Excel cell can be.
            $table->mediumText('smu_finding')->nullable();
            // The date of the SMU report the finding was in.
            $table->date('smu_visit_date')->nullable();
            $table->mediumText('department_response')->nullable();
            $table->date('department_response_date')->nullable();
            $table->text('data_note')->nullable();

            // The user who submitted the reply on the page (Submit response); none for rows read from a file.
            $table->foreignId('submitted_by')->nullable();
            $table->foreign('submitted_by', 'spoken_english_responses_submitter_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index('school_code', 'spoken_english_responses_school_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spoken_english_initiative_pef_responses');
    }
};
