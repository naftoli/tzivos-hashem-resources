<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turns the old 50 grouped weeks into one row per sicha.
 * Safe to run twice. Existing teacher checks on a week are copied onto every
 * sicha that belonged to that week.
 */
class IndividualRallies
{
    public static function migrate(): void
    {
        if (! Schema::hasTable('rallies')) {
            return;
        }
        if (self::alreadyIndividual()) {
            self::fillMissingDates();

            return;
        }

        $now = now();
        $weeks = DB::table('rallies')->orderBy('position')->orderBy('id')->get();
        $sichos = Schema::hasTable('rally_sichos')
            ? DB::table('rally_sichos')->orderBy('rally_id')->orderBy('position')->orderBy('id')->get()
            : collect();
        $checks = Schema::hasTable('rally_checks') ? DB::table('rally_checks')->get() : collect();

        $byWeek = [];
        foreach ($sichos as $sicha) {
            $byWeek[$sicha->rally_id][] = $sicha;
        }

        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('rally_checks');
        Schema::dropIfExists('rally_sichos');
        Schema::dropIfExists('rallies');
        self::createTable();

        $map = [];
        $currentNewId = null;
        $usedWeek = 0;
        foreach ($weeks as $week) {
            $group = $byWeek[$week->id] ?? [];
            if ($group === []) {
                $group = [(object) [
                    'title' => (string) ($week->week_label ?? 'Rally'),
                    'pages' => null,
                    'links' => '[]',
                    'position' => 1,
                ]];
            }
            if (! empty($week->is_current)) {
                $usedWeek++;
            }
            foreach ($group as $sicha) {
                $parsed = RallyDates::fromTitle((string) $sicha->title);
                $links = $sicha->links;
                if (is_array($links)) {
                    $links = json_encode($links, JSON_UNESCAPED_UNICODE);
                }
                $id = DB::table('rallies')->insertGetId([
                    'position' => 0,
                    'title' => $parsed['title'],
                    'hebrew_date' => $parsed['hebrew_date'],
                    'hebrew_year' => $parsed['hebrew_year'],
                    'hebrew_month' => $parsed['hebrew_month'],
                    'hebrew_day' => $parsed['hebrew_day'],
                    'hebrew_year_num' => $parsed['hebrew_year_num'],
                    'sort_key' => $parsed['sort_key'],
                    'pages' => $sicha->pages,
                    'links' => $links ?: '[]',
                    'is_current' => false,
                    'used_at' => ! empty($week->is_current) ? $now : null,
                    'used_week' => ! empty($week->is_current) ? $usedWeek : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $map[$week->id][] = $id;
                if (! empty($week->is_current) && $currentNewId === null) {
                    $currentNewId = $id;
                }
            }
        }

        self::renumber();
        if ($currentNewId !== null) {
            DB::table('rallies')->where('id', $currentNewId)->update(['is_current' => true]);
        }

        Schema::create('rally_checks', function ($table) {
            $table->id();
            $table->foreignId('rally_learner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rally_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['rally_learner_id', 'rally_id']);
        });

        foreach ($checks as $check) {
            foreach ($map[$check->rally_id] ?? [] as $rallyId) {
                DB::table('rally_checks')->insertOrIgnore([
                    'rally_learner_id' => $check->rally_learner_id,
                    'rally_id' => $rallyId,
                    'created_at' => $check->created_at ?? $now,
                    'updated_at' => $check->updated_at ?? $now,
                ]);
            }
        }

        Schema::enableForeignKeyConstraints();
    }

    public static function alreadyIndividual(): bool
    {
        return Schema::hasTable('rallies')
            && Schema::hasColumn('rallies', 'title')
            && ! Schema::hasTable('rally_sichos');
    }

    public static function createTable(): void
    {
        Schema::create('rallies', function ($table) {
            $table->id();
            $table->unsignedInteger('position');
            $table->string('title');
            $table->string('hebrew_date')->nullable();
            $table->string('hebrew_year')->nullable();
            $table->unsignedTinyInteger('hebrew_month')->default(99);
            $table->unsignedTinyInteger('hebrew_day')->default(0);
            $table->unsignedSmallInteger('hebrew_year_num')->default(0);
            $table->unsignedInteger('sort_key')->default(0);
            $table->unsignedSmallInteger('pages')->nullable();
            $table->json('links');
            $table->boolean('is_current')->default(false);
            $table->timestamp('used_at')->nullable();
            $table->unsignedInteger('used_week')->nullable();
            $table->timestamps();
        });
    }

    public static function fillMissingDates(): void
    {
        if (! Schema::hasColumn('rallies', 'title')) {
            return;
        }
        $rows = DB::table('rallies')->get();
        foreach ($rows as $row) {
            if ((string) $row->hebrew_date !== '' && (string) $row->hebrew_year !== '' && (int) $row->sort_key > 0) {
                continue;
            }
            $parsed = RallyDates::fromTitle((string) $row->title);
            DB::table('rallies')->where('id', $row->id)->update([
                'hebrew_date' => $parsed['hebrew_date'],
                'hebrew_year' => $parsed['hebrew_year'],
                'hebrew_month' => $parsed['hebrew_month'],
                'hebrew_day' => $parsed['hebrew_day'],
                'hebrew_year_num' => $parsed['hebrew_year_num'],
                'sort_key' => $parsed['sort_key'],
            ]);
        }
        self::renumber();
    }

    public static function renumber(): void
    {
        $rows = DB::table('rallies')->orderBy('sort_key')->orderBy('id')->get(['id']);
        $position = 1;
        foreach ($rows as $row) {
            DB::table('rallies')->where('id', $row->id)->update(['position' => $position++]);
        }
    }
}
