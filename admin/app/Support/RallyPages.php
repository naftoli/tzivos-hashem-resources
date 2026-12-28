<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Puts the teachers' Rallies card on Campaign and on Hiskashrus. */
class RallyPages
{
    public const CAMPAIGN_CARD = '<button class="campcard" data-go="rally-week" style="--c:var(--gold)"><span class="cc-emb"><img class="emb-img" alt="" src="/resources/assets/img/7b5f36a5d9119965.png"></span><span class="cc-body"><span class="cc-name">Rallies</span><span class="cc-desc">Rally of the Week</span></span></button>';

    public const HISKASHRUS_CARD = '<button class="sc" data-go="rally-week"><b>Rallies</b><span>Rally of the Week</span></button>';

    public static function campaignHtml(string $html): string
    {
        if (str_contains($html, 'data-go="rally-week"')) {
            return $html;
        }
        $needle = '</div></div></div></section>';
        $pos = strrpos($html, $needle);
        if ($pos === false) {
            return $html;
        }

        return substr($html, 0, $pos).self::CAMPAIGN_CARD.substr($html, $pos);
    }

    public static function hiskashrusHtml(string $html): string
    {
        if (str_contains($html, 'data-go="rally-week"')) {
            return $html;
        }
        $needle = '</div></div></div></section>';
        $pos = strrpos($html, $needle);
        if ($pos === false) {
            return $html;
        }

        return substr($html, 0, $pos).self::HISKASHRUS_CARD.substr($html, $pos);
    }

    /** Live databases that already imported the Campaign pages. Never throws. */
    public static function patchStoredPages(): void
    {
        try {
            if (! Schema::hasTable('page_blocks') || ! Schema::hasColumn('page_blocks', 'html')) {
                return;
            }
            self::patchBlock('campaign', fn (string $html) => self::campaignHtml($html));
            self::patchBlock('cHiskashrus', fn (string $html) => self::hiskashrusHtml($html));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @param  callable(string): string  $rewrite */
    private static function patchBlock(string $key, callable $rewrite): void
    {
        $blocks = DB::table('page_blocks')->where('block_key', $key)->get();
        foreach ($blocks as $block) {
            $html = is_string($block->html ?? null) ? $block->html : (string) ($block->html ?? '');
            $next = $rewrite($html);
            if ($next !== $html) {
                $update = ['html' => $next];
                if (Schema::hasColumn('page_blocks', 'updated_at')) {
                    $update['updated_at'] = now();
                }
                DB::table('page_blocks')->where('id', $block->id)->update($update);
            }
        }
    }
}
