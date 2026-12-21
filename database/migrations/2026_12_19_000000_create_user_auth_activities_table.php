<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_auth_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('event', 20);
            $table->string('platform', 20);
            $table->string('ip_address', 45)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('accuracy', 10, 2)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('logged_at');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'logged_at']);
            $table->index(['event', 'platform']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_auth_activities');
    }
};
