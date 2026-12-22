<?php

namespace App\Http\Controllers\Docs;

use App\Http\Controllers\Controller;
use App\Models\ArticleFeedback;
use App\Models\SearchMiss;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Daily helpfulness totals, low-rated articles and masked no-result searches for managers. */
class FeedbackController extends Controller
{
    public const DAYS = 30;

    public const LOW_RATED_MIN_VOTES = 3;

    public function __invoke(CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('docs.feedback', $workspace);
        $since = now('UTC')->subDays(self::DAYS - 1)->toDateString();
        $base = ArticleFeedback::query()->where('article_feedback.workspace_id', $workspace->getKey())->where('day_utc', '>=', $since);

        $daily = (clone $base)
            ->selectRaw('day_utc, SUM(CASE WHEN helpful THEN count ELSE 0 END) as helpful, SUM(CASE WHEN helpful THEN 0 ELSE count END) as not_helpful')
            ->groupBy('day_utc')->orderByDesc('day_utc')->get();

        $lowRated = (clone $base)
            ->join('article_revisions as rev', 'rev.id', '=', 'article_feedback.revision_id')
            ->selectRaw('article_feedback.article_id, article_feedback.revision_id, rev.title, rev.version, SUM(CASE WHEN helpful THEN count ELSE 0 END) as helpful, SUM(count) as total')
            ->groupBy('article_feedback.article_id', 'article_feedback.revision_id', 'rev.title', 'rev.version')
            ->havingRaw('SUM(count) >= ?', [self::LOW_RATED_MIN_VOTES])
            ->havingRaw('SUM(CASE WHEN helpful THEN count ELSE 0 END) * 2 < SUM(count)')
            ->orderByRaw('SUM(CASE WHEN helpful THEN count ELSE 0 END) * 1.0 / SUM(count)')
            ->limit(20)->get();

        $misses = SearchMiss::query()->where('workspace_id', $workspace->getKey())->where('day_utc', '>=', $since)
            ->select('query', DB::raw('SUM(count) as total'))->groupBy('query')->orderByDesc('total')->limit(20)->get();

        return view('docs.feedback', compact('workspace', 'daily', 'lowRated', 'misses') + ['days' => self::DAYS, 'minVotes' => self::LOW_RATED_MIN_VOTES]);
    }
}
