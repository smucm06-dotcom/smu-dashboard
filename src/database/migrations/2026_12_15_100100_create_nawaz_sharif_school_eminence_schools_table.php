<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The department's list of functional Nawaz Sharif Schools of Eminence. A new list replaces the old one.
    public function up(): void
    {
        Schema::create('nawaz_sharif_school_eminence_schools', function (Blueprint $table) {
            $table->id();

            // Removing the list's file removes its rows.
            $table->foreignId('initiative_file_id');
            $table->foreign('initiative_file_id', 'nsse_schools_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->cascadeOnDelete();

            // Excel: Sr. #, School Code, School Name/Applicant Name, Allocated Campus, Division, District, Tehsil,
            // Category, Applicant Name / Name of Focal Person, School Focal Person Contac No., Campus Address,
            // GIS Coordinates, Pin Location
            $table->unsignedInteger('source_sr')->nullable();
            $table->string('school_code', 50)->unique('nsse_schools_code_unique');
            $table->string('school_name')->nullable();
            $table->string('allocated_campus', 50)->nullable();
            $table->string('division', 100)->nullable();
            // In one spelling (D.G. Khan as Dera Ghazi Khan), so it matches the visits.
            $table->string('district', 100)->nullable();
            $table->string('tehsil', 100)->nullable();
            $table->string('category', 100)->nullable();
            // Kept as the file has them, and never shown on the page.
            $table->string('focal_person_name')->nullable();
            $table->string('focal_person_contact', 100)->nullable();
            $table->text('campus_address')->nullable();
            // The address in lower-case letters and digits only, so a visit can be matched to it.
            $table->string('address_key')->nullable();
            // "latitude, longitude" as written, and the two numbers read from it.
            $table->string('gis_coordinates', 100)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('pin_location', 500)->nullable();

            $table->timestamps();

            $table->index('district', 'nsse_schools_district_index');
            $table->index('address_key', 'nsse_schools_address_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nawaz_sharif_school_eminence_schools');
    }
};
