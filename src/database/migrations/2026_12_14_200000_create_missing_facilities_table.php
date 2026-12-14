<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Our visits to schools getting a missing boundary wall or washrooms, one row per visit. Columns are named as
    // the visit file heads them, its sr_no as source_sr and its visit_date as visited_at. Blank where the file
    // says "Null". Answers (Yes, No, Clean...) are kept as typed.
    public function up(): void
    {
        Schema::create('missing_facilities', function (Blueprint $table) {
            $table->id();

            // Excel: sr_no, district, emis_code, school_name, latitude, longitude
            $table->unsignedInteger('source_sr')->nullable();
            $table->string('district', 100)->nullable();
            $table->string('emis_code', 20);
            $table->string('school_name')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            // The school on the visit day.
            $table->unsignedInteger('total_enrolled_students')->nullable();
            $table->unsignedInteger('total_present_students')->nullable();
            $table->unsignedInteger('total_teachers')->nullable();
            $table->unsignedInteger('total_present_teachers')->nullable();
            $table->unsignedInteger('total_nonteaching_staff')->nullable();
            $table->unsignedInteger('total_present_nonteaching_staff')->nullable();
            $table->unsignedInteger('total_classrooms')->nullable();
            $table->string('classroom_condition', 100)->nullable();
            $table->unsignedInteger('total_washrooms')->nullable();

            // The facility the field team checked: "School boundary wall" or "Additional washrooms".
            $table->string('required_facility', 100)->nullable();

            // Additional washrooms.
            $table->unsignedInteger('total_approved_washrooms')->nullable();
            $table->unsignedInteger('total_constructed_washrooms')->nullable();
            $table->unsignedInteger('total_under_construction_washrooms')->nullable();
            $table->string('additional_washrooms_construction_started', 50)->nullable();
            $table->mediumText('washrooms_not_started_issue')->nullable();
            $table->date('new_washrooms_construction_date')->nullable();
            $table->mediumText('washrooms_construction_stage')->nullable();
            $table->mediumText('new_washrooms_facilities_available')->nullable();
            $table->string('washrooms_cleanliness', 100)->nullable();

            // Boundary wall. The approved length may have a fraction.
            $table->decimal('approved_boundary_wall_length', 12, 2)->nullable();
            $table->string('boundary_wall_construction_started', 50)->nullable();
            $table->mediumText('boundary_wall_not_started_issue')->nullable();
            $table->date('boundary_wall_construction_date')->nullable();
            $table->mediumText('boundary_wall_construction_stage')->nullable();
            $table->string('boundary_wall_condition', 100)->nullable();

            // The work and the school.
            $table->string('work_in_progress', 100)->nullable();
            $table->string('official_visit_frequency', 100)->nullable();
            $table->string('work_as_per_timeline', 50)->nullable();
            $table->string('school_cleanliness', 100)->nullable();
            $table->string('clean_drinking_water_available', 50)->nullable();
            $table->string('construction_standard_satisfactory', 50)->nullable();

            // The visit's photo links, separated by commas.
            $table->mediumText('image_links')->nullable();

            $table->date('visited_at');

            $table->timestamps();

            // A re-uploaded visit updates its row instead of adding another.
            $table->unique(['emis_code', 'visited_at'], 'mf_visits_emis_visit_unique');
            $table->index('district', 'mf_visits_district_index');
            $table->index('visited_at', 'mf_visits_visit_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('missing_facilities');
    }
};
