<?php

namespace App\Models\Concerns;

use Illuminate\Support\Carbon;

/**
 * Who can see / download, and when.
 * HQ admin always sees (unless the file was removed), until that role is given its own From / Until.
 * A shared starts_at / ends_at still counts for every other role that has no window of its own.
 */
trait FileAccessRule
{
    public function visibleToRole(string $role, ?Carbon $now = null): bool
    {
        if ($this->getAttribute('removed')) {
            return false;
        }
        $now ??= now();
        $window = $this->roleWindow($role);
        if ($role === 'hq_admin') {
            return $window === null || $this->insideWindow($window, $now);
        }
        if ($this->roles !== null && ! in_array($role, $this->roles, true)) {
            return false;
        }
        if ($window !== null) {
            return $this->insideWindow($window, $now);
        }
        if ($this->starts_at && $now->lt($this->starts_at)) {
            return false;
        }
        if ($this->ends_at && $now->gt($this->ends_at)) {
            return false;
        }

        return true;
    }

    public function canDownload(string $role, ?Carbon $now = null): bool
    {
        if (! $this->visibleToRole($role, $now)) {
            return false;
        }

        return $role === 'hq_admin' || $this->download_roles === null || in_array($role, $this->download_roles, true);
    }

    /** A From or Until on any role, or the older shared window. */
    public function hasCustomSchedule(): bool
    {
        return $this->starts_at !== null || $this->ends_at !== null || $this->hasRoleDates();
    }

    /** Nothing set: same as having no setting */
    public function isPlain(): bool
    {
        return ! $this->getAttribute('removed') && $this->roles === null && $this->download_roles === null
            && $this->starts_at === null && $this->ends_at === null && ! $this->hasRoleDates();
    }

    /**
     * The role's own window, or null when this role was never given one.
     * An entry with empty dates is a window: that role can see it at any time.
     *
     * @return array<string, mixed>|null
     */
    private function roleWindow(string $role): ?array
    {
        $windows = $this->role_windows;
        if (! is_array($windows) || ! array_key_exists($role, $windows)) {
            return null;
        }
        $window = $windows[$role];

        return is_array($window) ? $window : [];
    }

    /** @param  array<string, mixed>  $window */
    private function insideWindow(array $window, Carbon $now): bool
    {
        $start = $this->asMoment($window['starts_at'] ?? null);
        $end = $this->asMoment($window['ends_at'] ?? null);
        if ($start && $now->lt($start)) {
            return false;
        }
        if ($end && $now->gt($end)) {
            return false;
        }

        return true;
    }

    private function asMoment(mixed $value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value;
        }
        if (! is_string($value) || $value === '') {
            return null;
        }

        return Carbon::parse($value);
    }

    private function hasRoleDates(): bool
    {
        foreach ((array) $this->role_windows as $window) {
            if (is_array($window) && (! empty($window['starts_at']) || ! empty($window['ends_at']))) {
                return true;
            }
        }

        return false;
    }
}
