<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The practice lyrics are their own copy of the words: {marks:[{type,at,t}], lines:[{text,t}]}.
        // They follow the recording (start times in seconds), not the chart. Null until someone edits them.
        Schema::table('songs', function (Blueprint $table) {
            $table->json('practice')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('songs', fn (Blueprint $table) => $table->dropColumn('practice'));
    }
};
