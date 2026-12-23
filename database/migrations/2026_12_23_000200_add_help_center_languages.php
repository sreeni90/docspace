<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            // The language articles are written in, and the other languages readers can pick.
            $table->string('help_locale', 12)->default('en')->after('help_version_label');
            $table->json('help_locales')->nullable()->after('help_locale');
        });

        // Translated collection and category names.
        Schema::create('doc_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type', 20); // collection, category
            $table->unsignedBigInteger('subject_id');
            $table->string('locale', 12);
            $table->string('title', 120);
            $table->string('description', 300)->nullable();
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id', 'locale']);
            $table->index(['workspace_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doc_translations');
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn(['help_locale', 'help_locales']);
        });
    }
};
