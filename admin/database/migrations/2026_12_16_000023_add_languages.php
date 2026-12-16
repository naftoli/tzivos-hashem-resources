<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Languages staff add themselves, the translations on their sheet, and which
 * language a file was detected as. Nothing already stored is removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('languages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->boolean('rtl')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['site_id', 'slug']);
        });

        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('language_id')->constrained()->cascadeOnDelete();
            $table->char('source_key', 40);
            $table->text('english');
            $table->text('translation')->nullable();
            $table->timestamps();
            $table->unique(['language_id', 'source_key']);
        });

        Schema::create('language_sheet_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('language_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['language_id', 'user_id']);
        });

        Schema::table('uploads', function (Blueprint $table) {
            $table->string('detected_language')->nullable();
            $table->string('language_label')->nullable();
            $table->foreignId('language_id')->nullable()->constrained('languages')->nullOnDelete();
            $table->boolean('language_staff_set')->default(false);
            $table->timestamp('language_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('uploads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('language_id');
            $table->dropColumn(['detected_language', 'language_label', 'language_staff_set', 'language_checked_at']);
        });
        Schema::dropIfExists('language_sheet_users');
        Schema::dropIfExists('translations');
        Schema::dropIfExists('languages');
    }
};
