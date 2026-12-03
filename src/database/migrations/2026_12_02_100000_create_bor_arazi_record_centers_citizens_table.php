<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Board of Revenue Arazi Record Centers: the department's list of citizens who used the centers. Every row is
    // kept as typed, the rows that repeat a CNIC too. A new list replaces the old one, and the calls are linked to
    // the new list again.
    public function up(): void
    {
        Schema::create('bor_arazi_record_centers_citizens', function (Blueprint $table) {
            $table->id();

            // Removing the list's file removes its rows.
            $table->foreignId('initiative_file_id');
            $table->foreign('initiative_file_id', 'bor_arc_citizens_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->cascadeOnDelete();

            // Excel: Sr. No, Division, District, Tehsil, Center, Mauza
            $table->unsignedInteger('source_sr');
            $table->string('division', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('tehsil')->nullable();
            $table->string('center')->nullable();
            $table->string('mauza')->nullable();

            // Excel: Date, Month, Process
            $table->date('visit_date')->nullable();
            $table->string('month', 50)->nullable();
            $table->string('process', 100)->nullable();

            // Excel: Name, CNIC, Phone Number, Times in Source
            $table->string('name')->nullable();
            $table->string('cnic', 50)->nullable();
            $table->string('phone', 50)->nullable();
            $table->unsignedInteger('times_in_source')->nullable();

            $table->timestamps();

            $table->index('cnic', 'bor_arc_citizens_cnic_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bor_arazi_record_centers_citizens');
    }
};
