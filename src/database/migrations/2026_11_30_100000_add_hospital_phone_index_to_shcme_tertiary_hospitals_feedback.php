<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Tertiary Hospitals Patient Feedback: the page groups the calls by the hospital's district (the call files'
    // DISTRICT is the patient's home district from April 2026 on). Counting a district's patients (each phone
    // once) reads this index for its hospitals only, between any two visit dates. The calls do not change.
    public function up(): void
    {
        Schema::table('shcme_tertiary_hospitals_feedback', function (Blueprint $table) {
            $table->index(['hospital_name', 'phone', 'visit_on'], 'shcme_thf_hospital_phone_index');
        });
    }

    public function down(): void
    {
        Schema::table('shcme_tertiary_hospitals_feedback', function (Blueprint $table) {
            $table->dropIndex('shcme_thf_hospital_phone_index');
        });
    }
};
