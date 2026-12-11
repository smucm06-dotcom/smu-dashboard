<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Our visits to schools with an early childhood (ECCE) classroom, one row per form entry. Columns are named
    // as the visit file heads them (snake_case), its Timestamp as visited_at.
    public function up(): void
    {
        Schema::create('early_childhood_care_education', function (Blueprint $table) {
            $table->id();

            // Excel: timestamp (date and time), district_agent, email, district, emis_code, school_name
            $table->dateTime('visited_at');
            $table->string('district_agent', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('district', 100)->nullable();
            $table->string('emis_code', 20);
            $table->string('school_name')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            // The ECCE classroom: "Yes", "No" or "School closed", as written.
            $table->string('ecce_classroom_functional', 50)->nullable();

            // Children and teachers. Blank where the file says "Null".
            $table->unsignedInteger('students_registered_as_school')->nullable();
            $table->unsignedInteger('students_registered_as_ecce')->nullable();
            $table->unsignedInteger('number_of_students_absent_ecce')->nullable();
            $table->unsignedInteger('total_teachers_in_school')->nullable();
            $table->unsignedInteger('number_of_ecce_teachers_assigned')->nullable();
            $table->unsignedInteger('number_of_ecce_teachers_absent')->nullable();

            // The room: cleanliness (Good, Average or Poor), furniture and stationery.
            $table->string('classroom_cleanliness', 50)->nullable();
            $table->boolean('furniture_available')->nullable();
            $table->unsignedInteger('total_desks')->nullable();
            $table->unsignedInteger('total_chairs')->nullable();
            $table->unsignedInteger('total_tables')->nullable();
            $table->unsignedInteger('total_air_fans')->nullable();
            $table->boolean('stationery_available')->nullable();

            // The facility checklist: each item Yes or No, then the items ticked, as one text.
            $table->boolean('facility_ecce_kits')->nullable();
            $table->boolean('facility_children_seating_furniture')->nullable();
            $table->boolean('facility_charts_posters_materials')->nullable();
            $table->boolean('facility_teaching_materials')->nullable();
            $table->boolean('facility_clean_drinking_water')->nullable();
            $table->boolean('facility_children_toilet')->nullable();
            $table->boolean('facility_fans_ventilation')->nullable();
            $table->boolean('facility_classroom_cleaning')->nullable();
            $table->mediumText('facilities_available')->nullable();

            // The issues the field team ticked, each Yes or No.
            $table->boolean('lack_of_furniture')->nullable();
            $table->boolean('no_teaching_materials')->nullable();
            $table->boolean('poor_cleanliness')->nullable();
            $table->boolean('lack_of_fans_ventilation')->nullable();
            $table->boolean('no_clean_drinking_water')->nullable();
            $table->boolean('unusable_dirty_toilet')->nullable();
            $table->boolean('low_child_attendance')->nullable();
            $table->boolean('teacher_absenteeism')->nullable();
            $table->boolean('classroom_closed')->nullable();

            $table->timestamps();

            // A re-uploaded visit updates its row instead of adding another. The time is part of the key, so two
            // entries for a school on the same day are both kept; the page counts that day once.
            $table->unique(['emis_code', 'visited_at'], 'ecce_visits_emis_visit_unique');
            $table->index('district', 'ecce_visits_district_index');
            $table->index('visited_at', 'ecce_visits_visit_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('early_childhood_care_education');
    }
};
