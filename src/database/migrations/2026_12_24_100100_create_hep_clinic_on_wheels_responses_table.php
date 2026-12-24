<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The department's reply to each of our Clinic on Wheels visits, one row per visit, matched to the visit by its
    // form Timestamp (Visit Timestamp) and district. Every response file is kept: an upload adds the new replies and updates the
    // changed ones, so deleting a file leaves its replies, with no file.
    public function up(): void
    {
        Schema::create('hep_clinic_on_wheels_responses', function (Blueprint $table) {
            $table->id();

            $table->foreignId('initiative_file_id')->nullable();
            $table->foreign('initiative_file_id', 'hep_cow_responses_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->nullOnDelete();

            // Excel: Visit Timestamp, District, COW Location | Vehicle Number, On-Ground Observations,
            // Unavailable Medicines (kept but not shown), Department Response, Action Status
            $table->dateTime('visit_timestamp');
            $table->string('district', 100);
            $table->text('location_vehicle')->nullable();
            // Observations and replies can run long. These hold the longest an Excel cell can be.
            $table->mediumText('observations')->nullable();
            $table->mediumText('unavailable_medicines')->nullable();
            $table->mediumText('department_response')->nullable();
            $table->string('action_status', 100)->nullable();

            // The user who submitted the reply on the page (Submit response); none for rows read from a file.
            $table->foreignId('submitted_by')->nullable();
            $table->foreign('submitted_by', 'hep_cow_responses_submitter_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->unique(['visit_timestamp', 'district'], 'hep_cow_responses_visit_unique');
            $table->index(['district', 'visit_timestamp'], 'hep_cow_responses_district_index');
            $table->index('updated_at', 'hep_cow_responses_updated_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hep_clinic_on_wheels_responses');
    }
};
