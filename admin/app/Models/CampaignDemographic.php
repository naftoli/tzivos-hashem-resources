<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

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

    public const CLOSED = 'This cannot be changed right now.';

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'demographics' => ['nullable', 'array', 'max:'.count(self::CHOICES)],
            'demographics.*' => ['string', Rule::in(self::CHOICES)],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'demographics.array' => 'Choose a demographic from the list.',
            'demographics.max' => 'Choose a demographic from the list.',
            'demographics.*.string' => 'Choose a demographic from the list.',
            'demographics.*.in' => 'Choose a demographic from the list.',
        ];
    }

    /**
     * While the choice is greyed out, any attempt to set ticks is refused.
     * An empty list is not a change (disabled boxes are not sent).
     *
     * @param  list<mixed>  $picked
     */
    public static function refused(array $picked): bool
    {
        return ! self::editable() && $picked !== [];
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
