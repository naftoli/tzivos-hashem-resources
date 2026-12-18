<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The teachers' rally checklist. Weeks and sichos are copied from the Project
 * Rallies list (berel.me/rallies). Nothing is marked as the current week.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rallies', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('position');
            $table->string('week_label');
            $table->string('parsha')->nullable();
            $table->string('hebrew_date')->nullable();
            $table->boolean('is_current')->default(false);
            $table->timestamps();
        });

        Schema::create('rally_sichos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rally_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('title');
            $table->unsignedSmallInteger('pages')->nullable();
            $table->json('links');
            $table->timestamps();
        });

        Schema::create('rally_learners', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->string('mashpia_role')->nullable();
            $table->string('role')->nullable();
            $table->timestamps();
        });

        Schema::create('rally_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rally_learner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rally_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['rally_learner_id', 'rally_id']);
        });

        $path = database_path('data/rallies.json');
        $rows = json_decode((string) file_get_contents($path), true);
        $now = now();
        foreach ($rows as $rally) {
            $id = DB::table('rallies')->insertGetId([
                'position' => $rally['position'],
                'week_label' => $rally['week_label'],
                'parsha' => $rally['parsha'],
                'hebrew_date' => $rally['hebrew_date'],
                'is_current' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach ($rally['sichos'] as $sicha) {
                DB::table('rally_sichos')->insert([
                    'rally_id' => $id,
                    'position' => $sicha['position'],
                    'title' => $sicha['title'],
                    'pages' => $sicha['pages'],
                    'links' => json_encode($sicha['links'], JSON_UNESCAPED_UNICODE),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rally_checks');
        Schema::dropIfExists('rally_learners');
        Schema::dropIfExists('rally_sichos');
        Schema::dropIfExists('rallies');
    }
};
