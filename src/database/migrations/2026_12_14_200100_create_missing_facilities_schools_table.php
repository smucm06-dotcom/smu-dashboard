<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The department's sheet of schools needing a boundary wall or washrooms. A new sheet replaces the old one.
    // Blank where the sheet says "Null".
    public function up(): void
    {
        Schema::create('missing_facilities_schools', function (Blueprint $table) {
            $table->id();

            // Removing the sheet's file removes its rows.
            $table->foreignId('initiative_file_id');
            $table->foreign('initiative_file_id', 'mf_schools_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->cascadeOnDelete();

            // Excel: sr_no, emis_code, school_name, school_level, gender, district, tehsil, latitude, longitude
            $table->unsignedInteger('source_sr')->nullable();
            $table->string('emis_code', 20)->unique('mf_schools_emis_unique');
            $table->string('school_name')->nullable();
            $table->string('school_level', 50)->nullable();
            $table->string('gender', 50)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('tehsil', 100)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            // "School boundary wall", "Additional washrooms" or both, as written.
            $table->string('required_facility', 100)->nullable();

            // The department's figures: the wall length where work started (may have a fraction), the toilets
            // approved, "Yes" where toilet work started, and the toilets where work started.
            $table->decimal('boundary_wall_measurement_work_started', 12, 2)->nullable();
            $table->unsignedInteger('total_approved_toilets')->nullable();
            $table->string('toilet_work_started', 50)->nullable();
            $table->unsignedInteger('number_of_toilets_where_work_started')->nullable();

            $table->timestamps();

            $table->index('district', 'mf_schools_district_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('missing_facilities_schools');
    }
};
