<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Mission types ticked for one campaign or sub-campaign, keyed by its card (data-go). */
class CampaignDemographic extends Model
{
    /** The only mission types. There is no way to add another. */
    public const CHOICES = [
        'Release Time',
        'Hebrew school',
        'Day School',
        'Frum',
        'Sefardi',
        'Heimishe',
        'Chabad',
    ];

    /** False while the Library choice is greyed out. config admin.campaign_demographics_editable turns it back on. */
    public static function editable(): bool
    {
        return (bool) config('admin.campaign_demographics_editable');
    }

    protected $fillable = ['site_id', 'campaign_key', 'demographics', 'updated_by'];

    protected $casts = ['demographics' => 'array'];

    /**
     * The ticked names, in the order shown on Library. Unknown names are refused.
     *
     * @param  list<mixed>  $picked
     * @return list<string>
     */
    public static function chosen(array $picked): array
    {
        foreach ($picked as $name) {
            if (! is_string($name) || ! in_array($name, self::CHOICES, true)) {
                throw new \InvalidArgumentException('Choose a demographic from the list.');
            }
        }

        return array_values(array_filter(
            self::CHOICES,
            fn (string $choice) => in_array($choice, $picked, true),
        ));
    }

    /** @param  list<mixed>  $picked */
    public static function put(int $siteId, string $campaignKey, array $picked, ?int $userId): void
    {
        $chosen = self::chosen($picked);
        $where = ['site_id' => $siteId, 'campaign_key' => $campaignKey];
        if ($chosen === []) {
            static::query()->where($where)->delete();

            return;
        }
        static::query()->updateOrCreate($where, [
            'demographics' => $chosen,
            'updated_by' => $userId,
        ]);
    }
}
