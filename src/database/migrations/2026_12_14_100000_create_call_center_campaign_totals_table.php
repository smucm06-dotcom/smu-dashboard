<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Each call center campaign's totals for the Call Center page (calls, people called, latest call, the card's
// banner figures), worked out in the background after every change to its data. The page reads this one small
// table instead of counting every campaign's calls on each visit, so it stays quick with any number of campaigns
// and calls (App\Support\CallCenter\CampaignTotals).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_center_campaign_totals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('initiative_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('calls')->default(0);
            $table->unsignedBigInteger('people')->default(0);
            $table->string('people_label', 40)->default('people');
            $table->date('last_call_on')->nullable();
            // The campaign page's first banner figures, as the page counts them: id, label, value, display.
            $table->json('card_stats')->nullable();
            // What the totals were worked out from (the campaign's files): when it no longer matches, they are
            // worked out again.
            $table->string('source', 64);
            // False while a figure was still being counted in the background (Tertiary's patients, say).
            $table->boolean('complete')->default(true);
            $table->timestamp('refreshed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_center_campaign_totals');
    }
};
