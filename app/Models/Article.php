<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An article points at two revisions. Only the published pointer feeds the
 * public page, search, sitemap and feedback; the draft pointer is private.
 */
class Article extends Model
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const ARCHIVED = 'archived';

    // Pointers, state and dates change only through the DocSpace actions.
    protected $fillable = ['slug', 'position'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'archived_at' => 'datetime', 'position' => 'integer'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Every saved version, of every edition. */
    public function revisions(): HasMany
    {
        return $this->hasMany(ArticleRevision::class)->orderByDesc('version');
    }

    /** Saved versions of one edition; null is the main edition. */
    public function revisionsOf(?ArticleEdition $edition): HasMany
    {
        return $this->revisions()->when($edition, fn ($q) => $q->where('edition_id', $edition->getKey()), fn ($q) => $q->whereNull('edition_id'));
    }

    public function editions(): HasMany
    {
        return $this->hasMany(ArticleEdition::class);
    }

    public function recoveries(): HasMany
    {
        return $this->hasMany(ArticleRecovery::class)->latest('id');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(ArticleFeedback::class);
    }

    public function draftRevision(): BelongsTo
    {
        return $this->belongsTo(ArticleRevision::class, 'draft_revision_id');
    }

    public function publishedRevision(): BelongsTo
    {
        return $this->belongsTo(ArticleRevision::class, 'published_revision_id');
    }

    public function isPublished(): bool
    {
        return $this->state === self::PUBLISHED && $this->published_revision_id !== null;
    }

    public function isArchived(): bool
    {
        return $this->state === self::ARCHIVED;
    }

    /** A published article whose newest draft has not been published yet. */
    public function hasUnpublishedChanges(): bool
    {
        return $this->draft_revision_id !== null && (int) $this->draft_revision_id !== (int) $this->published_revision_id;
    }

    /** The newest saved version number of an edition, which an editor must have seen before saving. */
    public function latestVersion(?ArticleEdition $edition = null): int
    {
        return (int) $this->revisionsOf($edition)->max('version');
    }

    public function stateLabel(): string
    {
        return match (true) {
            $this->isArchived() => 'Archived',
            $this->isPublished() && $this->hasUnpublishedChanges() => 'Published, with unpublished changes',
            $this->isPublished() => 'Published',
            default => 'Draft',
        };
    }

    /**
     * The one rule for help center visibility: a live article with a published
     * revision, in a visible category of a visible, unarchived collection.
     * Visitors see public categories of public collections only; signed-in
     * workspace members and readers ($team) also see private ones. Reader
     * pages, navigation, search, sitemap and voting all use it.
     */
    public function scopeVisibleIn(Builder $query, Workspace $workspace, bool $team = false): void
    {
        $query->where('articles.workspace_id', $workspace->getKey())
            ->where('articles.state', self::PUBLISHED)
            ->whereNotNull('articles.published_revision_id')
            ->whereHas('category', fn (Builder $c) => $c->visibleTo($team));
    }

    public function scopePubliclyVisible(Builder $query, Workspace $workspace): void
    {
        $query->visibleIn($workspace, false);
    }
}
