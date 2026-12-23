<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The label of the current version ("3.x"). The article's own pointers hold its content.
        Schema::table('workspaces', function (Blueprint $table) {
            $table->string('help_version_label', 40)->nullable()->after('help_title');
        });

        // Earlier versions kept for readers who still run them ("2.x").
        Schema::create('help_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 40);
            $table->string('label', 40);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['workspace_id', 'slug']);
        });

        // Another edition of an article: its text in an earlier version, or a translation.
        // The article's own pointers stay the main edition (current version, main language).
        Schema::create('article_editions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('version_id')->nullable()->constrained('help_versions')->cascadeOnDelete();
            $table->string('locale', 12)->nullable();
            // "v{version id or 0}:{locale or empty}", unique per article.
            $table->string('edition_key', 60);
            $table->unsignedBigInteger('draft_revision_id')->nullable();
            $table->unsignedBigInteger('published_revision_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['article_id', 'edition_key']);
            $table->index(['workspace_id', 'version_id', 'locale']);
        });

        Schema::table('article_revisions', function (Blueprint $table) {
            $table->foreignId('edition_id')->nullable()->after('article_id')->constrained('article_editions')->cascadeOnDelete();
            $table->index(['article_id', 'edition_id', 'version']);
        });

        Schema::table('article_editions', function (Blueprint $table) {
            $table->foreign('draft_revision_id')->references('id')->on('article_revisions')->nullOnDelete();
            $table->foreign('published_revision_id')->references('id')->on('article_revisions')->nullOnDelete();
        });

        Schema::table('article_recoveries', function (Blueprint $table) {
            $table->foreignId('edition_id')->nullable()->after('article_id')->constrained('article_editions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('article_recoveries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('edition_id');
        });
        Schema::table('article_editions', function (Blueprint $table) {
            $table->dropForeign(['draft_revision_id']);
            $table->dropForeign(['published_revision_id']);
        });
        Schema::table('article_revisions', function (Blueprint $table) {
            $table->dropIndex(['article_id', 'edition_id', 'version']);
            $table->dropConstrainedForeignId('edition_id');
        });
        Schema::dropIfExists('article_editions');
        Schema::dropIfExists('help_versions');
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn('help_version_label');
        });
    }
};
