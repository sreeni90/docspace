<?php

namespace App\Http\Controllers\Help;

use App\Actions\Docs\RecordVote;
use App\Http\Controllers\Controller;
use App\Support\Docs\HelpCenter;
use App\Support\Docs\HelpContext;
use App\Support\Docs\SearchQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The help center. Unknown sites, hidden parents and drafts are all a plain
 * 404. Visitors see public collections; signed-in members and readers of the
 * workspace also see private ones, on pages that are never cached by
 * browsers or proxies and never indexed.
 */
class HelpController extends Controller
{
    public function __construct(private HelpCenter $help) {}

    /** The reader's context from ?v= and ?lang=; the interface follows the reader's language. */
    private function context(Request $request, string $site): HelpContext
    {
        $version = $request->query('v', $request->input('v'));
        $locale = $request->query('lang', $request->input('lang'));
        $context = HelpContext::for(HelpCenter::site($site), $request->user(), is_string($version) ? $version : null, is_string($locale) ? $locale : null);
        app()->setLocale($context->uiLocale());

        return $context;
    }

    /**
     * The version picker. Keeps the reader on the same guide, collection or
     * search when the chosen version has it; otherwise opens that version's
     * home page with a short note.
     */
    public function switch(Request $request, string $site): RedirectResponse
    {
        $data = $request->validate([
            'v' => ['nullable', 'string', 'max:40'],
            'lang' => ['nullable', 'string', 'max:12'],
            'from' => ['nullable', 'string', 'max:200'],
        ]);
        $context = $this->context($request, $site);
        [$kind, $value] = array_pad(explode(':', (string) ($data['from'] ?? ''), 2), 2, '');
        $home = redirect()->to($context->route('home'))->setStatusCode(303);

        return match ($kind) {
            'a' => $this->help->visibleArticle($context, $value)
                ? redirect()->to($context->route('article', ['slug' => $value]))->setStatusCode(303)
                : $home->with('help_status', __('That guide is not part of version :version. Here are the guides it has.', ['version' => $context->versionLabel()])),
            'c' => collect($this->help->tree($context))->firstWhere('slug', $value)
                ? redirect()->to($context->route('collection', ['collection' => $value]))->setStatusCode(303)
                : $home,
            's' => redirect()->to($context->route('search', ['q' => mb_substr($value, 0, SearchQuery::MAX_LENGTH)]))->setStatusCode(303),
            default => $home,
        };
    }

    public function home(Request $request, string $site): View
    {
        $context = $this->context($request, $site);

        return view('help.home', ['site' => $context->workspace, 'context' => $context, 'tree' => $this->help->tree($context)]);
    }

    public function collection(Request $request, string $site, string $collection): View
    {
        $context = $this->context($request, $site);
        $item = collect($this->help->tree($context))->firstWhere('slug', $collection);
        abort_unless($item, 404);

        return view('help.collection', ['site' => $context->workspace, 'context' => $context, 'collection' => $item]);
    }

    public function article(Request $request, string $site, string $slug): View
    {
        $context = $this->context($request, $site);
        $page = $this->help->page($context, $slug);
        abort_unless($page, 404);

        return view('help.article', [
            'site' => $context->workspace,
            'context' => $context,
            'page' => $page,
            'voted' => in_array($page['article_id'], $request->session()->get('help.voted', []), true),
        ]);
    }

    /** Sends a visitor to the sign-in page and back to the help center page they came from. */
    public function signIn(Request $request, string $site): RedirectResponse
    {
        $workspace = HelpCenter::site($site);
        $home = route('help.home', $workspace->help_slug);
        $return = (string) $request->query('return', '');
        // Only a path inside this help center; anything else returns to its home page.
        $prefix = '/help/'.$workspace->help_slug;
        $target = ($return === $prefix || str_starts_with($return, $prefix.'/') || str_starts_with($return, $prefix.'?')) && ! str_contains($return, '//') && ! str_contains($return, '\\')
            ? url($return) : $home;

        if ($request->user()) {
            return redirect()->to($target)->setStatusCode(303);
        }

        $request->session()->put('url.intended', $target);

        return redirect()->route('login')->setStatusCode(303);
    }

    public function search(Request $request, string $site): View
    {
        $context = $this->context($request, $site);
        $workspace = $context->workspace;
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:'.(SearchQuery::MAX_LENGTH * 2)],
            'page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $term = SearchQuery::normalize($data['q'] ?? '');
        $results = null;

        if (mb_strlen($term) >= 2) {
            $results = $this->help->search($context, $term, (int) ($data['page'] ?? 1))->withQueryString();
            // Only visitors' misses are kept, so team-only words stay out of the report.
            if ($results->total() === 0 && $results->currentPage() === 1 && ! $context->team) {
                $this->help->recordMiss($workspace, $term);
            }
        }

        return view('help.search', ['site' => $workspace, 'context' => $context, 'term' => $term, 'results' => $results]);
    }

    /**
     * One vote per article per visitor session, counted against the revision
     * the visitor read. A vote for a revision that is no longer live is refused.
     */
    public function vote(Request $request, RecordVote $record, string $site, string $slug): RedirectResponse|Response
    {
        $context = $this->context($request, $site);
        $workspace = $context->workspace;
        $article = $this->help->visibleArticle($context, $slug);
        abort_unless($article, 404);
        $data = $request->validate([
            'revision_id' => ['required', 'integer'],
            'helpful' => ['required', 'boolean'],
        ]);

        $back = redirect()->to($context->route('article', ['slug' => $article->slug]).'#feedback')->setStatusCode(303);

        if ((int) $data['revision_id'] !== (int) ($this->help->revisions($context)[$article->id] ?? 0)) {
            return $back->with('help_status', __('This guide was updated while you were reading. Please read the new version before voting.'));
        }

        $voted = $request->session()->get('help.voted', []);
        if (! in_array($article->id, $voted, true)) {
            $record->handle($article, (int) $data['revision_id'], (bool) $data['helpful']);
            $request->session()->put('help.voted', array_slice([...$voted, $article->id], -200));
        }

        return $back->with('help_status', __('Thanks for your feedback.'));
    }

    public function sitemap(string $site): Response
    {
        $workspace = HelpCenter::site($site);

        return response()->view('help.sitemap', ['site' => $workspace, 'entries' => $this->help->sitemap($workspace)])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
