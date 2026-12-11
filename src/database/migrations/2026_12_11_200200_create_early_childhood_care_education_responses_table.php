<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The department's reply to each point in our reports, one row per point. A report is a school and its SMU
    // report date, over several rows. Every response file is kept: an upload adds the new reports and replaces the
    // changed ones, so deleting a file leaves its replies, with no file.
    public function up(): void
    {
        Schema::create('early_childhood_care_education_responses', function (Blueprint $table) {
            $table->id();

            $table->foreignId('initiative_file_id')->nullable();
            $table->foreign('initiative_file_id', 'ecce_responses_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->nullOnDelete();

            // Excel: sr_no, district, emis_code, smu_visit_date (the date of our report), analysis_report_remarks,
            // department_response_date, department_response
            $table->unsignedInteger('source_sr')->nullable();
            $table->string('district', 100)->nullable();
            $table->string('emis_code', 20)->nullable();
            $table->date('reported_at')->nullable();
            // Remarks and replies can run long. These hold the longest an Excel cell can be.
            $table->mediumText('issue')->nullable();
            $table->date('responded_at')->nullable();
            $table->mediumText('response')->nullable();

            // The user who submitted the report on the page (Submit response); none for rows read from a file.
            $table->foreignId('submitted_by')->nullable();
            $table->foreign('submitted_by', 'ecce_responses_submitter_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index('emis_code', 'ecce_responses_emis_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('early_childhood_care_education_responses');
    }
};
