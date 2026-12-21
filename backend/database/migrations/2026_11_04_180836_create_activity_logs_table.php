<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id('activity_log_id');

            // Tanpa kunci asing: catatan harus tetap ada walau akun atau event-nya dihapus
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 100)->nullable();
            $table->string('actor_role', 20)->nullable();

            $table->string('action', 30);
            $table->string('category', 30);

            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label', 255)->nullable();

            $table->unsignedBigInteger('event_id')->nullable();
            $table->string('event_name', 255)->nullable();

            $table->string('description', 600);
            $table->json('diff')->nullable();

            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['actor_id', 'created_at']);
            $table->index(['category', 'created_at']);
            $table->index(['action', 'created_at']);
            $table->index(['event_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};