<?php

namespace App\Support;

use App\Models\PageBlock;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** The ladder on the Promotions page: the children's 14 ranks only, from 5★ General down. */
class PromotionsLadder
{
    private const REMOVED = [
        'Commander-in-Chief — the Rebbe',
        'General of the Armies — the Director',
        'Marshal General',
        'Grand Marshal',
        'Field Marshal',
    ];

    private const FOUR_STAR = '<div class="r"><div class="i">13</div><b>4★ General</b><span></span></div>';

    private const FIVE_STAR = '<div class="r"><div class="i">14</div><b>5★ General</b><span></span></div>';

    /** Changes only these rows and the count, so other edits made in the admin stay. */
    public static function html(string $html): string
    {
        $names = implode('|', array_map(fn (string $name) => preg_quote($name, '~'), self::REMOVED));
        $html = preg_replace('~<div class="r (?:top|cmd)"><div class="i">—</div><b>(?:'.$names.')</b><span[^>]*>[^<]*</span></div>~u', '', $html) ?? $html;

        if (! str_contains($html, '5★ General') && str_contains($html, self::FOUR_STAR)) {
            $html = str_replace(self::FOUR_STAR, self::FIVE_STAR.self::FOUR_STAR, $html);
            $html = str_replace('ladder — 13 ranks', 'ladder — 14 ranks', $html);
        }

        return $html;
    }

    /** Live databases that already imported the Promotions page. Never throws. */
    public static function patchStoredPages(): void
    {
        try {
            if (! Schema::hasTable('page_blocks')) {
                return;
            }
            PageBlock::query()->where('block_key', 'promotions')->eachById(function (PageBlock $block) {
                $next = self::html($block->html);
                if ($next !== $block->html) {
                    $block->update(['html' => $next]);
                }
            });
        } catch (Throwable $e) {
            report($e);
        }
    }
}
