<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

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
            self::createTable();
            self::ensureChecksTable();

            return;
        }
        if (self::alreadyIndividual()) {
            self::ensureIndividualColumns();
            self::fillMissingDates();
            self::ensureChecksTable();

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
        try {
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
                        'title' => (string) ($week->title ?? $week->week_label ?? 'Rally'),
                        'pages' => $week->pages ?? null,
                        'links' => $week->links ?? '[]',
                        'position' => 1,
                    ]];
                }
                if (! empty($week->is_current)) {
                    $usedWeek++;
                }
                foreach ($group as $sicha) {
                    $parsed = RallyDates::fromTitle((string) $sicha->title);
                    $id = DB::table('rallies')->insertGetId([
                        'position' => 0,
                        'title' => self::clip($parsed['title'], 255),
                        'hebrew_date' => self::clip($parsed['hebrew_date'], 255) ?: null,
                        'hebrew_year' => self::clip($parsed['hebrew_year'], 255) ?: null,
                        'hebrew_month' => $parsed['hebrew_month'],
                        'hebrew_day' => $parsed['hebrew_day'],
                        'hebrew_year_num' => $parsed['hebrew_year_num'],
                        'sort_key' => $parsed['sort_key'],
                        'pages' => $sicha->pages,
                        'links' => self::linksJson($sicha->links ?? '[]'),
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

            self::ensureLearnersTable();
            self::ensureChecksTable();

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
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    /**
     * Live servers can pull the new code before `php artisan migrate --force`.
     * Flatten the old grouped weeks when needed, and never throw to the caller.
     * Everything that reads or changes the rallies calls this first, so a scheduled rally whose date has come is current by then.
     */
    public static function ensureReady(): bool
    {
        try {
            if (! Schema::hasTable('rallies')) {
                self::createTable();
            } elseif (! self::alreadyIndividual()) {
                if (Schema::hasTable('rally_sichos') || Schema::hasColumn('rallies', 'week_label')) {
                    self::migrate();
                } else {
                    self::ensureIndividualColumns();
                }
            } else {
                self::ensureIndividualColumns();
            }

            if (! self::alreadyIndividual()) {
                return false;
            }

            self::fillMissingDates();
            self::ensureLearnersTable();
            self::ensureChecksTable();
            RallyPages::patchStoredPages();
            RallySchedule::applyDue();

            return true;
        } catch (Throwable $e) {
            report($e);
            try {
                Schema::enableForeignKeyConstraints();
            } catch (Throwable) {
            }

            return self::alreadyIndividual();
        }
    }

    public static function alreadyIndividual(): bool
    {
        return Schema::hasTable('rallies')
            && Schema::hasColumn('rallies', 'title')
            && Schema::hasColumn('rallies', 'sort_key')
            && Schema::hasColumn('rallies', 'hebrew_year')
            && Schema::hasColumn('rallies', 'used_week')
            && Schema::hasColumn('rallies', 'used_at')
            && ! Schema::hasTable('rally_sichos');
    }

    public static function createTable(): void
    {
        if (Schema::hasTable('rallies')) {
            return;
        }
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
            $table->date('goes_live_on')->nullable()->unique();
            $table->timestamps();
        });
    }

    public static function fillMissingDates(): void
    {
        if (! Schema::hasColumn('rallies', 'title') || ! Schema::hasColumn('rallies', 'sort_key')) {
            return;
        }
        $rows = DB::table('rallies')->get();
        foreach ($rows as $row) {
            if ((string) $row->hebrew_date !== '' && (string) $row->hebrew_year !== '' && (int) $row->sort_key > 0) {
                continue;
            }
            $parsed = RallyDates::fromTitle((string) $row->title);
            DB::table('rallies')->where('id', $row->id)->update([
                'hebrew_date' => self::clip($parsed['hebrew_date'], 255) ?: null,
                'hebrew_year' => self::clip($parsed['hebrew_year'], 255) ?: null,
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
        if (! Schema::hasColumn('rallies', 'sort_key')) {
            return;
        }
        $rows = DB::table('rallies')->orderBy('sort_key')->orderBy('id')->get(['id']);
        $position = 1;
        foreach ($rows as $row) {
            DB::table('rallies')->where('id', $row->id)->update(['position' => $position++]);
        }
    }

    private static function ensureIndividualColumns(): void
    {
        if (! Schema::hasTable('rallies')) {
            return;
        }
        $needed = ['title', 'hebrew_year', 'hebrew_month', 'hebrew_day', 'hebrew_year_num', 'sort_key', 'pages', 'links', 'used_at', 'used_week', 'goes_live_on'];
        $missing = false;
        foreach ($needed as $column) {
            if (! Schema::hasColumn('rallies', $column)) {
                $missing = true;
                break;
            }
        }
        if (! $missing) {
            return;
        }
        Schema::table('rallies', function ($table) {
            if (! Schema::hasColumn('rallies', 'title')) {
                $table->string('title')->nullable();
            }
            if (! Schema::hasColumn('rallies', 'hebrew_year')) {
                $table->string('hebrew_year')->nullable();
            }
            if (! Schema::hasColumn('rallies', 'hebrew_month')) {
                $table->unsignedTinyInteger('hebrew_month')->default(99);
            }
            if (! Schema::hasColumn('rallies', 'hebrew_day')) {
                $table->unsignedTinyInteger('hebrew_day')->default(0);
            }
            if (! Schema::hasColumn('rallies', 'hebrew_year_num')) {
                $table->unsignedSmallInteger('hebrew_year_num')->default(0);
            }
            if (! Schema::hasColumn('rallies', 'sort_key')) {
                $table->unsignedInteger('sort_key')->default(0);
            }
            if (! Schema::hasColumn('rallies', 'pages')) {
                $table->unsignedSmallInteger('pages')->nullable();
            }
            if (! Schema::hasColumn('rallies', 'links')) {
                $table->json('links')->nullable();
            }
            if (! Schema::hasColumn('rallies', 'used_at')) {
                $table->timestamp('used_at')->nullable();
            }
            if (! Schema::hasColumn('rallies', 'used_week')) {
                $table->unsignedInteger('used_week')->nullable();
            }
            if (! Schema::hasColumn('rallies', 'goes_live_on')) {
                $table->date('goes_live_on')->nullable()->unique();
            }
        });
    }

    private static function ensureLearnersTable(): void
    {
        if (Schema::hasTable('rally_learners')) {
            return;
        }
        Schema::create('rally_learners', function ($table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->string('mashpia_role')->nullable();
            $table->string('role')->nullable();
            $table->timestamps();
        });
    }

    private static function ensureChecksTable(): void
    {
        if (Schema::hasTable('rally_checks') || ! Schema::hasTable('rally_learners') || ! Schema::hasTable('rallies')) {
            return;
        }
        Schema::create('rally_checks', function ($table) {
            $table->id();
            $table->foreignId('rally_learner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rally_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['rally_learner_id', 'rally_id']);
        });
    }

    private static function linksJson(mixed $links): string
    {
        if (is_array($links)) {
            $encoded = json_encode($links, JSON_UNESCAPED_UNICODE);

            return is_string($encoded) ? $encoded : '[]';
        }
        if (is_string($links) && $links !== '') {
            json_decode($links);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $links;
            }
        }

        return '[]';
    }

    private static function clip(string $value, int $max): string
    {
        return mb_strlen($value) > $max ? mb_substr($value, 0, $max) : $value;
    }
}
