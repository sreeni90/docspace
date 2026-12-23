<?php

namespace Tests\Feature\Docs;

use App\Actions\Docs\ManageVersions;
use App\Actions\Docs\PublishRevision;
use App\Actions\Docs\SaveDraft;
use App\Actions\Docs\StartEdition;
use App\Enums\Role;
use App\Models\Article;
use App\Models\ArticleEdition;
use App\Models\ArticleFeedback;
use App\Models\DocCollection;
use App\Models\Workspace;
use App\Support\Docs\HelpCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Concerns\BuildsDocs;
use Tests\TestCase;

/** Help centers in more than one language. */
class LocalizationTest extends TestCase
{
    use BuildsDocs, RefreshDatabase;

    private Workspace $workspace;

    private DocCollection $collection;

    private Article $install;

    private Article $billing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->helpCenter('acme-help', ['slug' => 'acme']);
        $this->workspace->forceFill(['help_locales' => ['es', 'te']])->save();
        $this->collection = $this->collection($this->workspace, 'Installation');
        $category = $this->category($this->workspace, $this->collection, 'Getting started');
        $this->install = $this->publishedArticle($this->workspace, $category, 'Install guide', "## Requirements\n\nUpload the release ZIP.");
        $this->billing = $this->publishedArticle($this->workspace, $category, 'Billing', 'Download your invoices.');
    }

    private function translate(Article $article, string $locale, string $title, string $markdown, ?int $versionId = null): ArticleEdition
    {
        $owner = $this->workspace->owner;
        $version = $versionId ? $this->workspace->helpVersions()->findOrFail($versionId) : null;
        $edition = app(StartEdition::class)->handle($owner, $this->workspace, $article, $version, $locale);
        $revision = app(SaveDraft::class)->handle($owner, $article, $article->latestVersion($edition), ['title' => $title, 'markdown' => $markdown], $edition);
        app(PublishRevision::class)->handle($owner, $this->workspace, $article, $revision);

        return $edition->refresh();
    }

    public function test_readers_pick_a_language_and_get_the_translation_and_a_translated_interface(): void
    {
        $this->translate($this->install, 'es', 'Guía de instalación', "## Requisitos\n\nSube el ZIP de la versión.");

        $this->get(route('help.article', ['acme-help', 'install-guide', 'lang' => 'es']))->assertOk()
            ->assertSee('<html lang="es">', false)
            ->assertSee('Guía de instalación')->assertSee('Sube el ZIP')->assertDontSee('Upload the release ZIP')
            ->assertSee('¿Te ha servido esta guía?')->assertSee('En esta página')->assertSee('Centro de ayuda')
            ->assertSee('<link rel="canonical" href="'.route('help.article', ['acme-help', 'install-guide', 'lang' => 'es']).'">', false)
            ->assertSee('hreflang="es"', false)->assertSee('hreflang="en"', false)->assertSee('hreflang="x-default"', false)
            ->assertDontSee('hreflang="te"', false)
            ->assertSee('<label for="help-language">Idioma</label>', false);

        $this->get(route('help.article', ['acme-help', 'install-guide']))->assertOk()
            ->assertSee('<html lang="en">', false)->assertSee('Upload the release ZIP')->assertDontSee('Sube el ZIP')
            ->assertSee('Did this guide help?')->assertSee('hreflang="es"', false);

        // An untranslated guide falls back to the main language, says so, and marks the text's language.
        $this->get(route('help.article', ['acme-help', 'billing', 'lang' => 'es']))->assertOk()
            ->assertSee('Download your invoices.')
            ->assertSee('Esta guía todavía no está disponible en Español, así que se muestra en English.')
            ->assertSee('<div class="doc-content" lang="en">', false)
            ->assertSee('<link rel="canonical" href="'.route('help.article', ['acme-help', 'billing']).'">', false)
            ->assertDontSee('hreflang=', false);

        $this->get(route('help.home', ['acme-help', 'lang' => 'es']))->assertOk()
            ->assertSee('¿Cómo podemos ayudarte?')->assertSee('Guía de instalación')->assertSee('Billing')
            ->assertSee(route('help.article', ['acme-help', 'install-guide', 'lang' => 'es']), false);
    }

    public function test_a_language_without_interface_strings_keeps_the_interface_in_english(): void
    {
        $this->translate($this->install, 'te', 'ఇన్‌స్టాల్ గైడ్', 'విడుదల ZIP ని అప్‌లోడ్ చేయండి.');

        $this->get(route('help.article', ['acme-help', 'install-guide', 'lang' => 'te']))->assertOk()
            ->assertSee('<html lang="te">', false)->assertSee('ఇన్‌స్టాల్ గైడ్')->assertSee('Did this guide help?');
    }

    public function test_search_uses_the_readers_language_and_falls_back_to_the_main_one(): void
    {
        $this->translate($this->install, 'es', 'Guía de instalación', 'Sube el ZIP de la versión.');

        $this->get(route('help.search', ['acme-help', 'q' => 'sube el zip', 'lang' => 'es']))->assertOk()->assertSee('Guía de instalación')->assertSee('1 resultado');
        $this->get(route('help.search', ['acme-help', 'q' => 'invoices', 'lang' => 'es']))->assertOk()->assertSee('Billing');
        $this->get(route('help.search', ['acme-help', 'q' => 'upload the release', 'lang' => 'es']))->assertOk()->assertSee('Ningún artículo publicado coincide');
        $this->get(route('help.search', ['acme-help', 'q' => 'sube el zip']))->assertOk()->assertSee('No published article matches');
    }

    public function test_writers_translate_from_the_editor_and_managers_publish(): void
    {
        $member = $this->memberOf($this->workspace);
        $this->actingAs($member)->get(route('docs.articles.edit', ['acme', $this->install->id]))->assertOk()
            ->assertSee('Translate into')->assertSee('Español');

        $this->post(route('docs.articles.editions.store', ['acme', $this->install->id]), ['locale' => 'es'])->assertStatus(303);
        $edition = ArticleEdition::query()->sole();
        $this->assertSame(['es', null], [$edition->locale, $edition->version_id]);
        $this->assertSame('Install guide', $edition->draftRevision->title);
        $this->assertStringContainsString('Upload the release ZIP', $edition->draftRevision->markdown);

        // Starting it again opens the same translation.
        $this->post(route('docs.articles.editions.store', ['acme', $this->install->id]), ['locale' => 'es'])
            ->assertRedirect(route('docs.articles.edit', ['acme', $this->install->id, 'edition' => $edition->id]));
        $this->assertSame(1, ArticleEdition::query()->count());

        // Only the help center's other languages can be translated into.
        $this->post(route('docs.articles.editions.store', ['acme', $this->install->id]), ['locale' => 'fr'])->assertStatus(422);
        $this->post(route('docs.articles.editions.store', ['acme', $this->install->id]), ['locale' => 'en'])->assertStatus(422);

        $this->put(route('docs.articles.draft', ['acme', $this->install->id]), ['base_version' => $this->install->latestVersion($edition), 'edition_id' => $edition->id, 'title' => 'Guía de instalación', 'markdown' => 'Sube el ZIP.'])->assertStatus(303);
        $this->get(route('help.article', ['acme-help', 'install-guide', 'lang' => 'es']))->assertDontSee('Sube el ZIP.');

        $draft = $edition->fresh()->draftRevision;
        $this->post(route('docs.articles.publish', ['acme', $this->install->id]), ['revision_id' => $draft->id])->assertForbidden();
        $this->actingAs($this->memberOf($this->workspace, Role::Manager))->post(route('docs.articles.publish', ['acme', $this->install->id]), ['revision_id' => $draft->id])->assertStatus(303);
        $this->post('/logout');
        $this->get(route('help.article', ['acme-help', 'install-guide', 'lang' => 'es']))->assertSee('Sube el ZIP.');
    }

    public function test_managers_choose_languages_and_translate_collection_and_category_names(): void
    {
        $owner = $this->workspace->owner;
        $this->actingAs($owner);
        $settings = ['help_slug' => 'acme-help', 'help_title' => 'Acme Help', 'help_version_label' => '', 'help_locale' => 'en'];

        $this->put(route('docs.settings', 'acme'), $settings + ['help_locales' => ['xx']])->assertSessionHasErrors('help_locales.0');
        $this->put(route('docs.settings', 'acme'), $settings + ['help_locales' => ['es', 'fr', 'de', 'it', 'pt', 'nl', 'pl', 'tr', 'hi']])->assertSessionHasErrors('help_locales');
        $this->put(route('docs.settings', 'acme'), $settings + ['help_locales' => ['es', 'en', 'hi']])->assertStatus(303);
        $this->assertSame(['en', 'es', 'hi'], $this->workspace->fresh()->helpLocales());

        $category = $this->collection->categories()->firstOrFail();
        $this->get(route('docs.library', 'acme'))->assertOk()->assertSee('Translate names')->assertSee('Other languages readers can pick');
        $this->put(route('docs.collections.translations', ['acme', $this->collection->id]), [
            'collection' => ['es' => ['title' => 'Instalación', 'description' => 'Pon el producto en marcha.'], 'hi' => ['title' => '']],
            'categories' => [$category->id => ['es' => 'Primeros pasos']],
        ])->assertStatus(303);
        $this->post('/logout');

        $this->get(route('help.home', ['acme-help', 'lang' => 'es']))->assertSee('Instalación')->assertSee('Pon el producto en marcha.')->assertSee('Primeros pasos');
        $this->get(route('help.home', ['acme-help', 'lang' => 'hi']))->assertSee('हम आपकी क्या मदद कर सकते हैं?')->assertSee('Installation')->assertSee('Getting started');
        $this->get(route('help.article', ['acme-help', 'install-guide', 'lang' => 'es']))->assertSee('Instalación')->assertSee('Primeros pasos');
        $this->get(route('help.home', 'acme-help'))->assertSee('Installation')->assertDontSee('Instalación');
    }

    public function test_switching_a_language_off_hides_it_and_keeps_its_translations(): void
    {
        $this->translate($this->install, 'es', 'Guía de instalación', 'Sube el ZIP.');
        $this->workspace->forceFill(['help_locales' => ['te']])->save();
        HelpCache::bump($this->workspace); // the library settings form does this

        $this->get(route('help.article', ['acme-help', 'install-guide', 'lang' => 'es']))->assertNotFound();
        $this->get(route('help.article', ['acme-help', 'install-guide', 'lang' => 'xx']))->assertNotFound();
        $this->get(route('help.sitemap', 'acme-help'))->assertDontSee('lang=es');

        $this->workspace->forceFill(['help_locales' => ['es']])->save();
        HelpCache::bump($this->workspace);
        $this->get(route('help.article', ['acme-help', 'install-guide', 'lang' => 'es']))->assertOk()->assertSee('Sube el ZIP.');
    }

    public function test_the_picker_keeps_the_page_and_the_version(): void
    {
        $this->translate($this->install, 'es', 'Guía de instalación', 'Sube el ZIP.');

        $this->get(route('help.switch', ['acme-help', 'lang' => 'es', 'from' => 'a:install-guide']))
            ->assertRedirect(route('help.article', ['acme-help', 'install-guide', 'lang' => 'es']));
        $this->get(route('help.switch', ['acme-help', 'lang' => '', 'from' => 'a:install-guide']))
            ->assertRedirect(route('help.article', ['acme-help', 'install-guide']));
        $this->get(route('help.switch', ['acme-help', 'lang' => 'es', 'from' => 'c:installation']))
            ->assertRedirect(route('help.collection', ['acme-help', 'installation', 'lang' => 'es']));

        app(ManageVersions::class)->keepCurrentAs($this->workspace->owner, $this->workspace, '2.x');
        $this->get(route('help.switch', ['acme-help', 'lang' => 'es', 'v' => '2-x', 'from' => 'a:install-guide']))
            ->assertRedirect(route('help.article', ['acme-help', 'install-guide', 'v' => '2-x', 'lang' => 'es']));
    }

    public function test_earlier_versions_keep_their_translations(): void
    {
        $this->translate($this->install, 'es', 'Guía de instalación', 'Necesitas PHP 8.2.');
        $version = app(ManageVersions::class)->keepCurrentAs($this->workspace->owner, $this->workspace, '2.x');
        $this->assertSame(1, ArticleEdition::query()->where('version_id', $version->id)->where('locale', 'es')->count());
        $this->translate($this->install, 'es', 'Guía de instalación', 'Necesitas PHP 8.3.');

        $this->get(route('help.article', ['acme-help', 'install-guide', 'lang' => 'es']))->assertSee('PHP 8.3')->assertDontSee('PHP 8.2');
        $this->get(route('help.article', ['acme-help', 'install-guide', 'v' => '2-x', 'lang' => 'es']))->assertSee('PHP 8.2')
            ->assertSee('Estás leyendo las guías de la versión 2.x.');

        // A guide of that version without its own translation falls back to that version's main text.
        $this->get(route('help.article', ['acme-help', 'billing', 'v' => '2-x', 'lang' => 'es']))->assertOk()->assertSee('Download your invoices.');

        // From a version's own edition, the editor offers to translate that version.
        $base = ArticleEdition::query()->where('article_id', $this->billing->id)->where('version_id', $version->id)->sole();
        $this->actingAs($this->workspace->owner)->get(route('docs.articles.edit', ['acme', $this->billing->id, 'edition' => $base->id]))
            ->assertSee('Translate version 2.x into');
        $this->post(route('docs.articles.editions.store', ['acme', $this->billing->id]), ['locale' => 'es', 'version_id' => $version->id])->assertStatus(303);
        $this->assertSame('Download your invoices.', ArticleEdition::query()->where('edition_key', ArticleEdition::key($version->id, 'es'))->where('article_id', $this->billing->id)->sole()->draftRevision->markdown);
    }

    public function test_votes_sitemap_and_cache_follow_the_language(): void
    {
        $edition = $this->translate($this->install, 'es', 'Guía de instalación', 'Sube el ZIP.');

        $this->get(route('help.article', ['acme-help', 'install-guide', 'lang' => 'es']))->assertSee('Sube el ZIP.');
        $this->get(route('help.article', ['acme-help', 'install-guide']))->assertSee('Upload the release ZIP')->assertDontSee('Sube el ZIP.');

        $this->post(route('help.vote', ['acme-help', 'install-guide']), ['revision_id' => $this->install->published_revision_id, 'helpful' => 1, 'lang' => 'es'])
            ->assertSessionHas('help_status', 'Esta guía se actualizó mientras la leías. Lee la nueva versión antes de votar.');
        $this->post(route('help.vote', ['acme-help', 'install-guide']), ['revision_id' => $edition->published_revision_id, 'helpful' => 1, 'lang' => 'es'])
            ->assertRedirect(route('help.article', ['acme-help', 'install-guide', 'lang' => 'es']).'#feedback')
            ->assertSessionHas('help_status', 'Gracias por tu opinión.');
        $this->assertSame($edition->published_revision_id, (int) ArticleFeedback::query()->sole()->revision_id);

        $this->get(route('help.sitemap', 'acme-help'))->assertOk()
            ->assertSee(e(route('help.article', ['acme-help', 'install-guide', 'lang' => 'es'])), false)
            ->assertDontSee(e(route('help.article', ['acme-help', 'billing', 'lang' => 'es'])), false);
    }

    /** Every interface string of the help center has a translation in each shipped language. */
    public function test_shipped_interface_languages_cover_every_help_center_string(): void
    {
        $sources = collect(File::allFiles(resource_path('views/help')))->map->getPathname()
            ->push(resource_path('views/components/layouts/help.blade.php'), app_path('Http/Controllers/Help/HelpController.php'));
        $keys = [];
        foreach ($sources as $file) {
            preg_match_all("/(?:__|trans_choice)\\('((?:[^'\\\\]|\\\\.)+)'/", File::get($file), $m);
            $keys = [...$keys, ...$m[1]];
        }
        $keys = array_values(array_unique($keys));
        $this->assertGreaterThan(30, count($keys));

        foreach (array_diff(config('docspace.ui_locales'), ['en']) as $locale) {
            $strings = json_decode(File::get(lang_path($locale.'.json')), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame([], array_values(array_diff($keys, array_keys($strings))), "Missing $locale strings");
            foreach ($strings as $key => $value) {
                preg_match_all('/:[a-z]+/', $key, $placeholders);
                foreach ($placeholders[0] as $placeholder) {
                    $this->assertStringContainsString($placeholder, $value, "$locale: \"$key\" lost $placeholder");
                }
            }
        }
    }
}
