<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A sign-in or access attempt on the Resources site or the admin site. */
class LoginLog extends Model
{
    public const UPDATED_AT = null;

    /** How long one Resources site visit stays a single row. */
    public const WINDOW_MINUTES = 30;

    public const TARGET_RESOURCES = 'resources_site';

    public const TARGET_ADMIN = 'admin_site';

    public const ALLOWED = 'allowed';

    public const DENIED = 'denied';

    public const TARGETS = [
        self::TARGET_RESOURCES => 'Resources site',
        self::TARGET_ADMIN => 'Admin site',
    ];

    public const STATUSES = [
        self::ALLOWED => 'Got in',
        self::DENIED => 'Denied',
    ];

    protected $fillable = [
        'name', 'email', 'mashpia_role', 'site_role', 'target', 'status', 'reason', 'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function targetName(): string
    {
        return self::TARGETS[$this->target] ?? (string) $this->target;
    }

    public function statusName(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    /**
     * Write one attempt. Resources site visits from the same person, with the same
     * role and result, update the open row instead of adding one per page.
     */
    public static function record(array $data, bool $oncePerVisit = false): self
    {
        $row = [
            'name' => self::clip($data['name'] ?? null, 120),
            'email' => self::email($data['email'] ?? null),
            'mashpia_role' => self::clip($data['mashpia_role'] ?? null, 80),
            'site_role' => self::clip($data['site_role'] ?? null, 32),
            'target' => $data['target'],
            'status' => $data['status'],
            'reason' => self::clip($data['reason'] ?? null, 255) ?: 'No reason given',
            'last_seen_at' => now(),
        ];

        if ($oncePerVisit && $row['email']) {
            $existing = static::query()
                ->where('email', $row['email'])
                ->where('target', $row['target'])
                ->where('status', $row['status'])
                ->where('site_role', $row['site_role'])
                ->where('mashpia_role', $row['mashpia_role'])
                ->where('reason', $row['reason'])
                ->where('last_seen_at', '>=', now()->subMinutes(self::WINDOW_MINUTES))
                ->latest('id')
                ->first();
            if ($existing) {
                $existing->forceFill([
                    'last_seen_at' => now(),
                    'name' => $row['name'] ?: $existing->name,
                ])->save();

                return $existing;
            }
        }

        return static::create($row);
    }

    private static function email(?string $value): ?string
    {
        $value = strtolower(trim((string) $value));

        return $value === '' ? null : mb_substr($value, 0, 255);
    }

    private static function clip(?string $value, int $max): ?string
    {
        $value = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $value)) ?? '');
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }
}
