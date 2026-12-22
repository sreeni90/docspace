<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A workspace becomes a public help center once a manager gives it a help slug.
        Schema::table('workspaces', function (Blueprint $table) {
            $table->string('help_slug', 64)->nullable()->unique()->after('slug');
            $table->string('help_title', 120)->nullable()->after('help_slug');
            // Bumped on every change that alters public pages, so cached projections expire together.
            $table->unsignedInteger('help_cache_version')->default(1)->after('help_title');
        });

        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 80);
            $table->string('title', 120);
            $table->string('description', 300)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->string('visibility', 20)->default('public'); // public, private
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'slug']);
            $table->index(['workspace_id', 'position']);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 80);
            $table->string('title', 120);
            $table->unsignedInteger('position')->default(0);
            $table->string('visibility', 20)->default('public'); // public, private
            $table->timestamps();
            $table->unique(['collection_id', 'slug']);
            $table->index(['workspace_id', 'collection_id', 'position']);
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            // The slug is reserved in the workspace and never depends on the category, so moves keep links.
            $table->string('slug', 120);
            $table->string('state', 20)->default('draft'); // draft, published, archived
            $table->unsignedBigInteger('draft_revision_id')->nullable();
            $table->unsignedBigInteger('published_revision_id')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'slug']);
            $table->index(['workspace_id', 'state']);
            $table->index(['category_id', 'position']);
        });

        Schema::create('article_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version');
            $table->string('title', 160);
            $table->string('meta_description', 300)->nullable();
            $table->mediumText('markdown');
            $table->mediumText('safe_html');
            $table->json('toc');
            $table->mediumText('search_text');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['article_id', 'version']);
        });

        Schema::table('articles', function (Blueprint $table) {
            $table->foreign('draft_revision_id')->references('id')->on('article_revisions')->nullOnDelete();
            $table->foreign('published_revision_id')->references('id')->on('article_revisions')->nullOnDelete();
        });

        // A stale save from a second editor tab is kept here instead of being lost.
        Schema::create('article_recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('base_version');
            $table->string('title', 160);
            $table->string('meta_description', 300)->nullable();
            $table->mediumText('markdown');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['article_id', 'created_at']);
        });

        Schema::create('article_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('revision_id')->constrained('article_revisions')->cascadeOnDelete();
            $table->date('day_utc');
            $table->boolean('helpful');
            $table->unsignedInteger('count')->default(0);
            $table->timestamps();
            $table->unique(['article_id', 'revision_id', 'day_utc', 'helpful'], 'article_feedback_bucket');
            $table->index(['workspace_id', 'day_utc']);
        });

        // Searches with no result, stored only after personal details are masked.
        Schema::create('search_misses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('day_utc');
            $table->char('query_hash', 64);
            $table->string('query', 100);
            $table->unsignedInteger('count')->default(0);
            $table->timestamps();
            $table->unique(['workspace_id', 'day_utc', 'query_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_misses');
        Schema::dropIfExists('article_feedback');
        Schema::dropIfExists('article_recoveries');
        Schema::table('articles', function (Blueprint $table) {
            $table->dropForeign(['draft_revision_id']);
            $table->dropForeign(['published_revision_id']);
        });
        Schema::dropIfExists('article_revisions');
        Schema::dropIfExists('articles');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('collections');
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropUnique(['help_slug']);
            $table->dropColumn(['help_slug', 'help_title', 'help_cache_version']);
        });
    }
};
