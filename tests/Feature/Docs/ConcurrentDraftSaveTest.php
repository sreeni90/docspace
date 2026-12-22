<?php

namespace Tests\Feature\Docs;

use App\Actions\Docs\SaveDraft;
use App\Actions\Docs\StaleDraft;
use App\Models\Article;
use App\Models\ArticleRecovery;
use App\Models\ArticleRevision;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsDocs;
use Tests\TestCase;

/**
 * A05-T05 under real concurrency, on MySQL or MariaDB: two processes save from
 * the same version at the same moment. Exactly one new version is written and
 * the other save is kept as a recovery copy.
 */
class ConcurrentDraftSaveTest extends TestCase
{
    use BuildsDocs;

    public function test_two_simultaneous_saves_from_the_same_version_produce_one_winner(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) || ! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs MySQL or MariaDB and the pcntl extension.');
        }

        // Children see only committed rows, so this test commits its fixtures and cleans up after itself.
        Artisan::call('migrate:fresh');
        try {
            $this->race();
        } finally {
            Artisan::call('migrate:fresh');
        }
    }

    private function race(): void
    {

        $workspace = $this->helpCenter();
        $article = $this->draftArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', 'Base');
        $writers = [$this->memberOf($workspace), $this->memberOf($workspace)];
        $base = $article->latestVersion();
        $results = sys_get_temp_dir().'/docspace-race-'.getmypid();
        @mkdir($results);

        // Hold the article row so both children queue up on the same lock, then let them go together.
        $holder = $this->freshConnection('race_holder');
        $holder->beginTransaction();
        $holder->select('SELECT id FROM articles WHERE id = ? FOR UPDATE', [$article->id]);

        $children = [];
        foreach ($writers as $i => $writer) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                $this->runChild($i, $writer->id, $article->id, $base, $results);
            }
            $children[] = $pid;
        }

        usleep(500_000);
        $holder->commit();
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $outcomes = [];
        foreach (array_keys($writers) as $i) {
            $outcomes[] = trim((string) @file_get_contents("$results/$i"));
            @unlink("$results/$i");
        }
        @rmdir($results);
        sort($outcomes);

        $this->assertSame(['saved', 'stale'], $outcomes);
        $this->assertSame($base + 1, (int) ArticleRevision::query()->where('article_id', $article->id)->max('version'));
        $this->assertSame($base + 1, ArticleRevision::query()->where('article_id', $article->id)->count());
        $this->assertSame(1, ArticleRecovery::query()->where('article_id', $article->id)->count());
    }

    private function runChild(int $index, int $userId, int $articleId, int $base, string $results): never
    {
        // The child must not touch the parent's connection: use a new one, then exit without cleanup.
        $connection = $this->freshConnection('race_child_'.$index);
        DB::setDefaultConnection($connection->getName());

        try {
            app(SaveDraft::class)->handle(User::query()->findOrFail($userId), Article::query()->findOrFail($articleId), $base, ['title' => 'Install', 'markdown' => "Writer $index"]);
            $outcome = 'saved';
        } catch (StaleDraft) {
            $outcome = 'stale';
        } catch (\Throwable $e) {
            $outcome = 'error: '.$e->getMessage();
        }

        file_put_contents("$results/$index", $outcome);
        posix_kill(posix_getpid(), SIGKILL);
        exit(1);
    }

    private function freshConnection(string $name): Connection
    {
        config(["database.connections.$name" => config('database.connections.'.config('database.default'))]);

        return DB::connection($name);
    }
}
