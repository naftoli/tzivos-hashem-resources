<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use RuntimeException;

#[Fillable(['name', 'first_name', 'last_name', 'organization', 'organization_role', 'email', 'phone', 'password', 'role', 'mashpia_role', 'role_locked'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Stored value => name shown on screen, in this order.
     * These are also the levels that decide who sees a file on the Resources site.
     */
    public const ROLES = [
        'hq_admin' => 'HQ admin',
        'hq_staff' => 'HQ staff',
        'base' => 'Base commanders',
        'teacher' => 'Teachers',
        'news' => 'News site',
    ];

    /** Only for the admin site, and only set by hand. Never a level for files or for the Resources site. */
    public const ADMIN_ONLY_ROLES = [
        'rally_manager' => 'Rally manager',
    ];

    /** Levels that can sign in to the admin site. */
    public const ADMIN_SITE_ROLES = ['hq_admin', 'hq_staff', 'rally_manager'];

    /** Who may edit site pages (words, moving things, search) */
    public const PAGE_EDITORS = ['hq_admin', 'hq_staff'];

    /** Who may upload files */
    public const UPLOADERS = ['hq_admin', 'hq_staff', 'teacher', 'base'];

    protected static function booted(): void
    {
        // Owner accounts always stay HQ admin, whatever code tries to save
        static::saving(function (User $user) {
            if ($user->isOwner() && $user->role !== 'hq_admin') {
                throw new RuntimeException(self::ownerMessage($user->getOriginal('email') ?: $user->email));
            }
        });
        static::deleting(function (User $user) {
            if ($user->isOwner()) {
                throw new RuntimeException(self::ownerMessage($user->email).' This account cannot be deleted.');
            }
        });
    }

    public static function ownerMessage(string $email): string
    {
        return "{$email} is the owner account and always stays HQ admin.";
    }

    public static function roleLabel(?string $role): string
    {
        return self::ROLES[$role] ?? self::ADMIN_ONLY_ROLES[$role] ?? (string) $role;
    }

    /** @return array<string, string> The admin site levels, with their names */
    public static function adminSiteRoles(): array
    {
        return array_combine(self::ADMIN_SITE_ROLES, array_map([self::class, 'roleLabel'], self::ADMIN_SITE_ROLES));
    }

    /** @return array<string, string> Every level an HQ admin can give someone, admin site levels first */
    public static function assignableRoles(): array
    {
        return self::adminSiteRoles() + self::ROLES;
    }

    public function roleName(): string
    {
        return self::roleLabel($this->role);
    }

    public function isOwnerByEmail(?string $email = null): bool
    {
        return in_array(strtolower((string) ($email ?? $this->email)), config('admin.owners', []), true);
    }

    public function isOwner(): bool
    {
        return $this->isOwnerByEmail() || (bool) $this->is_owner;
    }

    /**
     * May this Owner take the Owner flag off $other?
     * An Owner from the server settings (ADMIN_OWNER_EMAILS) can't be removed by anyone.
     * Another Owner can be removed by an Owner from the server settings, or by the Owner who made them an Owner.
     * So an Owner you add can never remove you.
     */
    public function canRemoveOwner(self $other): bool
    {
        if (! $this->isOwner() || ! $other->isOwner() || $other->is($this) || $other->isOwnerByEmail()) {
            return false;
        }

        return $this->isOwnerByEmail() || ($other->owner_by !== null && (int) $other->owner_by === (int) $this->id);
    }

    public static function ownerCount(): int
    {
        return static::query()->get()->filter(fn (self $user) => $user->isOwner())->count();
    }

    public function isLastOwner(): bool
    {
        return $this->isOwner() && static::ownerCount() <= 1;
    }

    public function isHQAdmin(): bool
    {
        return $this->role === 'hq_admin';
    }

    public function isHQStaff(): bool
    {
        return $this->role === 'hq_staff';
    }

    /** Either HQ level */
    public function isHQ(): bool
    {
        return $this->isHQAdmin() || $this->isHQStaff();
    }

    /** Only Rallies and Teacher progress (see LimitRallyManager) */
    public function isRallyManager(): bool
    {
        return $this->role === 'rally_manager';
    }

    /** The first screen after signing in */
    public function homeRoute(): string
    {
        return $this->isRallyManager() ? 'admin.rallies' : 'dashboard';
    }

    public function isTeacher(): bool
    {
        return $this->role === 'teacher';
    }

    public function isBase(): bool
    {
        return $this->role === 'base';
    }

    public function isNewsSite(): bool
    {
        return $this->role === 'news';
    }

    public function canEditPages(): bool
    {
        return in_array($this->role, self::PAGE_EDITORS, true);
    }

    public function canUpload(): bool
    {
        return in_array($this->role, self::UPLOADERS, true);
    }

    /** Only HQ admin, HQ staff, Rally manager (and the Owner) can use the admin site. The other levels are only for what the public site shows. */
    public function canAccessAdminSite(): bool
    {
        return self::roleHasAdminAccess($this->role) || $this->isOwner();
    }

    public static function roleHasAdminAccess(?string $role): bool
    {
        return in_array($role, self::ADMIN_SITE_ROLES, true);
    }

    /** HQ admin, HQ staff, Rally manager, and Owners. */
    public function scopeOnAdminSite(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereIn('role', self::ADMIN_SITE_ROLES)->orWhere('is_owner', true);
        });
    }

    /** Teachers, Base commanders, News site, and anyone else who cannot use the admin. */
    public function scopeSiteVisitors(Builder $query): Builder
    {
        return $query->whereNotIn('role', self::ADMIN_SITE_ROLES)->where('is_owner', false);
    }

    public function isLastHqAdmin(): bool
    {
        return $this->role === 'hq_admin' && static::where('role', 'hq_admin')->count() <= 1;
    }

    public function accessRequests(): HasMany
    {
        return $this->hasMany(AdminAccessRequest::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role_locked' => 'boolean',
            'is_owner' => 'boolean',
        ];
    }
}
