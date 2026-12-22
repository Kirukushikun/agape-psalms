<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('songs', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title')->index();
            $table->string('artist')->default('');
            $table->string('key', 3)->default('G');           // the key the chart is written in
            $table->unsignedSmallInteger('tempo_bpm')->nullable();
            $table->string('time_signature', 7)->nullable();
            $table->longText('lyrics')->nullable();           // the words without chords, for searching
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('song_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('type');                            // App\Enums\SectionType; the label is derived
            $table->unique(['song_id', 'position']);
        });

        Schema::create('song_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('song_section_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->text('text');                              // ChordPro: "[G]Amazing [G7]grace"
            $table->unique(['song_section_id', 'position']);
        });

        // A person's own key, capo and notes for a song. The stored chart never changes.
        Schema::create('user_song_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->string('key', 3)->nullable();
            $table->unsignedTinyInteger('capo')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'song_id']);
        });

        // The key each song leader uses for a song.
        Schema::create('leader_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 3);
            $table->timestamp('last_used_at')->nullable();
            $table->unique(['song_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leader_keys');
        Schema::dropIfExists('user_song_settings');
        Schema::dropIfExists('song_lines');
        Schema::dropIfExists('song_sections');
        Schema::dropIfExists('songs');
    }
};
