<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Apni Chhat Apna Ghar: the department's list of loan beneficiaries. Every row is kept as typed. A new list
    // replaces the old one, and the calls are linked to the new list again.
    public function up(): void
    {
        Schema::create('hudphe_apni_chhat_apna_ghar_beneficiaries', function (Blueprint $table) {
            $table->id();

            // Removing the list's file removes its rows.
            $table->foreignId('initiative_file_id');
            $table->foreign('initiative_file_id', 'acag_beneficiaries_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->cascadeOnDelete();

            // Excel: Serial, CNIC, ID, Name, Phone Number, District, Date
            $table->unsignedInteger('source_sr');
            $table->string('cnic', 50)->nullable();
            $table->string('application_id', 50)->nullable();
            $table->string('name')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('district', 100)->nullable();
            $table->date('list_date')->nullable();

            $table->timestamps();

            $table->index('cnic', 'acag_beneficiaries_cnic_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hudphe_apni_chhat_apna_ghar_beneficiaries');
    }
};
