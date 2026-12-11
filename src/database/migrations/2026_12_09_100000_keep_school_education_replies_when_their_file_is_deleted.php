<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// School Education's department response files now add to the replies already saved, and every upload is
// kept. Deleting one of those files must not take its replies with it, so they stay with no file.
return new class extends Migration
{
    private const TABLES = [
        'public_school_reorganization_phase_1_responses' => 'psrp1_responses_file_foreign',
        'public_school_reorganization_phase_2_responses' => 'psrp2_responses_file_foreign',
        'additional_classrooms_responses' => 'ac_responses_file_foreign',
        'punjab_schools_meal_program_responses' => 'psmp_responses_file_foreign',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $foreign) {
            Schema::table($table, function (Blueprint $table) use ($foreign) {
                $table->dropForeign($this->foreignKey($foreign));
            });

            Schema::table($table, function (Blueprint $table) use ($foreign) {
                $table->unsignedBigInteger('initiative_file_id')->nullable()->change();
                $table->foreign('initiative_file_id', $foreign)
                    ->references('id')
                    ->on('initiative_files')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table => $foreign) {
            Schema::table($table, function (Blueprint $table) use ($foreign) {
                $table->dropForeign($this->foreignKey($foreign));
            });

            Schema::table($table, function (Blueprint $table) use ($foreign) {
                $table->unsignedBigInteger('initiative_file_id')->nullable(false)->change();
                $table->foreign('initiative_file_id', $foreign)
                    ->references('id')
                    ->on('initiative_files')
                    ->cascadeOnDelete();
            });
        }
    }

    // MySQL drops the key by its name; SQLite (the automated tests) only by its column.
    private function foreignKey(string $name): string|array
    {
        return Schema::getConnection()->getDriverName() === 'sqlite' ? ['initiative_file_id'] : $name;
    }
};
