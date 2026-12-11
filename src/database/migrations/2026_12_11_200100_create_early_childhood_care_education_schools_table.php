<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The department's list of schools with an ECCE classroom. A new list replaces the old one.
    public function up(): void
    {
        Schema::create('early_childhood_care_education_schools', function (Blueprint $table) {
            $table->id();

            // Removing the list's file removes its rows.
            $table->foreignId('initiative_file_id');
            $table->foreign('initiative_file_id', 'ecce_schools_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->cascadeOnDelete();

            // Excel: EMIS Code, School Name, District, Tehsil, Phase, Outsource Status, Latitude, Longitude,
            // School Head Name, School Head Contact
            $table->string('emis_code', 20)->unique('ecce_schools_emis_unique');
            $table->string('school_name')->nullable();
            $table->string('district', 100)->nullable();
            $table->string('tehsil', 100)->nullable();
            $table->string('phase', 50)->nullable();
            $table->string('outsource_status', 50)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            // Kept as the file has them, and never shown on the page.
            $table->string('school_head_name')->nullable();
            $table->string('school_head_contact', 100)->nullable();

            $table->timestamps();

            $table->index('district', 'ecce_schools_district_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('early_childhood_care_education_schools');
    }
};
