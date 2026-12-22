<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The department's reply to each of our field hospital visits, one row per visit, matched to the visit by its
    // form Timestamp (Visit Timestamp). Every response file is kept: an upload adds the new replies and updates the
    // changed ones, so deleting a file leaves its replies, with no file.
    public function up(): void
    {
        Schema::create('hep_field_hospitals_responses', function (Blueprint $table) {
            $table->id();

            $table->foreignId('initiative_file_id')->nullable();
            $table->foreign('initiative_file_id', 'hep_fh_responses_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->nullOnDelete();

            // Excel: Visit Timestamp, District, Location | Vehicle Number, On-Ground Observations,
            // Unavailable Medicines, Department Response, Action Status
            $table->dateTime('visit_timestamp');
            $table->string('district', 100)->nullable();
            $table->text('location_vehicle')->nullable();
            // Observations and replies can run long. These hold the longest an Excel cell can be.
            $table->mediumText('observations')->nullable();
            $table->mediumText('unavailable_medicines')->nullable();
            $table->mediumText('department_response')->nullable();
            $table->string('action_status', 100)->nullable();

            // The user who submitted the reply on the page (Submit response); none for rows read from a file.
            $table->foreignId('submitted_by')->nullable();
            $table->foreign('submitted_by', 'hep_fh_responses_submitter_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->unique('visit_timestamp', 'hep_fh_responses_visit_unique');
            $table->index('district', 'hep_fh_responses_district_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hep_field_hospitals_responses');
    }
};
