<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Why a time is blocked: "booked" outside Therapista, or simply "unavailable".
        Schema::table('therapist_calendar_blocks', function (Blueprint $table) {
            $table->string('kind', 20)->default('unavailable')->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('therapist_calendar_blocks', fn (Blueprint $table) => $table->dropColumn('kind'));
    }
};
