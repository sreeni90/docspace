<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A daily counter per article, revision and answer. */
class ArticleFeedback extends Model
{
    protected $table = 'article_feedback';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['helpful' => 'boolean', 'count' => 'integer', 'day_utc' => 'date:Y-m-d'];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(ArticleRevision::class, 'revision_id');
    }
}
