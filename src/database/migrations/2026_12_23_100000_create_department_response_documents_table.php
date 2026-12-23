<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Evidence PDFs a department attaches to a reply it submits on the page (Submit response): photos, statements or
// explanations in one PDF. One table for every initiative, laid out like department_response_images (the photos
// sent before PDFs replaced them, which stay as they are): each PDF names the reply table and the reply, or for a
// report spread over several rows, the report's key.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('department_response_documents', function (Blueprint $table) {
            $table->id();

            $table->foreignId('initiative_id');
            $table->foreign('initiative_id', 'response_documents_initiative_foreign')
                ->references('id')
                ->on('initiatives')
                ->cascadeOnDelete();

            // The reply: its table (public_school_reorganization_phase_1_responses) and its id there.
            $table->string('response_table', 100);
            $table->unsignedBigInteger('response_id');
            // A report spread over several rows (Special Education, ECCE, NSSE, Spoken English): its key, as
            // AppendingReportResponseImport::keyOfReport() makes it. Null for one-row replies.
            $table->string('report_key')->nullable();

            // Where the PDF is kept on the local disk, and the name it had on the department's computer.
            $table->string('stored_path');
            $table->string('original_name');
            $table->unsignedInteger('size');
            // Evidence PDF 1, Evidence PDF 2, … in the order they were added.
            $table->unsignedSmallInteger('position');

            $table->foreignId('uploaded_by')->nullable();
            $table->foreign('uploaded_by', 'response_documents_uploader_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(['response_table', 'response_id'], 'response_documents_reply_index');
            $table->index(['response_table', 'report_key'], 'response_documents_report_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('department_response_documents');
    }
};
