<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Special Education's department response files now add to the replies already saved, and every upload is
// kept. Deleting one of those files must not take its replies with it, so they stay with no file.
return new class extends Migration
{
    private const TABLE = 'special_education_institutes_responses';

    private const FOREIGN = 'spe_responses_file_foreign';

    public function up(): void
    {
        Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropForeign($this->foreignKey()));

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->unsignedBigInteger('initiative_file_id')->nullable()->change();
            $table->foreign('initiative_file_id', self::FOREIGN)->references('id')->on('initiative_files')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropForeign($this->foreignKey()));

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->unsignedBigInteger('initiative_file_id')->nullable(false)->change();
            $table->foreign('initiative_file_id', self::FOREIGN)->references('id')->on('initiative_files')->cascadeOnDelete();
        });
    }

    // MySQL drops the key by its name; SQLite (the automated tests) only by its column.
    private function foreignKey(): string|array
    {
        return Schema::getConnection()->getDriverName() === 'sqlite' ? ['initiative_file_id'] : self::FOREIGN;
    }
};
