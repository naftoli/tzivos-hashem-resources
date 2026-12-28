<?php

namespace Tests\Feature;

use App\Models\Rally;
use App\Models\RallyCheck;
use App\Models\RallyLearner;
use App\Support\IndividualRallies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RallyHebrewDateMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_flattening_keeps_every_sicha_and_copies_week_checks_onto_those_sichos(): void
    {
        $this->assertSame(127, Rally::query()->count());
        $this->assertTrue(IndividualRallies::alreadyIndividual());

        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('rally_checks');
        Schema::dropIfExists('rallies');
        Schema::create('rallies', function ($table) {
            $table->id();
            $table->unsignedInteger('position');
            $table->string('week_label');
            $table->string('parsha')->nullable();
            $table->string('hebrew_date')->nullable();
            $table->boolean('is_current')->default(false);
            $table->timestamps();
        });
        Schema::create('rally_sichos', function ($table) {
            $table->id();
            $table->foreignId('rally_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('title');
            $table->unsignedSmallInteger('pages')->nullable();
            $table->json('links');
            $table->timestamps();
        });
        Schema::create('rally_checks', function ($table) {
            $table->id();
            $table->foreignId('rally_learner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rally_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['rally_learner_id', 'rally_id']);
        });
        Schema::enableForeignKeyConstraints();

        $now = now();
        $weekId = DB::table('rallies')->insertGetId([
            'position' => 1,
            'week_label' => 'Week 1',
            'parsha' => 'פ\' וילך',
            'hebrew_date' => 'ח\' תשרי ה\'תשפ"ז',
            'is_current' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('rally_sichos')->insert([
            [
                'rally_id' => $weekId,
                'position' => 1,
                'title' => 'ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג',
                'pages' => 9,
                'links' => json_encode([['label' => 'אידיש', 'href' => 'https://drive.google.com/file/d/1srVsvLcaHTi3TUbif4IMIMnCpl092vK6/view']], JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'rally_id' => $weekId,
                'position' => 2,
                'title' => 'ה\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשד"מ',
                'pages' => 9,
                'links' => json_encode([['label' => 'אידיש', 'href' => 'https://drive.google.com/file/d/1BxT70Q8JTJDT-f8LTTj4_9-usUvMZrth/view']], JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
        $learner = RallyLearner::query()->create(['email' => 'ada@example.org', 'name' => 'Ada Cohen', 'role' => 'teacher']);
        DB::table('rally_checks')->insert([
            'rally_learner_id' => $learner->id,
            'rally_id' => $weekId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        IndividualRallies::migrate();
        IndividualRallies::migrate();

        $this->assertSame(2, Rally::query()->count());
        $this->assertFalse(Schema::hasTable('rally_sichos'));
        $this->assertSame(1, Rally::query()->where('is_current', true)->count());
        $this->assertSame(2, Rally::query()->whereNotNull('used_at')->count());
        $this->assertSame('ד\' תשרי', Rally::query()->where('title', 'ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג')->value('hebrew_date'));
        $this->assertSame('תשמ"ג', Rally::query()->where('title', 'ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג')->value('hebrew_year'));
        $this->assertSame(2, RallyCheck::query()->where('rally_learner_id', $learner->id)->count());
        $this->assertSame(
            'https://drive.google.com/file/d/1srVsvLcaHTi3TUbif4IMIMnCpl092vK6/view',
            Rally::query()->where('title', 'ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג')->firstOrFail()->links[0]['href'],
        );
    }
}
