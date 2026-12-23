<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A top-level section of the help center ("Installation", "Billing"). */
class DocCollection extends Model
{
    protected $table = 'collections';

    protected $fillable = ['title', 'slug', 'description', 'position', 'visibility'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'position' => 'integer'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class, 'collection_id')->orderBy('position')->orderBy('id');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isPublic(): bool
    {
        return $this->visibility === 'public' && ! $this->isArchived();
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    public function isPrivate(): bool
    {
        return $this->visibility === 'private';
    }

    public function scopePubliclyVisible(Builder $query): void
    {
        $query->visibleTo(false);
    }

    /** Unarchived, and public unless the reader belongs to the workspace (members and readers see private ones). */
    public function scopeVisibleTo(Builder $query, bool $team): void
    {
        $query->whereNull('collections.archived_at')
            ->when(! $team, fn (Builder $q) => $q->where('collections.visibility', 'public'));
    }
}
