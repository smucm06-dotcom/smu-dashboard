<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// PSRP Phase 2 no longer uses student enrolment (the user's decision, 9 Dec 2026): the visit file has no
// enrolment, so the figures covered only some visits. The visits' "at handover" and "enrolled now" and the
// department list's reported enrolment are removed. Running this deletes those numbers; down() only brings
// the empty columns back.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_school_reorganization_phase_2', function (Blueprint $table) {
            $table->dropColumn(['students_at_handover', 'students_enrolled']);
        });

        Schema::table('public_school_reorganization_phase_2_schools', function (Blueprint $table) {
            $table->dropColumn('students_enrolled');
        });
    }

    public function down(): void
    {
        Schema::table('public_school_reorganization_phase_2', function (Blueprint $table) {
            $table->unsignedInteger('students_at_handover')->nullable()->after('handover_status');
            $table->unsignedInteger('students_enrolled')->nullable()->after('students_at_handover');
        });

        Schema::table('public_school_reorganization_phase_2_schools', function (Blueprint $table) {
            $table->unsignedInteger('students_enrolled')->nullable()->after('operator');
        });
    }
};
