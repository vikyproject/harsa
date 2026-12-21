<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sponsorships', function (Blueprint $table) {
            $table->id('sponsorship_id');
            $table->foreignId('event_id')->constrained('events', 'event_id')->cascadeOnDelete();
            $table->foreignId('sponsor_id')->constrained('sponsors', 'sponsor_id')->restrictOnDelete();
            $table->string('package_name');
            $table->decimal('value', 15, 2)->default(0);
            $table->enum('status', ['prospek', 'dihubungi', 'deal', 'ditolak'])->default('prospek');
            $table->text('obligations')->nullable();
            $table->timestamps();

            // Satu sponsor hanya punya satu kesepakatan per event
            $table->unique(['event_id', 'sponsor_id']);
            $table->index(['event_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsorships');
    }
};