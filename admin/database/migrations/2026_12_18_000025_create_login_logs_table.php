<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per sign-in or access attempt. A Resources site visit in the same
        // half hour updates last_seen_at instead of adding another row.
        Schema::create('login_logs', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('mashpia_role')->nullable();
            $table->string('site_role', 32)->nullable();
            $table->string('target', 32);
            $table->string('status', 16);
            $table->string('reason');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['email', 'target', 'status', 'last_seen_at']);
            $table->index(['target', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_logs');
    }
};
