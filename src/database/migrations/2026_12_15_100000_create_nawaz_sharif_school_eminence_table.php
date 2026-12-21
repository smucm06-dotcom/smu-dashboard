<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Our visits to the Nawaz Sharif Schools of Eminence, one row per campus per round. Columns are named as the
    // visit file heads them (snake_case), its sr_no as source_sr and visit_date as visited_at. Answers are kept as
    // written ("Yes", "No", "Partially", "Clean"…); "Null" is saved as a blank.
    public function up(): void
    {
        Schema::create('nawaz_sharif_school_eminence', function (Blueprint $table) {
            $table->id();

            // SMU's own number for the campus (NSSE-001), the same in every round, and the round of the visit.
            $table->string('school_id', 30);
            $table->unsignedInteger('source_sr')->nullable();
            $table->unsignedTinyInteger('round');
            $table->string('district', 100)->nullable();
            $table->string('division', 100)->nullable();
            $table->string('tehsil', 100)->nullable();
            // The campus address, as the field team wrote it. A visit is matched to the department file by it.
            $table->text('site')->nullable();
            // The address in lower-case letters and digits only, worked out on upload, so it can be matched.
            $table->string('site_key')->nullable();

            $table->string('school_type', 50)->nullable();
            $table->string('school_building_status', 100)->nullable();
            $table->unsignedInteger('total_enrolled_students')->nullable();
            $table->string('school_fully_functional', 50)->nullable();
            $table->unsignedInteger('students_present_on_visit_day')->nullable();

            // Staff.
            $table->unsignedInteger('total_teachers')->nullable();
            $table->unsignedInteger('teachers_present_during_visit')->nullable();
            $table->string('teachers_receiving_salaries_on_time', 50)->nullable();
            $table->string('all_teachers_16_year_educated', 50)->nullable();
            $table->unsignedInteger('total_non_teaching_staff')->nullable();
            $table->unsignedInteger('non_teaching_staff_present_during_visit')->nullable();

            // Attendance and digital systems.
            $table->string('biometric_system_available', 50)->nullable();
            $table->string('ai_based_attendance_system_available', 50)->nullable();
            $table->string('lms_digital_system_functional', 50)->nullable();
            $table->string('student_performance_tracked', 50)->nullable();

            // Classrooms.
            $table->unsignedInteger('total_classrooms')->nullable();
            $table->unsignedInteger('functional_classrooms')->nullable();
            $table->string('classroom_condition', 50)->nullable();
            $table->string('air_conditioned_classrooms_available', 50)->nullable();
            $table->string('smart_classrooms_available', 50)->nullable();
            $table->string('internet_connectivity_available', 50)->nullable();
            $table->string('student_furniture_adequate', 50)->nullable();

            // Health, safety and security.
            $table->string('first_aid_kit_available', 50)->nullable();
            $table->string('cctv_cameras_installed', 50)->nullable();
            $table->string('boundary_wall_complete', 50)->nullable();

            // Washrooms and water.
            $table->unsignedInteger('total_washrooms')->nullable();
            $table->unsignedInteger('functional_washrooms')->nullable();
            $table->string('washroom_condition', 50)->nullable();
            $table->string('clean_drinking_water_available', 50)->nullable();

            // Labs and the digital library.
            $table->string('science_lab_available', 50)->nullable();
            $table->string('science_lab_fully_functional', 50)->nullable();
            $table->unsignedInteger('total_science_labs')->nullable();
            $table->string('science_lab_condition', 50)->nullable();
            $table->string('it_lab_available', 50)->nullable();
            $table->string('it_lab_fully_functional', 50)->nullable();
            $table->unsignedInteger('total_it_labs')->nullable();
            $table->string('it_lab_condition', 50)->nullable();
            $table->string('steam_lab_available', 50)->nullable();
            $table->string('steam_lab_fully_functional', 50)->nullable();
            $table->unsignedInteger('total_steam_labs')->nullable();
            $table->string('steam_lab_condition', 50)->nullable();
            $table->string('digital_library_available', 50)->nullable();
            $table->string('digital_library_condition', 50)->nullable();

            // Power, sports and parents.
            $table->string('electricity_available', 50)->nullable();
            $table->string('alternative_power_source_available', 50)->nullable();
            $table->string('playground_available', 50)->nullable();
            $table->string('sports_equipment_available', 50)->nullable();
            $table->string('ptm_meetings_conducted_regularly', 50)->nullable();
            $table->string('parent_participation_level', 50)->nullable();

            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            // The visit's photo links, comma separated, as written.
            $table->mediumText('image_links')->nullable();
            $table->date('visited_at');

            $table->timestamps();

            // A re-uploaded visit updates its row instead of adding another: one visit per campus per round.
            $table->unique(['school_id', 'round'], 'nsse_visits_school_round_unique');
            $table->index('district', 'nsse_visits_district_index');
            $table->index('visited_at', 'nsse_visits_visit_index');
            $table->index('site_key', 'nsse_visits_site_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nawaz_sharif_school_eminence');
    }
};
