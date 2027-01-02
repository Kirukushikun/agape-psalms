<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Settings > Capo: each person's starting capo. A song's own capo (user_song_settings.capo) may now be
 * empty, meaning "my starting capo"; the 0s stored so far were only ever the default, so they become empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('default_capo')->default(0);
        });
        Schema::table('user_song_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('capo')->nullable()->default(null)->change();
        });
        DB::table('user_song_settings')->where('capo', 0)->update(['capo' => null]);
    }

    public function down(): void
    {
        DB::table('user_song_settings')->whereNull('capo')->update(['capo' => 0]);
        Schema::table('user_song_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('capo')->default(0)->nullable(false)->change();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('default_capo');
        });
    }
};
