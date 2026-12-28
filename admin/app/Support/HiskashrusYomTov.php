<?php

namespace App\Support;

use App\Models\PageBlock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The four series under Hiskashrus › Sicha - Yom Tov. Each has its own page, and
 * its own copy of every issue page, taken from a tab of the Yom Tov page. The
 * Yom Tov page keeps its own. Pictures and PDFs are the same files, not copies.
 */
class HiskashrusYomTov
{
    public const HISKASHRUS = 'cHiskashrus';

    public const YOM_TOV = 'cYomTov';

    /** Page key => name on Hiskashrus, tab on the Yom Tov page, and the tab's name there when it is not the same. */
    public const SERIES = [
        'hkT5' => ['name' => 'Fly With Me', 'tab' => 'ytg3'],
        'hkT6' => ['name' => 'Living with the Yom Tov', 'tab' => 'ytg2', 'was' => 'Yom Tov Seasons'],
        'hkT7' => ['name' => "Sender's Adventures", 'tab' => 'ytg5'],
        'hkT8' => ['name' => "Esty's Entries", 'tab' => 'ytg4'],
    ];

    /** yt08578shoftimpdf => hkyt08578shoftimpdf. The same rule is in src/lib/featureSichosMap.ts. */
    private const COPY_PREFIX = 'hk';

    /** The Yom Tov page this one was copied from, or null when it is not a copy. */
    public static function originalOf(string $key): ?string
    {
        return preg_match('/^'.self::COPY_PREFIX.'(yt\d\w*)$/', $key, $m) ? $m[1] : null;
    }

    /** Cards that opened a tab of the Yom Tov page open the series' own page. Nothing else on the card changes. */
    public static function relink(string $html): string
    {
        foreach (self::SERIES as $key => $series) {
            $html = str_replace('data-go="'.self::YOM_TOV.'?tab='.$series['tab'].'"', 'data-go="'.$key.'"', $html);
        }

        return $html;
    }

    /**
     * One series page and its issue pages.
     *
     * @param  array<string, string>  $pages  block key => html of cHiskashrus, cYomTov, and the issue pages
     * @return array<string, string> new block key => html. Empty when the Yom Tov page does not have that tab.
     */
    public static function copies(string $series, array $pages): array
    {
        $cards = self::cards($pages[self::YOM_TOV] ?? '', self::SERIES[$series]['tab']);
        if ($cards === null) {
            return [];
        }
        $parent = $pages[self::HISKASHRUS] ?? '';
        $parentName = PageHeading::fromHtml($parent, 'Hiskashrus');
        $name = self::SERIES[$series]['name'];
        $crumb = PageCrumb::bar($parent, self::HISKASHRUS, $parentName, $name);

        preg_match_all('/\sdata-go="(yt\d\w*)"/', $cards, $issues);
        $cards = preg_replace('/(\sdata-go=")(yt\d\w*")/', '$1'.self::COPY_PREFIX.'$2', $cards);
        $cards = str_replace('class="card mvcard" data-mv="', 'class="card hkcard" data-hk="', $cards);
        $out = [$series => PageSection::page($series, $crumb, $parentName, $name, '', '<div class="cards">'.self::rename($cards, $series).'</div>')];

        foreach (array_unique($issues[1]) as $issue) {
            if (isset($pages[$issue])) {
                $html = str_replace('data-page="'.$issue.'"', 'data-page="'.self::COPY_PREFIX.$issue.'"', $pages[$issue]);
                $html = preg_replace_callback('/<div class="crumb"><div class="wrap">.*?<\/div><\/div>/s', fn () => $crumb, $html, 1);
                $out[self::COPY_PREFIX.$issue] = self::rename($html, $series);
            }
        }

        return $out;
    }

    /**
     * Live databases that already imported the pages. The copies are made from the stored pages, so
     * they have what staff changed there. A card staff removed stays off, and a page that is already
     * there is not written again.
     */
    public static function patchStoredPages(): void
    {
        if (! Schema::hasTable('page_blocks') || ! Schema::hasColumn('page_blocks', 'html')) {
            return;
        }
        DB::transaction(function () {
            foreach (DB::table('page_blocks')->where('block_key', self::HISKASHRUS)->get() as $hiskashrus) {
                $html = self::relink((string) $hiskashrus->html);
                if ($html !== $hiskashrus->html) {
                    DB::table('page_blocks')->where('id', $hiskashrus->id)->update(['html' => $html, 'updated_at' => now()]);
                }
                self::storeCopies((int) $hiskashrus->page_id, $html);
            }
        });
    }

    private static function storeCopies(int $pageId, string $hiskashrus): void
    {
        $stored = PageBlock::query()->where('page_id', $pageId)
            ->where(fn ($q) => $q->whereIn('block_key', [self::HISKASHRUS, self::YOM_TOV, ...array_keys(self::SERIES)])
                ->orWhere('block_key', 'like', 'yt%')
                ->orWhere('block_key', 'like', self::COPY_PREFIX.'yt%'))
            ->get()->keyBy('block_key');
        $pages = $stored->map(fn (PageBlock $block) => $block->html)->all();
        $position = (int) PageBlock::query()->where('page_id', $pageId)->max('position');
        foreach (self::SERIES as $series => $about) {
            if (! str_contains($hiskashrus, 'data-go="'.$series.'"')) {
                continue;
            }
            foreach (self::copies($series, $pages) as $key => $html) {
                if ($stored->has($key)) {
                    continue;
                }
                $from = $stored[self::originalOf($key) ?? self::YOM_TOV];
                $copy = PageBlock::query()->create([
                    'site_id' => $from->site_id,
                    'page_id' => $pageId,
                    'block_key' => $key,
                    'position' => ++$position,
                    'html' => $html,
                    'edited_at' => $from->edited_at,   // an import does not write over staff changes here either
                    'edited_by' => $from->edited_by,
                ]);
                self::copyFileRules($from, $copy);
            }
        }
    }

    /** A picture or PDF that was hidden, or limited to some levels, is the same on the copy. */
    private static function copyFileRules(PageBlock $from, PageBlock $to): void
    {
        $refs = array_column(PageFiles::list($to->html), 'ref');
        foreach ($from->fileRules()->whereIn('ref', $refs)->get() as $rule) {
            $copy = $rule->replicate();
            $copy->page_block_id = $to->id;
            $copy->save();
        }
    }

    /** What is inside one tab of the Yom Tov page, or null when it is not there. */
    private static function cards(string $html, string $tab): ?string
    {
        foreach (HtmlGrid::grids($html, 'mvgrid', 'mvcard') as $grid) {
            if (preg_match('/\sid="'.$tab.'"/', $grid['attrs'])) {
                return trim(substr($html, $grid['open'], $grid['close'] - $grid['open']));
            }
        }

        return null;
    }

    /** The label on a card or an issue has the name the series has on Hiskashrus. */
    private static function rename(string $html, string $series): string
    {
        $was = self::SERIES[$series]['was'] ?? null;

        return $was === null ? $html : preg_replace(
            '/(<span class="ribbon[^"]*">)'.preg_quote($was, '/').'(<\/span>)/',
            '${1}'.self::SERIES[$series]['name'].'${2}',
            $html
        );
    }
}
