<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Another edition of an article: its text for an earlier version, a
 * translation, or both. Like the article itself it has a private draft
 * pointer and a published pointer; only the published one is ever shown.
 */
class ArticleEdition extends Model
{
    // Pointers change only through the DocSpace actions.
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public static function key(?int $versionId, ?string $locale): string
    {
        return 'v'.($versionId ?? 0).':'.($locale ?? '');
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(HelpVersion::class, 'version_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ArticleRevision::class, 'edition_id')->orderByDesc('version');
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
        return $this->published_revision_id !== null;
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->draft_revision_id !== null && (int) $this->draft_revision_id !== (int) $this->published_revision_id;
    }

    /** "Version 2.x", "Español", "Version 2.x, Español". */
    public function label(): string
    {
        $parts = [];
        if ($this->version_id) {
            $parts[] = 'Version '.$this->version->label;
        }
        if ($this->locale) {
            $parts[] = config('docspace.locales.'.$this->locale, $this->locale);
        }

        return implode(', ', $parts);
    }
}
