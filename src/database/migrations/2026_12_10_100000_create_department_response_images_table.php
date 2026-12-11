<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Photos a department attaches to a reply it submits on the page (Submit response). One table for every
// initiative: each photo names the reply table and the reply it belongs to.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('department_response_images', function (Blueprint $table) {
            $table->id();

            $table->foreignId('initiative_id');
            $table->foreign('initiative_id', 'response_images_initiative_foreign')
                ->references('id')
                ->on('initiatives')
                ->cascadeOnDelete();

            // The reply: its table (public_school_reorganization_phase_1_responses) and its id there.
            $table->string('response_table', 100);
            $table->unsignedBigInteger('response_id');

            // Where the photo is kept on the local disk, and the name it had on the department's computer.
            $table->string('stored_path');
            $table->string('original_name');
            $table->unsignedInteger('size');
            // Image 1, Image 2, … in the order they were added.
            $table->unsignedSmallInteger('position');

            $table->foreignId('uploaded_by')->nullable();
            $table->foreign('uploaded_by', 'response_images_uploader_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(['response_table', 'response_id'], 'response_images_reply_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('department_response_images');
    }
};
