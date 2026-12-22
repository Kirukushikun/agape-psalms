<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->string('stem', 10);                       // App\Enums\Stem
            $table->string('path');                           // on the private disk; never a public URL
            $table->unsignedBigInteger('size');
            $table->string('mime', 60)->nullable();
            $table->timestamps();
            $table->unique(['song_id', 'stem']);
        });

        Schema::create('song_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('song_id')->unique()->constrained()->cascadeOnDelete();   // a song is requested once
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 10);                     // upload | link | stems
            $table->string('link')->nullable();
            $table->string('source_path')->nullable();        // the uploaded audio, on the private disk
            $table->string('status', 10)->default('pending')->index();
            $table->foreignId('claimed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('claimed_at')->nullable();      // also the last sign of life from the splitting PC
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('failed_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('song_requests');
        Schema::dropIfExists('tracks');
    }
};
