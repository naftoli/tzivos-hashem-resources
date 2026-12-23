<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Support\SichosLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SichosCheckTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/sichos-check-'.uniqid();
        mkdir($this->dir);
        foreach (SichosLibrary::catalog()['sichos'] as $row) {
            foreach (['yFile', 'eFile'] as $field) {
                if (($row[$field] ?? '') !== '') {
                    touch($this->dir.'/'.$row[$field]);
                }
            }
        }
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*'));
        rmdir($this->dir);
        parent::tearDown();
    }

    private function block(string $slug, string $key, string $html): PageBlock
    {
        $site = Site::where('slug', 'resources')->firstOrFail();
        $page = Page::create([
            'site_id' => $site->id, 'slug' => $slug, 'position' => 1,
            'source_json' => '{}', 'source_sha256' => hash('sha256', '{}'),
        ]);

        return PageBlock::create(['site_id' => $site->id, 'page_id' => $page->id, 'block_key' => $key, 'position' => 0, 'html' => $html]);
    }

    public function test_it_passes_when_every_linked_pdf_is_there(): void
    {
        $this->artisan('sichos:check', ['dir' => $this->dir])->assertExitCode(0);
    }

    public function test_it_names_a_pdf_that_a_page_links_to_and_that_is_missing(): void
    {
        $this->block('date', 'someYd', '<a class="sheet" href="sichos/Toras%20Menachem%205742%20vol.%202%2C%20p.%20654-657.pdf">S</a>');

        $this->artisan('sichos:check', ['dir' => $this->dir])
            ->expectsOutputToContain('Toras Menachem 5742 vol. 2, p. 654-657.pdf')
            ->assertExitCode(1);
    }

    public function test_it_says_so_when_the_folder_is_not_there(): void
    {
        $this->artisan('sichos:check', ['dir' => $this->dir.'/nope'])->assertExitCode(1);
    }

    public function test_an_older_file_name_is_read_as_the_name_on_disk(): void
    {
        $this->assertSame('DRRTK vol 1 - p 100-102.pdf', SichosLibrary::fileName('DRRTK vol. 1, p. 100-102.pdf'));
        $this->assertSame('DRRTK vol 1 - p 100-102.pdf', SichosLibrary::fileName('DRRTK vol 1 - p 100-102.pdf'));
        $this->assertSame('Likkutei Sichos vol. 3, p. 827-830.pdf', SichosLibrary::fileName('Likkutei Sichos vol. 3, p. 823-827.pdf'));
    }

    public function test_hiskashrus_gets_the_library_card_when_its_page_was_laid_out_differently(): void
    {
        $html = '<section class="page"><div class="wrap"><div class="subgrid"><button class="sc" data-go="cX"><b>X</b></button></div><p>Edited</p></div></section>';
        $next = SichosLibrary::hiskashrusHtml($html);

        $this->assertStringContainsString('<b>X</b></button>'.SichosLibrary::HISKASHRUS_CARD.'</div><p>Edited</p>', $next);
        $this->assertSame($next, SichosLibrary::hiskashrusHtml($next));
    }

    public function test_the_refresh_migration_can_run_again(): void
    {
        $migration = require database_path('migrations/2026_12_23_000032_refresh_file_cards.php');
        $block = $this->block('date', 'box-abc123', '<div class="boxfiles"><a class="boxfile" data-upload="999" href="https://example.com/a.pdf"><b>A</b></a></div>');
        $migration->up();
        $once = $block->fresh()->html;
        $migration->up();

        $this->assertStringContainsString('cardimg', $once);
        $this->assertSame($once, $block->fresh()->html);
    }
}
