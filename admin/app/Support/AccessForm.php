<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** The "who can see / who can download / when" fields shared by Site pages › Files and the Files dashboard. */
class AccessForm
{
    /** Levels that can be picked (HQ admin always sees everything) */
    public static function levels(): array
    {
        return array_diff_key(User::ROLES, ['hq_admin' => true]);
    }

    /** @return array{roles: ?array, download_roles?: ?array, starts_at: ?Carbon, ends_at: ?Carbon, starts_entered_as?: ?string, ends_entered_as?: ?string, role_windows?: ?array} */
    public static function read(Request $request, bool $withDownload): array
    {
        if ($request->exists('windows')) {
            return self::readWindows($request, $withDownload);
        }

        $levels = array_keys(self::levels());
        $pick = function (string $field) use ($request, $levels) {
            $picked = array_values(array_intersect($levels, (array) $request->input($field, [])));

            return count($picked) === count($levels) ? null : $picked;   // all ticked = everyone
        };
        $out = [
            'roles' => $pick('roles'),
        ];
        foreach (['starts' => 'From', 'ends' => 'Until'] as $which => $label) {
            [$at, $as] = self::one($request, $which, $label);
            $out[$which.'_at'] = $at;
            if (self::storesEnteredAs()) {
                $out[$which.'_entered_as'] = $as;
            }
        }
        if ($withDownload) {
            $out['download_roles'] = $pick('download_roles');
        }
        if ($out['starts_at'] && $out['ends_at'] && $out['ends_at']->lte($out['starts_at'])) {
            throw ValidationException::withMessages(['ends_at' => '"Until" must be after "From".']);
        }

        return $out;
    }

    /**
     * One From / Until for every role. A checked role with no dates can see it at any time.
     * The shared starts_at / ends_at are cleared, so they no longer cover a role that was left blank.
     *
     * @return array{roles: ?array, download_roles?: ?array, starts_at: null, ends_at: null, starts_entered_as?: null, ends_entered_as?: null, role_windows?: ?array}
     */
    private static function readWindows(Request $request, bool $withDownload): array
    {
        $levels = array_keys(self::levels());
        $picked = [];
        $windows = [];
        foreach (array_keys(User::ROLES) as $role) {
            $src = (array) $request->input('windows.'.$role, []);
            $on = $role === 'hq_admin' || ! empty($src['on']);
            if (! $on) {
                continue;
            }
            if ($role !== 'hq_admin') {
                $picked[] = $role;
            }
            $who = User::roleLabel($role);
            [$start, $startAs] = self::edge($src, 'starts', 'From', $who);
            [$end, $endAs] = self::edge($src, 'ends', 'Until', $who);
            if ($start && $end && $end->lte($start)) {
                throw ValidationException::withMessages(['ends_at' => $who.': "Until" must be after "From".']);
            }
            if ($start || $end) {
                $windows[$role] = [
                    'starts_at' => $start?->format('Y-m-d H:i:s'),
                    'ends_at' => $end?->format('Y-m-d H:i:s'),
                    'starts_entered_as' => $startAs,
                    'ends_entered_as' => $endAs,
                ];
            }
        }
        $out = [
            'roles' => count($picked) === count($levels) ? null : array_values($picked),
            'starts_at' => null,
            'ends_at' => null,
        ];
        if (self::storesEnteredAs()) {
            $out['starts_entered_as'] = null;
            $out['ends_entered_as'] = null;
        }
        if (self::storesRoleWindows()) {
            $out['role_windows'] = $windows === [] ? null : $windows;
        }
        if ($withDownload) {
            $pickedDl = array_values(array_intersect($levels, (array) $request->input('download_roles', [])));
            $out['download_roles'] = count($pickedDl) === count($levels) ? null : $pickedDl;
        }

        return $out;
    }

    /**
     * One From or Until box. Secular keeps the date and time together. Hebrew is a day, month and year, plus a time.
     *
     * @return array{kind: string, secular: string, time: string, hd: ?int, hm: ?int, hy: ?int}
     */
    public static function when(?object $rule, string $which): array
    {
        $at = $rule?->{$which.'_at'};
        $fields = DateWindow::fields(
            $at instanceof Carbon ? $at : null,
            ($rule?->{$which.'_entered_as'} ?? null) === 'hebrew' ? 'hebrew' : 'secular',
        );

        return [
            'kind' => $fields['kind'],
            'secular' => $fields['secular'],
            'date' => $fields['date'],
            'time' => $fields['time'],
            'hd' => $fields['hd'],
            'hm' => $fields['hm'],
            'hy' => $fields['hy'],
        ];
    }

    /**
     * The From or Until boxes for one role.
     * A saved per-role window wins. Otherwise every role except HQ admin shows the older shared window.
     *
     * @return array{kind: string, secular: string, date: string, time: string, hd: ?int, hm: ?int, hy: ?int}
     */
    public static function roleWhen(?object $rule, string $role, string $which): array
    {
        $windows = $rule?->role_windows ?? null;
        if (is_array($windows) && array_key_exists($role, $windows)) {
            $row = is_array($windows[$role]) ? $windows[$role] : [];
            $raw = $row[$which.'_at'] ?? null;
            $at = is_string($raw) && $raw !== '' ? Carbon::parse($raw) : null;

            return self::pack(DateWindow::fields(
                $at,
                ($row[$which.'_entered_as'] ?? null) === 'hebrew' ? 'hebrew' : 'secular',
            ));
        }
        if ($role === 'hq_admin') {
            return self::pack(DateWindow::fields(null, 'secular'));
        }

        return self::when($rule, $which);
    }

