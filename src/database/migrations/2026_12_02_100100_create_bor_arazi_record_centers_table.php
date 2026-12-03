<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Board of Revenue Arazi Record Centers: every row of the call center's call files, kept as typed. Each file
    // adds its rows to the earlier files' (its Sr. No may start again at 1), and every call counts. The last
    // columns are worked out when the calls are linked to the department's list.
    public function up(): void
    {
        Schema::create('bor_arazi_record_centers', function (Blueprint $table) {
            $table->id();

            // The calls file the row came from. Removing the file removes its rows.
            $table->foreignId('initiative_file_id');
            $table->foreign('initiative_file_id', 'bor_arc_calls_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->cascadeOnDelete();

            // Excel: Compiled Sr. No, Beneficiary Name, CNIC, Contact No, Contact Valid?
            $table->unsignedInteger('source_sr');
            $table->string('name')->nullable();
            $table->string('cnic', 50)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('contact_valid', 50)->nullable();

            // Excel: District, Division, Tehsil, Mauza, Service Center
            $table->string('district', 100)->nullable();
            $table->string('division', 100)->nullable();
            $table->string('tehsil')->nullable();
            $table->string('mauza')->nullable();
            $table->string('service_center')->nullable();

            // Excel: Service Date (the citizen's visit to the center; the file has no call date), Service Type
            $table->date('service_date')->nullable();
            $table->text('service_type')->nullable();

            // Excel: Call Status, Call Status (grouped), and the call's questions, as typed (Yes, No ...)
            $table->string('call_status', 100)->nullable();
            $table->string('call_status_grouped', 100)->nullable();
            $table->string('visited', 100)->nullable();
            $table->string('staff_ok', 100)->nullable();
            $table->string('documents_received', 100)->nullable();
            $table->string('bribe', 100)->nullable();
            $table->string('satisfied', 100)->nullable();

            // Excel: Remarks / Issue (cleaned) (one or more labels, joined by semicolons)
            $table->text('remarks')->nullable();

            // Excel: Name of Person Demanded Bribe. Kept as uploaded; not shown on the page.
            $table->text('bribe_person')->nullable();

            // The CNIC's digits: a citizen's calls are found by it. Empty when the call has no CNIC.
            $table->string('citizen_key', 20)->nullable();

            // Worked out when the calls are linked to the department's list: the citizen's first row in the list,
            // found by CNIC. Its mauza fills in a call's missing one.
            $table->foreignId('citizen_id')->nullable();
            $table->foreign('citizen_id', 'bor_arc_calls_citizen_foreign')
                ->references('id')
                ->on('bor_arazi_record_centers_citizens')
                ->nullOnDelete();

            $table->timestamps();

            $table->unique(['initiative_file_id', 'source_sr'], 'bor_arc_calls_file_sr_unique');
            $table->index('service_date', 'bor_arc_calls_date_index');
            $table->index('district', 'bor_arc_calls_district_index');
            $table->index(['citizen_key', 'id'], 'bor_arc_calls_citizen_index');
            $table->index('cnic', 'bor_arc_calls_cnic_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bor_arazi_record_centers');
    }
};
