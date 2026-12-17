<?php

namespace Tests\Feature;

use App\Support\Hachayol\PdfTools;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use ReflectionMethod;
use Tests\TestCase;

/** Page pictures from a Hachayol PDF are rendered sharp, and preview thumbs stay small. */
class PdfToolsPicturesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        PdfTools::forget();
        $this->dir = storage_path('app/pdf-tools-test-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        PdfTools::forget();
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_page_pictures_are_1600px_wide_jpegs_at_quality_90(): void
    {
        $this->assertSame(1600, PdfTools::PICTURE_WIDTH);

        $width = (new ReflectionMethod(PdfTools::class, 'pictures'))->getParameters()[4]->getDefaultValue();
        $this->assertSame(PdfTools::PICTURE_WIDTH, $width);

        $cmds = $this->renderWithPdftoppm();

        $this->assertSame([
            ['pdftoppm', '-jpeg', '-jpegopt', 'quality=90', '-f', '2', '-l', '2', '-scale-to-x', '1600', '-scale-to-y', '-1', '-singlefile', $this->pdf(), $this->dir.'/p2'],
            ['pdftoppm', '-jpeg', '-jpegopt', 'quality=90', '-f', '3', '-l', '3', '-scale-to-x', '1600', '-scale-to-y', '-1', '-singlefile', $this->pdf(), $this->dir.'/p3'],
        ], $cmds);
        $this->assertFileExists($this->dir.'/p2.jpg');
        $this->assertFileExists($this->dir.'/p3.jpg');
    }

    public function test_imagemagick_renders_at_density_220_before_resizing_to_1600(): void
    {
        $cmds = $this->renderWithMagick();

        $this->assertSame([
            ['magick', '-density', '220', $this->pdf().'[1]', '-background', 'white', '-flatten', '-resize', '1600x', '-quality', '90', $this->dir.'/p2.jpg'],
            ['magick', '-density', '220', $this->pdf().'[2]', '-background', 'white', '-flatten', '-resize', '1600x', '-quality', '90', $this->dir.'/p3.jpg'],
        ], $cmds);
    }

    public function test_a_caller_can_still_ask_for_a_220px_preview_thumbnail(): void
    {
        $cmds = $this->renderWithPdftoppm(220);

        $this->assertSame('220', $cmds[0][array_search('-scale-to-x', $cmds[0], true) + 1]);
        $this->assertSame('quality=90', $cmds[0][array_search('-jpegopt', $cmds[0], true) + 1]);
        $this->assertNotContains('1600', $cmds[0]);

        $magick = $this->renderWithMagick(220);
        $this->assertSame('220', $magick[0][array_search('-density', $magick[0], true) + 1]);
        $this->assertSame('220x', $magick[0][array_search('-resize', $magick[0], true) + 1]);
        $this->assertSame('90', $magick[0][array_search('-quality', $magick[0], true) + 1]);
    }

    public function test_published_pages_use_the_sharp_default_and_admin_thumbs_pass_220(): void
    {
        $site = (string) file_get_contents(app_path('Support/Hachayol/HachayolSite.php'));
        $this->assertStringContainsString("PdfTools::pictures(\$pdf, \$first, \$last, \$tmp.'/'.\$i);", $site);

        $controller = (string) file_get_contents(app_path('Http/Controllers/Admin/HachayolImportController.php'));
        $this->assertStringContainsString("PdfTools::pictures(\$pdf, \$p, \$p, \$dir.'/'.\$id.'-thumbs', 220);", $controller);
    }

    /** @return list<list<string>> */
    private function renderWithPdftoppm(?int $width = null): array
    {
        $cmds = [];
        Process::fake(function (PendingProcess $process) use (&$cmds) {
            $cmd = array_map(strval(...), $process->command);
            if (($cmd[1] ?? '') === '-v') {
                return Process::result(errorOutput: 'pdftoppm version 24.02.0');
            }
            $cmds[] = $cmd;
            file_put_contents($cmd[array_key_last($cmd)].'.jpg', 'jpeg');

            return Process::result();
        });

        $args = [$this->pdf(), 2, 3, $this->dir];
        if ($width !== null) {
            $args[] = $width;
        }
        PdfTools::pictures(...$args);
        PdfTools::forget();

        return $cmds;
    }

    /** @return list<list<string>> */
    private function renderWithMagick(?int $width = null): array
    {
        PdfTools::forget();
        $cmds = [];
        Process::fake(function (PendingProcess $process) use (&$cmds) {
            $cmd = array_map(strval(...), $process->command);
            $bin = basename($cmd[0] ?? '');
            if ($bin === 'pdftoppm') {
                return Process::result(errorOutput: 'not found', exitCode: 127);
            }
            if (in_array('-version', $cmd, true)) {
                return Process::result(output: 'Version: ImageMagick 7.1.1');
            }
            $cmds[] = $cmd;
            file_put_contents($cmd[array_key_last($cmd)], 'jpeg');

            return Process::result();
        });

        $args = [$this->pdf(), 2, 3, $this->dir];
        if ($width !== null) {
            $args[] = $width;
        }
        PdfTools::pictures(...$args);
        PdfTools::forget();

        return $cmds;
    }

    private function pdf(): string
    {
        return $this->dir.'/issue.pdf';
    }
}