    /**
     * Hebrew dates to copy onto a replacement upload. Empty when this window was not entered as a Hebrew date.
     *
     * @return array<string, string>
     */
    public static function uploadWindow(?object $rule): array
    {
        $out = [];
        foreach (['start' => 'starts', 'end' => 'ends'] as $which => $col) {
            $at = $rule?->{$col.'_at'};
            if (($rule?->{$col.'_entered_as'} ?? null) !== 'hebrew' || ! $at instanceof Carbon) {
                continue;
            }
            $fields = DateWindow::fields($at, 'hebrew');
            $out[$which.'_entered_as'] = 'hebrew';
            $out[$which.'_hebrew'] = HebrewDate::label((int) $fields['hd'], (int) $fields['hm'], (int) $fields['hy']);
        }

        return $out;
    }

    /** The columns that remember Hebrew vs secular. False until that migration has been run. */
    public static function storesEnteredAs(): bool
    {
        return Schema::hasColumn('file_scope_rules', 'starts_entered_as')
            && Schema::hasColumn('page_file_rules', 'starts_entered_as');
    }

    /** Per-role From / Until. False until that migration has been run. */
    public static function storesRoleWindows(): bool
    {
        return Schema::hasColumn('file_scope_rules', 'role_windows')
            && Schema::hasColumn('page_file_rules', 'role_windows');
    }

    /** For the form: a saved time in the admin's time zone */
    public static function show(?Carbon $t): string
    {
        return DateWindow::fields($t, 'secular')['secular'];
    }

    /** A cleared who-can-see setting: everyone, with no dates. */
    public static function cleared(): array
    {
        $clear = ['roles' => null, 'download_roles' => null, 'starts_at' => null, 'ends_at' => null];
        if (self::storesEnteredAs()) {
            $clear['starts_entered_as'] = null;
            $clear['ends_entered_as'] = null;
        }
        if (self::storesRoleWindows()) {
            $clear['role_windows'] = null;
        }

        return $clear;
    }

    /** @param  array{kind: string, secular: string, date: string, time: string, hd: ?int, hm: ?int, hy: ?int}  $fields */
    private static function pack(array $fields): array
    {
        return [
            'kind' => $fields['kind'],
            'secular' => $fields['secular'],
            'date' => $fields['date'],
            'time' => $fields['time'],
            'hd' => $fields['hd'],
            'hm' => $fields['hm'],
            'hy' => $fields['hy'],
        ];
    }

    /** @return array{0: ?Carbon, 1: ?string} the moment, and "hebrew", "secular", or null when the box was left empty */
    private static function one(Request $request, string $which, string $label): array
    {
        $src = [];
        foreach (['kind', 'at', 'hd', 'hm', 'hy', 'time'] as $key) {
            $src[$which.'_'.$key] = $request->input($which.'_'.$key);
        }

        return self::edge($src, $which, $label, '');
    }

    /**
     * @param  array<string, mixed>  $src
     * @return array{0: ?Carbon, 1: ?string}
     */
    private static function edge(array $src, string $which, string $label, string $who): array
    {
        $kind = (string) ($src[$which.'_kind'] ?? 'secular');
        $note = $who === '' ? '' : $who.': ';
        if ($kind === 'hebrew') {
            $day = (int) ($src[$which.'_hd'] ?? 0);
            $month = (int) ($src[$which.'_hm'] ?? 0);
            $year = (int) ($src[$which.'_hy'] ?? 0);
            $time = trim((string) ($src[$which.'_time'] ?? ''));
            if ($day === 0 && $month === 0 && $year === 0 && $time === '') {
                return [null, null];
            }
            $date = HebrewDate::toSecular($day, $month, $year);
            if (! $date) {
                throw ValidationException::withMessages([$which.'_at' => $note."The Hebrew {$label} date doesn't exist. Check the day, month and year."]);
            }
            if (! DateWindow::isClock($time)) {
                throw ValidationException::withMessages([$which.'_at' => $note."Choose the {$label} time."]);
            }

            return [self::time($date.'T'.$time, $which), 'hebrew'];
        }
        if ($kind !== 'secular' && $kind !== '') {
            throw ValidationException::withMessages([$which.'_at' => $note.'Enter the date and time again.']);
        }
        $at = self::time($src[$which.'_at'] ?? '', $which);

        return [$at, $at ? 'secular' : null];
    }

    private static function time(mixed $v, string $which = 'starts'): ?Carbon
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        try {
            return DateWindow::moment($v);
        } catch (\Throwable) {
            throw ValidationException::withMessages([$which.'_at' => 'Enter the date and time again.']);
        }
    }
}
