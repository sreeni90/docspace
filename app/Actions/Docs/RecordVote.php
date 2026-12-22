<?php

namespace App\Actions\Docs;

use App\Models\Article;
use App\Models\ArticleFeedback;
use Illuminate\Support\Facades\DB;

/** Adds one vote to the daily bucket of the revision the visitor read. */
class RecordVote
{
    public function handle(Article $article, int $revisionId, bool $helpful): void
    {
        $day = now('UTC')->toDateString();
        $now = now();

        ArticleFeedback::query()->upsert([[
            'workspace_id' => $article->workspace_id,
            'article_id' => $article->getKey(),
            'revision_id' => $revisionId,
            'day_utc' => $day,
            'helpful' => $helpful,
            'count' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['article_id', 'revision_id', 'day_utc', 'helpful'], [
            'count' => DB::raw('count + 1'),
            'updated_at' => $now,
        ]);
    }
}
