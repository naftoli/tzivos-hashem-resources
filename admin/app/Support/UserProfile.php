<?php

namespace App\Support;

use App\Models\User;

/** The name, email, school, and password fields on User roles. */
class UserProfile
{
    /** @return array<string, list<string>> */
    public static function rules(bool $passwordRequired): array
    {
        return [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'organization' => ['required', 'string', 'max:160'],
            'organization_role' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => [$passwordRequired ? 'required' : 'nullable', 'string', 'min:8', 'confirmed'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{first_name: string, last_name: string, name: string, organization: string, organization_role: string, email: string, phone: ?string}
     */
    public static function attributes(array $data): array
    {
        $first = trim((string) $data['first_name']);
        $last = trim((string) $data['last_name']);
        $phone = trim((string) ($data['phone'] ?? ''));

        return [
            'first_name' => $first,
            'last_name' => $last,
            'name' => trim($first.' '.$last),
            'organization' => trim((string) $data['organization']),
            'organization_role' => trim((string) $data['organization_role']),
            'email' => strtolower(trim((string) $data['email'])),
            'phone' => $phone !== '' ? $phone : null,
        ];
    }

    public static function emailTaken(string $email, ?int $exceptId = null): bool
    {
        $query = User::whereRaw('lower(email) = ?', [$email]);
        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        return $query->exists();
    }
}
