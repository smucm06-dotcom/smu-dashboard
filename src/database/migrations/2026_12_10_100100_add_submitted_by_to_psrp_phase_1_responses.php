<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// PSRP Phase 1 replies can now be submitted on the page by the department (Submit response). The user who
// submitted one is kept; replies read from a response file have none.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_school_reorganization_phase_1_responses', function (Blueprint $table) {
            $table->foreignId('submitted_by')->nullable()->after('response');
            $table->foreign('submitted_by', 'psrp1_responses_submitter_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('public_school_reorganization_phase_1_responses', function (Blueprint $table) {
            $table->dropForeign(Schema::getConnection()->getDriverName() === 'sqlite' ? ['submitted_by'] : 'psrp1_responses_submitter_foreign');
            $table->dropColumn('submitted_by');
        });
    }
};
