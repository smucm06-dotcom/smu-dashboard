<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The call center campaigns' records tables open sorted by Sr. No. Without an index the database sorts every call
// to show the first 25 (half a second at 3.8 lakh calls, more with every upload). With it, the first page is read
// straight from the index. MySQL adds an index without locking the table, so uploads and pages carry on meanwhile.
return new class extends Migration
{
    // Each campaign's calls table and the index's name (each table's own prefix, as its other indexes).
    private const INDEXES = [
        'hed_honhaar_scholarship' => 'hed_honhaar_calls_sr_index',
        'ind_asaan_karobar_card' => 'ind_akc_calls_sr_index',
        'bor_arazi_record_centers' => 'bor_arc_calls_sr_index',
        'hudphe_apni_chhat_apna_ghar' => 'acag_calls_sr_index',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $index) {
            if (Schema::hasTable($table) && ! Schema::hasIndex($table, $index)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index(['source_sr', 'id'], $index));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $index) {
            if (Schema::hasTable($table) && Schema::hasIndex($table, $index)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($index));
            }
        }
    }
};
