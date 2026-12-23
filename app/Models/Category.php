<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $fillable = ['title', 'slug', 'position', 'visibility'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(DocCollection::class, 'collection_id');
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class)->orderBy('position')->orderBy('id');
    }

    /** Public only when the category and its collection are public and the collection is not archived. */
    public function isPublic(): bool
    {
        return $this->visibility === 'public' && $this->collection->isPublic();
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /** Team only when the category or its collection is private. */
    public function isPrivate(): bool
    {
        return $this->visibility === 'private' || $this->collection->isPrivate();
    }

    public function scopePubliclyVisible(Builder $query): void
    {
        $query->visibleTo(false);
    }

    public function scopeVisibleTo(Builder $query, bool $team): void
    {
        $query->when(! $team, fn (Builder $q) => $q->where('categories.visibility', 'public'))
            ->whereHas('collection', fn (Builder $c) => $c->visibleTo($team));
    }
}
