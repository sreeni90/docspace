<?php

namespace App\Http\Controllers\Help;

use App\Actions\Docs\RecordVote;
use App\Http\Controllers\Controller;
use App\Support\Docs\HelpCenter;
use App\Support\Docs\SearchQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** The public help center. Unknown sites, hidden parents and drafts are all a plain 404. */
class HelpController extends Controller
{
    public function __construct(private HelpCenter $help) {}

    public function home(string $site): View
    {
        $workspace = HelpCenter::site($site);

        return view('help.home', ['site' => $workspace, 'tree' => $this->help->tree($workspace)]);
    }

    public function collection(string $site, string $collection): View
    {
        $workspace = HelpCenter::site($site);
        $item = collect($this->help->tree($workspace))->firstWhere('slug', $collection);
        abort_unless($item, 404);

        return view('help.collection', ['site' => $workspace, 'collection' => $item]);
    }

    public function article(Request $request, string $site, string $slug): View
    {
        $workspace = HelpCenter::site($site);
        $page = $this->help->page($workspace, $slug);
        abort_unless($page, 404);

        return view('help.article', [
            'site' => $workspace,
            'page' => $page,
            'voted' => in_array($page['article_id'], $request->session()->get('help.voted', []), true),
        ]);
    }

    public function search(Request $request, string $site): View
    {
        $workspace = HelpCenter::site($site);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:'.(SearchQuery::MAX_LENGTH * 2)],
            'page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $term = SearchQuery::normalize($data['q'] ?? '');
        $results = null;

        if (mb_strlen($term) >= 2) {
            $results = $this->help->search($workspace, $term, (int) ($data['page'] ?? 1))->withQueryString();
            if ($results->total() === 0 && $results->currentPage() === 1) {
                $this->help->recordMiss($workspace, $term);
            }
        }

        return view('help.search', ['site' => $workspace, 'term' => $term, 'results' => $results]);
    }

    /**
     * One vote per article per visitor session, counted against the revision
     * the visitor read. A vote for a revision that is no longer live is refused.
     */
    public function vote(Request $request, RecordVote $record, string $site, string $slug): RedirectResponse|Response
    {
        $workspace = HelpCenter::site($site);
        $article = $this->help->visibleArticle($workspace, $slug);
        abort_unless($article, 404);
        $data = $request->validate([
            'revision_id' => ['required', 'integer'],
            'helpful' => ['required', 'boolean'],
        ]);

        $back = redirect()->to(route('help.article', [$workspace->help_slug, $article->slug]).'#feedback')->setStatusCode(303);

        if ((int) $data['revision_id'] !== (int) $article->published_revision_id) {
            return $back->with('help_status', 'This guide was updated while you were reading. Please read the new version before voting.');
        }

        $voted = $request->session()->get('help.voted', []);
        if (! in_array($article->id, $voted, true)) {
            $record->handle($article, (int) $data['revision_id'], (bool) $data['helpful']);
            $request->session()->put('help.voted', array_slice([...$voted, $article->id], -200));
        }

        return $back->with('help_status', 'Thanks for your feedback.');
    }

    public function sitemap(string $site): Response
    {
        $workspace = HelpCenter::site($site);

        return response()->view('help.sitemap', ['site' => $workspace, 'entries' => $this->help->sitemap($workspace)])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
