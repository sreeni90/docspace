<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

// owner_user_id is changed only by the ownership transfer action.
// help_slug, help_title and help_cache_version change only through the help center actions.
#[Fillable(['name', 'slug', 'locale', 'timezone'])]
class Workspace extends Model
{
    protected function casts(): array
    {
        return ['help_locales' => 'array'];
    }

    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory;

    /** Slugs that would collide with application paths. */
    public const RESERVED_SLUGS = [
        'admin', 'api', 'app', 'assets', 'build', 'dashboard', 'email', 'forgot-password', 'install',
        'invitations', 'livewire', 'login', 'logout', 'operator', 'profile', 'register',
        'reset-password', 'settings', 'storage', 'up', 'user', 'w', 'workspaces', 'confirm-password',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function docCollections(): HasMany
    {
        return $this->hasMany(DocCollection::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    public function helpVersions(): HasMany
    {
        return $this->hasMany(HelpVersion::class)->orderBy('position')->orderBy('id');
    }

    /** The label readers see for the current version; "Latest" until a manager names it. */
    public function currentVersionLabel(): string
    {
        return $this->help_version_label ?: 'Latest';
    }

    /** The language the articles are written in. */
    public function helpLocale(): string
    {
        return $this->help_locale ?: 'en';
    }

    /**
     * Every language readers can pick, the main one first.
     *
     * @return list<string>
     */
    public function helpLocales(): array
    {
        $extra = array_values(array_diff((array) ($this->help_locales ?? []), [$this->helpLocale()]));

        return [$this->helpLocale(), ...$extra];
    }

    public function hasHelpCenter(): bool
    {
        return $this->help_slug !== null && $this->help_slug !== '';
    }

    public function helpTitle(): string
    {
        return $this->help_title ?: $this->name.' Help';
    }

    /** Members of any role, readers included, may read private collections in the help center. */
    public function canReadPrivateHelp(?User $user): bool
    {
        return $user !== null && $this->roleOf($user) !== null;
    }

    public function isOwner(User $user): bool
    {
        return (int) $this->owner_user_id === (int) $user->getKey();
    }

    /** The effective role, or null without an active membership. */
    public function roleOf(User $user): ?Role
    {
        $membership = $user->activeMembershipFor($this);

        if (! $membership) {
            return null;
        }

        return $this->isOwner($user) ? Role::Owner : Role::from($membership->role);
    }

    public static function normalizeSlug(string $value): string
    {
        return Str::slug(Str::limit($value, 60, ''));
    }

    public static function uniqueSlugFrom(string $name): string
    {
        $base = self::normalizeSlug($name) ?: 'workspace';
        if (in_array($base, self::RESERVED_SLUGS, true)) {
            $base .= '-team';
        }

        $slug = $base;
        $i = 2;
        while (static::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
