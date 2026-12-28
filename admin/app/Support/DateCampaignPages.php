<?php

namespace App\Support;

/**
 * Date Yoma Depagra pages and the Campaign Yoma Depagra pages for the same date.
 * One Date page can match two Campaign years (10 Shevat is 5710 and 5711).
 * Files stay on the page they were added to; the matching pages show the same files.
 */
class DateCampaignPages
{
    /**
     * Date block key => Campaign block keys for that date.
     *
     * @var array<string, list<string>>
     */
    public const DATE_TO_CAMPAIGN = [
        'dYD1Kislev' => ['cyd_1kislev'],
        'dyd14Kislev' => ['cyd_14kislev'],
        'dyd19Kislev' => ['cyd_1920kislev'],
        'dYD5Teves' => ['cyd_5teves'],
        'dyd24Teves' => ['cyd_24teves'],
        'dyd10Shevat' => ['cyd_10shvat', 'cyd_10shvat-2'],
        'dyd22Shevat' => ['cyd_22shvat'],
        'dyd9Adar' => ['cyd_9adar'],
        'dyd27Adar' => ['cyd_27adar'],
        'dyd11Nissan' => ['cyd_11nissan'],
        'dyd2Iyar' => ['cyd_2iyar'],
        'dyd28Sivan' => ['cyd_28sivan'],
        'dyd18Elul' => ['cyd_18elul'],
        'dyd20Cheshvan' => ['cyd_20cheshvan'],
    ];

    /** @return list<string> the other pages that share this page's files */
    public static function counterparts(string $key): array
    {
        if (isset(self::DATE_TO_CAMPAIGN[$key])) {
            return self::DATE_TO_CAMPAIGN[$key];
        }
        foreach (self::DATE_TO_CAMPAIGN as $date => $campaign) {
            if (in_array($key, $campaign, true)) {
                return [$date];
            }
        }

        return [];
    }

    /** This page plus every counterpart, Date key first. @return list<string> */
    public static function group(string $key): array
    {
        $date = self::dateKey($key);
        if ($date === null) {
            return [$key];
        }

        return array_values(array_unique(array_merge([$date], self::DATE_TO_CAMPAIGN[$date])));
    }

    /**
     * Pages whose uploaded files show on this page: its Date / Campaign match, or the
     * Yom Tov page a Hiskashrus page was copied from.
     *
     * @return list<string>
     */
    public static function uploadKeys(string $key): array
    {
        $original = HiskashrusYomTov::originalOf($key);

        return $original === null ? self::group($key) : [$key, $original];
    }

    public static function dateKey(string $key): ?string
    {
        if (isset(self::DATE_TO_CAMPAIGN[$key])) {
            return $key;
        }
        foreach (self::DATE_TO_CAMPAIGN as $date => $campaign) {
            if (in_array($key, $campaign, true)) {
                return $date;
            }
        }

        return null;
    }

    public static function sharesFiles(string $key): bool
    {
        return self::counterparts($key) !== [];
    }

    /** Every Date and Campaign key in the map. @return list<string> */
    public static function allKeys(): array
    {
        $keys = [];
        foreach (self::DATE_TO_CAMPAIGN as $date => $campaign) {
            $keys[] = $date;
            foreach ($campaign as $one) {
                $keys[] = $one;
            }
        }

        return $keys;
    }
}
