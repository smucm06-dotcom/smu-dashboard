<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // CM Punjab Asaan Karobar Card: every row of the call center's call files, kept as typed. Each file adds
    // its rows to the earlier files' (its Sr. No may start again at 1), and every call counts. The last columns
    // are worked out when the calls are linked to the department's list.
    public function up(): void
    {
        Schema::create('ind_asaan_karobar_card', function (Blueprint $table) {
            $table->id();

            // The calls file the row came from. Removing the file removes its rows.
            $table->foreignId('initiative_file_id');
            $table->foreign('initiative_file_id', 'ind_akc_calls_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->cascadeOnDelete();

            // Excel: Sr. No, Date
            $table->unsignedInteger('source_sr');
            $table->date('call_date')->nullable();

            // Excel: Name, CNIC, Phone, District, Approved Amount
            $table->string('name')->nullable();
            $table->string('cnic', 50)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('district', 100)->nullable();
            $table->unsignedBigInteger('approved_amount')->nullable();

            // Excel: Call Status and the call's questions, as typed (Yes, No, In process ...)
            $table->string('call_status', 100)->nullable();
            $table->string('loan_received', 100)->nullable();
            $table->string('business_type', 100)->nullable();
            $table->string('business_name')->nullable();
            $table->string('benefited', 100)->nullable();
            $table->string('satisfied', 100)->nullable();

            // Excel: Remarks (one or more labels, joined by commas)
            $table->text('remarks')->nullable();

            // Worked out when the calls are linked to the department's list.
            // The card holder's row in the list, found by CNIC, else by phone number, and how.
            $table->foreignId('beneficiary_id')->nullable();
            $table->foreign('beneficiary_id', 'ind_akc_calls_beneficiary_foreign')
                ->references('id')
                ->on('ind_asaan_karobar_card_beneficiaries')
                ->nullOnDelete();
            $table->string('matched_by', 20)->nullable();

            // The district the call counts in: the card holder's district in the department's list, else the
            // District written in the calls file.
            $table->string('home_district', 100)->nullable();

            $table->timestamps();

            $table->unique(['initiative_file_id', 'source_sr'], 'ind_akc_calls_file_sr_unique');
            $table->index('call_date', 'ind_akc_calls_date_index');
            $table->index('home_district', 'ind_akc_calls_district_index');
            $table->index('cnic', 'ind_akc_calls_cnic_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ind_asaan_karobar_card');
    }
};
