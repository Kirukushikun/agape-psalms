<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A song made only so its split tracks have a home is not part of the Library: no chart, no lyrics,
        // not in search, setlists or live. Writing the song in the Library later adopts it.
        Schema::table('songs', function (Blueprint $table) {
            $table->boolean('listed')->default(true)->index();
        });
    }

    public function down(): void
    {
        Schema::table('songs', fn (Blueprint $table) => $table->dropColumn('listed'));
    }
};
