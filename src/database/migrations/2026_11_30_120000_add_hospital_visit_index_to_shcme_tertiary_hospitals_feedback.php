<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Tertiary Hospitals Patient Feedback: counting a district's patients between two visit dates reads this index
    // for its hospitals and only the chosen days (one month: 0.1 s instead of 3.5 s). All dates still read
    // shcme_thf_hospital_phone_index. The calls do not change.
    public function up(): void
    {
        Schema::table('shcme_tertiary_hospitals_feedback', function (Blueprint $table) {
            $table->index(['hospital_name', 'visit_on', 'phone'], 'shcme_thf_hospital_visit_index');
        });
    }

    public function down(): void
    {
        Schema::table('shcme_tertiary_hospitals_feedback', function (Blueprint $table) {
            $table->dropIndex('shcme_thf_hospital_visit_index');
        });
    }
};
