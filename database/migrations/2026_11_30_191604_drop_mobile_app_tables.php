<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The native mobile app is gone: its API tokens (Sanctum), FCM device tokens
 * and minimum-version table had nothing left reading them.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::dropIfExists('device_tokens');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('app_versions');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->datetime('last_used_at')->nullable();
            $table->datetime('expires_at')->nullable();
            $table->datetime('created_at')->nullable();
            $table->datetime('updated_at')->nullable();
        });

        Schema::create('app_versions', function (Blueprint $table): void {
            $table->id();
            $table->string('platform', 10);
            $table->string('minimum_version', 20);
            $table->string('recommended_version', 20);
            $table->string('latest_version', 20);
            $table->boolean('force_update')->default(false);
            $table->text('message')->nullable();
            $table->string('download_url')->nullable();
            $table->datetime('created_at')->nullable();
            $table->datetime('updated_at')->nullable();

            $table->unique('platform');
        });

        Schema::create('device_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token')->unique();
            $table->string('platform');
            $table->string('device_name')->nullable();
            $table->datetime('created_at')->nullable();
            $table->datetime('updated_at')->nullable();
        });
    }
};
