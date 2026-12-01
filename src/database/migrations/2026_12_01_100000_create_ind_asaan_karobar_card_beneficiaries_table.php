<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // CM Punjab Asaan Karobar Card: the department's list of card holders. Every row is kept as typed, the rows
    // that repeat a CNIC too. A new list replaces the old one, and the calls are linked to the new list again.
    public function up(): void
    {
        Schema::create('ind_asaan_karobar_card_beneficiaries', function (Blueprint $table) {
            $table->id();

            // Removing the list's file removes its rows.
            $table->foreignId('initiative_file_id');
            $table->foreign('initiative_file_id', 'ind_akc_beneficiaries_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->cascadeOnDelete();

            // Excel: Sr. No, CNIC, DISTRICT, APPROVED LOAN AMOUNT, NAME, and the phone number (its column has
            // no heading in the department's file).
            $table->unsignedInteger('source_sr');
            $table->string('cnic', 50)->nullable();
            $table->string('district', 100)->nullable();
            $table->unsignedBigInteger('approved_loan_amount')->nullable();
            $table->string('name')->nullable();
            $table->string('phone', 50)->nullable();

            $table->timestamps();

            $table->index('cnic', 'ind_akc_beneficiaries_cnic_index');
            $table->index('district', 'ind_akc_beneficiaries_district_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ind_asaan_karobar_card_beneficiaries');
    }
};
