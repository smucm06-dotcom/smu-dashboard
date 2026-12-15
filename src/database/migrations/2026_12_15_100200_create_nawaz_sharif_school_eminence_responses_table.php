<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The department's reply to each point in our reports, one row per point. A report is a campus (its site name
    // and district) and its SMU report date, over several rows. Every response file is kept: an upload adds the new
    // reports and replaces the changed ones, so deleting a file leaves its replies, with no file.
    public function up(): void
    {
        Schema::create('nawaz_sharif_school_eminence_responses', function (Blueprint $table) {
            $table->id();

            $table->foreignId('initiative_file_id')->nullable();
            $table->foreign('initiative_file_id', 'nsse_responses_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->nullOnDelete();

            // Excel: Sr.No., District, Site Name, SMU Analysis, SMU Report Date, Department Response,
            // Department Response Date
            $table->unsignedInteger('source_sr')->nullable();
            $table->string('district', 100)->nullable();
            $table->string('site_name')->nullable();
            // Points and replies can run long. These hold the longest an Excel cell can be.
            $table->mediumText('issue')->nullable();
            $table->date('reported_at')->nullable();
            $table->mediumText('response')->nullable();
            $table->date('responded_at')->nullable();

            // The campus the report is on, found from its site name and district on upload: the department's school
            // code, or SMU's school id for a campus visited but not in the department's list. Blank if not found.
            $table->string('school_code', 50)->nullable();

            // The user who submitted the report on the page (Submit response); none for rows read from a file.
            $table->foreignId('submitted_by')->nullable();
            $table->foreign('submitted_by', 'nsse_responses_submitter_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index('school_code', 'nsse_responses_school_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nawaz_sharif_school_eminence_responses');
    }
};
