<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** On a phone, Dashboard tiles sit two compact boxes to a row. Desktop CSS stays as it was. */
class DashboardPhoneTilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
    }

    protected function tearDown(): void
    {
        CurrentSite::forget();
        parent::tearDown();
    }

    public function test_dashboard_keeps_the_desktop_tile_grid_and_adds_a_phone_two_column_grid(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        $html = (string) $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('.tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 20px; }', $html);
        $this->assertStringContainsString('@media (max-width: 640px)', $html);
        $this->assertStringContainsString('.tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }', $html);
        $this->assertStringContainsString('.tile { display: flex; flex-direction: column; min-width: 0; min-height: 136px; padding: 14px 12px 12px; border-radius: 12px; }', $html);
    }
}
