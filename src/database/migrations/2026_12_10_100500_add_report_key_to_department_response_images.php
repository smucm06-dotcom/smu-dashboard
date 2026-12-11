<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A report spread over several rows (Special Education: an institute's issues) has its rows replaced
// whenever the department changes it, so its photos are kept with the report itself: the key it is matched
// by (institute, district and SMU report date), not one of its rows. Null for one-row replies.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('department_response_images', function (Blueprint $table) {
            $table->string('report_key')->nullable()->after('response_id');
            $table->index(['response_table', 'report_key'], 'response_images_report_index');
        });
    }

    public function down(): void
    {
        Schema::table('department_response_images', function (Blueprint $table) {
            $table->dropIndex('response_images_report_index');
            $table->dropColumn('report_key');
        });
    }
};
