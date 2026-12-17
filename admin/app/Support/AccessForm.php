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

    /** @return array{roles: ?array, download_roles?: ?array, starts_at: ?Carbon, ends_at: ?Carbon, starts_entered_as?: ?string, ends_entered_as?: ?string} */
    public static function read(Request $request, bool $withDownload): array
    {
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
            'time' => $fields['time'],
            'hd' => $fields['hd'],
            'hm' => $fields['hm'],
            'hy' => $fields['hy'],
        ];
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

        return $clear;
    }

    /** @return array{0: ?Carbon, 1: ?string} the moment, and "hebrew", "secular", or null when the box was left empty */
    private static function one(Request $request, string $which, string $label): array
    {
        $kind = (string) $request->input($which.'_kind', 'secular');
        if ($kind === 'hebrew') {
            return self::hebrew($request, $which, $label);
        }
        if ($kind !== 'secular' && $kind !== '') {
            throw ValidationException::withMessages([$which.'_at' => 'Enter the date and time again.']);
        }
        $at = self::time($request->input($which.'_at'), $which);

        return [$at, $at ? 'secular' : null];
    }

    /** @return array{0: ?Carbon, 1: ?string} */
    private static function hebrew(Request $request, string $which, string $label): array
    {
        $day = (int) $request->input($which.'_hd');
        $month = (int) $request->input($which.'_hm');
        $year = (int) $request->input($which.'_hy');
        $time = trim((string) $request->input($which.'_time'));
        if ($day === 0 && $month === 0 && $year === 0 && $time === '') {
            return [null, null];
        }
        $date = HebrewDate::toSecular($day, $month, $year);
        if (! $date) {
            throw ValidationException::withMessages([$which.'_at' => "The Hebrew {$label} date doesn't exist. Check the day, month and year."]);
        }
        if (! DateWindow::isClock($time)) {
            throw ValidationException::withMessages([$which.'_at' => "Choose the {$label} time."]);
        }

        return [self::time($date.'T'.$time, $which), 'hebrew'];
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
