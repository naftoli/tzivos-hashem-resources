<?php

namespace App\Console\Commands;

use App\Models\PageBlock;
use App\Support\SichosLibrary;
use Illuminate\Console\Command;

/** Run on the server: is there a PDF behind every sicha link? */
class CheckSichos extends Command
{
    protected $signature = 'sichos:check {dir? : Folder with the sichos PDFs (default: public/sichos of the site)}';

    protected $description = 'List sichos PDFs that the site links to and that are not in the sichos folder.';

    public function handle(): int
    {
        $dir = rtrim((string) ($this->argument('dir') ?: base_path('../public/sichos')), '/\\');
        if (! is_dir($dir)) {
            $this->error("No folder $dir. Give the folder: php artisan sichos:check /path/to/public/sichos");

            return self::FAILURE;
        }
        $have = array_flip(array_map('basename', glob($dir.'/*.pdf') ?: []));
        $missing = [];
        $links = $this->links();
        foreach ($links as $file => $from) {
            if (! isset($have[$file])) {
                $missing[] = [$file, implode(', ', array_slice(array_keys($from), 0, 4))];
            }
        }
        if ($missing === []) {
            $this->info(count($links).' sichos PDFs are linked, and all of them are in '.$dir.'.');

            return self::SUCCESS;
        }
        $this->table(['Missing PDF', 'Linked from'], $missing);
        $this->error(count($missing).' of '.count($links).' linked PDFs are not in '.$dir.'.');

        return self::FAILURE;
    }

    /** @return array<string, array<string, true>> file name => where it is linked */
    private function links(): array
    {
        $out = [];
        foreach (SichosLibrary::catalog()['sichos'] ?? [] as $row) {
            foreach (['yFile', 'eFile'] as $field) {
                if (($row[$field] ?? '') !== '') {
                    $out[$row[$field]]['library '.$row['yid']] = true;
                }
            }
        }
        foreach (PageBlock::query()->where('html', 'like', '%sichos/%')->get(['block_key', 'html']) as $block) {
            preg_match_all('/\shref="[^"]*\bsichos\/([^"\/?#]+\.pdf)/i', $block->html, $m);
            foreach ($m[1] as $name) {
                $out[SichosLibrary::fileName(rawurldecode(html_entity_decode($name, ENT_QUOTES)))][$block->block_key] = true;
            }
        }
        ksort($out);

        return $out;
    }
}
