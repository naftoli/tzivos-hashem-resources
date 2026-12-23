<?php

namespace Tests\Feature;

use App\Models\RallyLearner;
use App\Models\User;
use App\Support\IndividualRallies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RallyPremigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_rallies_pages_open_against_the_old_grouped_weeks_without_a_500(): void
    {
        $this->groupedWeeks();
        $this->assertFalse(IndividualRallies::alreadyIndividual());

        $admin = User::factory()->create(['email' => 'hq@example.org', 'role' => 'hq_admin']);

        $this->actingAs($admin)->get(route('admin.rallies'))
            ->assertOk()
            ->assertSee('Available rallies')
            ->assertSee('ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג');
        $this->assertTrue(IndividualRallies::alreadyIndividual());
        $this->assertFalse(Schema::hasTable('rally_sichos'));

        $this->actingAs($admin)->get(route('admin.rallies.progress'))
            ->assertOk()
            ->assertSee('Teacher progress');

        $learner = RallyLearner::query()->where('email', 'ada@example.org')->firstOrFail();
        $this->actingAs($admin)->get(route('admin.rallies.learner', $learner))
            ->assertOk()
            ->assertSee('ada@example.org');
    }

    public function test_the_public_rally_list_flattens_old_grouped_weeks_instead_of_failing(): void
    {
        $this->groupedWeeks();
        config(['admin.api_token' => 'site-token']);

        $list = $this->withToken('site-token')
            ->withHeaders(['X-Resources-Email' => 'boaz@example.org', 'X-Resources-Role' => 'Base Commander'])
            ->getJson('/api/content/rallies')
            ->assertOk()
            ->json();

        $this->assertNotEmpty($list['rallies']);
        $this->assertTrue(IndividualRallies::alreadyIndividual());
        $this->assertSame('ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג', $list['rallies'][0]['title']);
    }

    private function groupedWeeks(): void
    {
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
            'rally_id' => $weekId,
            'position' => 1,
            'title' => 'ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג',
            'pages' => 9,
            'links' => json_encode([['label' => 'אידיש', 'href' => 'https://drive.google.com/file/d/1srVsvLcaHTi3TUbif4IMIMnCpl092vK6/view']], JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $learner = RallyLearner::query()->create(['email' => 'ada@example.org', 'name' => 'Ada Cohen', 'role' => 'teacher']);
        DB::table('rally_checks')->insert([
            'rally_learner_id' => $learner->id,
            'rally_id' => $weekId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
