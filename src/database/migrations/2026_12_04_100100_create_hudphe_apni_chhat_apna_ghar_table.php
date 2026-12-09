<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Apni Chhat Apna Ghar: every row of the call center's call files, kept as typed ("Null" and blank cells are
    // both empty). Each file adds its rows to the earlier files' (its Sr. No may start again at 1), and every call
    // counts. The file's "Date (in file)" is not kept: the design does not use it (the user, 4 Dec 2026). The last
    // columns are worked out when the calls are linked to the department's list.
    public function up(): void
    {
        Schema::create('hudphe_apni_chhat_apna_ghar', function (Blueprint $table) {
            $table->id();

            // The calls file the row came from. Removing the file removes its rows.
            $table->foreignId('initiative_file_id');
            $table->foreign('initiative_file_id', 'acag_calls_file_foreign')
                ->references('id')
                ->on('initiative_files')
                ->cascadeOnDelete();

            // Excel: Sr. No, Call Date, Application Number, Beneficiary Name, CNIC, Phone, District
            $table->unsignedInteger('source_sr');
            $table->date('call_date')->nullable();
            $table->string('application_number', 50)->nullable();
            $table->string('name')->nullable();
            $table->string('cnic', 50)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('district', 100)->nullable();

            // Excel: Loan Approved, Loan Disbursed (rupees), Tranche Status, MFI, Second Tranche Date, Loan Category
            $table->unsignedBigInteger('loan_approved')->nullable();
            $table->unsignedBigInteger('loan_disbursed')->nullable();
            $table->string('tranche_status', 100)->nullable();
            $table->string('mfi', 100)->nullable();
            $table->date('second_tranche_date')->nullable();
            $table->string('loan_category', 100)->nullable();

            // Excel: Call Status, Survey Form (the round of questions the call asked)
            $table->string('call_status', 100)->nullable();
            $table->string('survey_form', 100)->nullable();

            // The questions of the 1st and 2nd question sets, as typed (Yes, No)
            $table->string('installment_received', 100)->nullable();
            $table->string('house_completed', 100)->nullable();
            $table->string('satisfied_programme', 100)->nullable();

            // The questions of the 3rd question set, as typed
            $table->string('first_installment_received', 100)->nullable();
            $table->string('construction_started', 100)->nullable();
            $table->string('construction_stage', 100)->nullable();
            $table->string('second_installment_received', 100)->nullable();
            $table->string('bop_staff_cooperative', 100)->nullable();
            $table->string('mfi_team_cooperative', 100)->nullable();
            $table->string('faced_delay', 100)->nullable();

            // Excel: Details of Person Who Demanded Bribe. Kept as uploaded and used only to count bribe and
            // money-cut cases, as the design does; never shown (the design does not show it).
            $table->text('bribe_details')->nullable();

            // Excel: Satisfied with Loan Process Overall?, Remarks, Any Other Issue, Same Call on Another Date?
            $table->string('satisfied_overall', 100)->nullable();
            $table->text('remarks')->nullable();
            $table->text('any_other_issue')->nullable();
            $table->string('same_call_again', 100)->nullable();

            // The CNIC's digits: a beneficiary's calls are found by it. Empty when the call has no CNIC.
            $table->string('beneficiary_key', 20)->nullable();

            // Worked out when the calls are linked to the department's list: the beneficiary's first row in the
            // list, found by CNIC. Its district is the district the call counts in, as in the design.
            $table->foreignId('beneficiary_id')->nullable();
            $table->foreign('beneficiary_id', 'acag_calls_beneficiary_foreign')
                ->references('id')
                ->on('hudphe_apni_chhat_apna_ghar_beneficiaries')
                ->nullOnDelete();

            // The district the call counts in: the list's district for the same CNIC, else the call's own. The
            // page's district filter uses it.
            $table->string('counted_district', 100)->nullable();

            $table->timestamps();

            $table->unique(['initiative_file_id', 'source_sr'], 'acag_calls_file_sr_unique');
            $table->index('call_date', 'acag_calls_date_index');
            $table->index('counted_district', 'acag_calls_district_index');
            $table->index(['beneficiary_key', 'id'], 'acag_calls_beneficiary_index');
            $table->index('cnic', 'acag_calls_cnic_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hudphe_apni_chhat_apna_ghar');
    }
};
