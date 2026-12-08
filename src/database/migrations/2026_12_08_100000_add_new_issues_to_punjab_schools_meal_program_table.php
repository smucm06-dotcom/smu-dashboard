<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Three more of the visit form's main issues, added to the visit file in December 2026, each a
    // Yes/No column after "milk used for households". Visits from before have "Null" in them, saved
    // as empty, so they count as not recorded. Only adds columns: every saved visit stays.
    public function up(): void
    {
        Schema::table('punjab_schools_meal_program', function (Blueprint $table) {
            // Excel: Low attendance of students, Unusable and dirty toilets, Lack of furniture
            $table->boolean('low_student_attendance')->nullable()->after('milk_used_for_households');
            $table->boolean('unusable_dirty_toilets')->nullable()->after('low_student_attendance');
            $table->boolean('lack_of_furniture')->nullable()->after('unusable_dirty_toilets');
        });
    }

    public function down(): void
    {
        Schema::table('punjab_schools_meal_program', function (Blueprint $table) {
            $table->dropColumn(['low_student_attendance', 'unusable_dirty_toilets', 'lack_of_furniture']);
        });
    }
};
