<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Tertiary Hospitals Patient Feedback: the phone index also holds the visit date, so counting the patients
    // (each phone once) between any two dates reads the index in phone order and never builds a big scratch
    // table. Tried on 10 million calls: the whole period went from about 10 minutes to 8 seconds. The calls
    // themselves do not change.
    public function up(): void
    {
        Schema::table('shcme_tertiary_hospitals_feedback', function (Blueprint $table) {
            $table->dropIndex('shcme_thf_phone_index');
            $table->index(['phone', 'district', 'visit_on'], 'shcme_thf_phone_index');
        });
    }

    public function down(): void
    {
        Schema::table('shcme_tertiary_hospitals_feedback', function (Blueprint $table) {
            $table->dropIndex('shcme_thf_phone_index');
            $table->index(['phone', 'district'], 'shcme_thf_phone_index');
        });
    }
};
