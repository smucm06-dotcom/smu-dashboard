<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Our visits to the schools of the Spoken English Programme (PEF partner schools), one row per row of the visit
    // file. A school listed more than once keeps every row, numbered 1, 2, … within its school code (entry), and the
    // page counts each school once.
    public function up(): void
    {
        Schema::create('spoken_english_initiative_pef', function (Blueprint $table) {
            $table->id();

            // Excel: Sr., District, Tehsil, School Name, Training Organization, Code, Total Training Sessions Completed,
            // Registerd Students, Present Students, % Present Students, Average Score obtained, Lat, Long, Visit Date
            $table->string('school_code', 30);
            $table->unsignedSmallInteger('entry');
            $table->unsignedInteger('source_sr')->nullable();
            $table->string('district', 100)->nullable();
            $table->string('tehsil', 100)->nullable();
            $table->string('school_name')->nullable();
            $table->string('training_organization')->nullable();
            $table->unsignedInteger('training_sessions_completed')->nullable();
            $table->unsignedInteger('registered_students')->nullable();
            $table->unsignedInteger('present_students')->nullable();
            // As the file has them: the share present as a fraction (0.3924 is 39%), and the average score out of 10.
            $table->decimal('present_students_share', 14, 8)->nullable();
            $table->decimal('average_score', 14, 8)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            // Blank where the visit's date is not known.
            $table->date('visited_at')->nullable();

            $table->timestamps();

            $table->unique(['school_code', 'entry'], 'spoken_english_visits_key_unique');
            $table->index('district', 'spoken_english_visits_district_index');
            $table->index('visited_at', 'spoken_english_visits_visited_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spoken_english_initiative_pef');
    }
};
