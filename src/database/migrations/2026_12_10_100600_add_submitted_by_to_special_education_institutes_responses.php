<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Special Education replies can now be submitted on the page by the department (Submit response). The user
// who submitted a report is kept on its rows; replies read from a response file have none.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('special_education_institutes_responses', function (Blueprint $table) {
            $table->foreignId('submitted_by')->nullable()->after('responded_at');
            $table->foreign('submitted_by', 'spe_responses_submitter_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('special_education_institutes_responses', function (Blueprint $table) {
            $table->dropForeign(Schema::getConnection()->getDriverName() === 'sqlite' ? ['submitted_by'] : 'spe_responses_submitter_foreign');
            $table->dropColumn('submitted_by');
        });
    }
};
