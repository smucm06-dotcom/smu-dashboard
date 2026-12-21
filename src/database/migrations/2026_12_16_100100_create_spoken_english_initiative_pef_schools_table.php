<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The department's list of the schools in the Spoken English Programme. A new list replaces the old one.
    public function up(): void
    {
        Schema::create('spoken_english_initiative_pef_schools', function (Blueprint $table) {
            $table->id();

            // Removing the list's file removes its rows.
            $table->foreignId('initiative_file_id');
            $table->foreign('initiative_file_id', 'spoken_english_schools_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->cascadeOnDelete();

            // Excel: Sr. No., Division, District, Tehsil, Organization, School Code, School Name, Latitude, Longitude
            $table->unsignedInteger('source_sr')->nullable();
            $table->string('division', 100)->nullable();
            // In one spelling (D.G Khan as Dera Ghazi Khan), so the page's districts and filter match.
            $table->string('district', 100)->nullable();
            $table->string('tehsil', 100)->nullable();
            // The training firm, as the file names it.
            $table->string('organization')->nullable();
            $table->string('school_code', 30)->unique('spoken_english_schools_code_unique');
            $table->string('school_name')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            $table->timestamps();

            $table->index('district', 'spoken_english_schools_district_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spoken_english_initiative_pef_schools');
    }
};
