<?php

namespace ApiMedia\Templates\Tests;

use ApiMedia\Templates\TemplateDefinition;
use ApiMedia\Templates\TemplateRegistry;
use ApiMedia\Templates\TemplateStorage;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Workbench\App\Data\HeroData;
use Workbench\App\Filament\ArticleResource\CreateArticle;
use Workbench\App\Filament\ArticleResource\EditArticle;
use Workbench\App\Filament\ArticleResource\ListArticles;
use Workbench\App\Filament\ArticleResource\ViewArticle;
use Workbench\App\Filament\LandingPageResource\ArticlesRelationManager;
use Workbench\App\Filament\LandingPageResource\EditLandingPage;
use Workbench\App\Models\Article;
use Workbench\App\Models\LandingPage;

final class TemplateEditorTest extends TestCase
{
    use RefreshDatabase;
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('workbench'));
    }

    protected function beforeRefreshingDatabase(): void
    {
        $database = DB::connection()->getDatabaseName();

        if ($database !== ':memory:' && ! str_ends_with($database, '_test')) {
            throw new RuntimeException('Template editor tests require a dedicated database ending in _test.');
        }
    }

    #[Test]
    public function full_create_and_edit_preserve_both_drafts_including_a_cleared_field(): void
    {
        $body = $this->richText('First body');
        $page = Livewire::test(CreateArticle::class);
        $state = $page->get('data');
        $state['title'] = 'Article';
        $state['templateEditor']['active'] = 'simple';

        $page->set('data', $state)
            ->set('data.templateEditor.drafts.simple.body', $body)
            ->set('data.templateEditor.active', 'hero')
            ->set('data.templateEditor.drafts.hero.headline', 'Hero title')
            ->set('data.templateEditor.active', 'simple')
            ->assertSet('data.templateEditor.drafts.simple.body', $body)
            ->call('create')
            ->assertHasNoFormErrors();

        $article = Article::query()->sole();
        $storage = app(TemplateStorage::class);
        $this->assertSame('simple', $article->template);
        $this->assertSame(['body' => '<p>First body</p>'], $storage->read($article, 'simple'));
        $this->assertSame(['headline' => 'Hero title'], $storage->read($article, 'hero'));

        Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->assertSet('data.templateEditor.active', 'simple')
            ->assertSet('data.templateEditor.drafts.simple.body.content.0.content.0.text', 'First body')
            ->set('data.templateEditor.drafts.simple.body', ['type' => 'doc', 'content' => [['type' => 'paragraph']]])
            ->set('data.templateEditor.active', 'hero')
            ->assertSet('data.templateEditor.drafts.hero.headline', 'Hero title')
            ->set('data.templateEditor.active', 'simple')
            ->assertSet('data.templateEditor.drafts.simple.body.content', [['type' => 'paragraph']])
            ->set('data.templateEditor.active', 'hero')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('hero', $article->fresh()->template);
        $this->assertSame(['body' => '<p></p>'], $storage->read($article, 'simple'));
    }

    #[Test]
    public function only_the_active_template_requires_its_publication_fields(): void
    {
        $storage = app(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Article']), 'simple', [
            'simple' => ['body' => '<p>Published</p>'],
            'hero' => ['headline' => 'Clear this'],
        ]);

        Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->set('data.templateEditor.active', 'hero')
            ->set('data.templateEditor.drafts.hero.headline', '')
            ->set('data.templateEditor.active', 'simple')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('simple', $article->fresh()->template);
        $this->assertSame(['headline' => null], $storage->read($article, 'hero'));

        $page = Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->set('data.templateEditor.drafts.simple.body', $this->richText('Unsaved revision'))
            ->set('data.templateEditor.active', 'hero')
            ->call('save')
            ->assertHasFormErrors(['templateEditor.drafts.hero.headline' => 'required'])
            ->assertSet('data.templateEditor.active', 'hero')
            ->assertSet('data.templateEditor.drafts.hero.headline', null);

        $this->assertSame('simple', $article->fresh()->template);
        $this->assertSame(['body' => '<p>Published</p>'], $storage->read($article, 'simple'));

        $page->set('data.templateEditor.active', 'simple')
            ->assertSet('data.templateEditor.drafts.simple.body.content.0.content.0.text', 'Unsaved revision')
            ->set('data.templateEditor.active', null)
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull($article->fresh()->template);
        $this->assertSame(['body' => '<p>Unsaved revision</p>'], $storage->read($article, 'simple'));
        $this->assertSame(['headline' => null], $storage->read($article, 'hero'));
    }

    #[Test]
    public function saving_again_on_the_same_edit_page_can_restore_the_original_value(): void
    {
        $storage = app(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Article']), 'hero', [
            'hero' => ['headline' => 'Original'],
        ]);

        $page = Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->set('data.templateEditor.drafts.hero.headline', 'Revision')
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNoRedirect();
        $this->assertSame(['headline' => 'Revision'], $storage->read($article, 'hero'));

        $page->set('data.templateEditor.drafts.hero.headline', 'Original')
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(['headline' => 'Original'], $storage->read($article, 'hero'));
    }

    #[Test]
    public function switching_does_not_rewrite_unchanged_or_unvisited_template_data(): void
    {
        $registry = app(TemplateRegistry::class);
        $extra = new TemplateDefinition(
            'extra.variant',
            'Extra',
            'heroicon-o-star',
            'info',
            HeroData::class,
            static fn (): array => [TextInput::make('headline')],
        );
        $this->app->instance(TemplateRegistry::class, new TemplateRegistry(
            [...array_values($registry->all()), $extra],
            [...array_keys($registry->forModel(Article::class)), $extra->key],
        ));

        $unused = ['headline' => 'Extra headline', 'legacy' => 'Extra legacy data'];
        $unchanged = ['body' => '<p>Saved body</p>', 'legacy' => 'Simple legacy data'];
        $storage = app(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Article']), 'simple', [
            'simple' => $unchanged,
            'extra.variant' => $unused,
        ]);

        Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->set('data.templateEditor.active', 'hero')
            ->set('data.templateEditor.drafts.hero.headline', 'Hero published')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('hero', $article->fresh()->template);
        $this->assertSame($unchanged, $storage->read($article, 'simple'));
        $this->assertSame($unused, $storage->read($article, 'extra.variant'));

        Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->set('data.templateEditor.active', 'extra.variant')
            ->assertSet('data.templateEditor.drafts.extra%2Evariant.headline', 'Extra headline');
    }

    #[Test]
    public function root_table_links_to_edit_and_view_and_can_delete_the_article(): void
    {
        $storage = app(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Article']), 'simple', [
            'simple' => ['body' => '<p>Saved body</p>'],
        ]);

        $this->get('/admin/articles')->assertOk()
            ->assertSee('/admin/articles/'.$article->getRouteKey().'/edit');
        $this->get('/admin/articles/'.$article->getRouteKey())->assertOk()->assertSee('Saved body');
        Livewire::test(ViewArticle::class, ['record' => $article->getRouteKey()])
            ->assertFormFieldIsDisabled('templateEditor.active')
            ->assertFormFieldIsDisabled('templateEditor.template-simple.body');
        $this->assertSame('simple', $article->fresh()->template);
        $this->assertSame(['body' => '<p>Saved body</p>'], $storage->read($article, 'simple'));

        Livewire::test(ListArticles::class)
            ->callAction(TestAction::make('delete')->table($article))
            ->assertHasNoActionErrors();
        $this->assertModelMissing($article);
        $this->assertNull($storage->read($article, 'simple'));
    }

    #[Test]
    public function manager_modals_create_and_edit_related_articles_with_both_drafts(): void
    {
        $landing = LandingPage::create(['title' => 'Landing']);
        $manager = Livewire::test(ArticlesRelationManager::class, [
            'ownerRecord' => $landing,
            'pageClass' => EditLandingPage::class,
        ]);

        $manager->mountAction(TestAction::make('create')->table())
            ->fillForm(['title' => 'Related article', 'templateEditor.active' => 'simple'])
            ->fillForm(['templateEditor.drafts.simple.body' => $this->richText('Modal body')])
            ->fillForm(['templateEditor.active' => 'hero'])
            ->fillForm(['templateEditor.drafts.hero.headline' => 'Modal headline'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $article = $landing->articles()->sole();
        $storage = app(TemplateStorage::class);
        $this->assertSame('hero', $article->template);
        $this->assertSame(['body' => '<p>Modal body</p>'], $storage->read($article, 'simple'));

        $manager->mountAction(TestAction::make('edit')->table($article))
            ->assertSchemaStateSet(['templateEditor.active' => 'hero', 'templateEditor.drafts.hero.headline' => 'Modal headline'])
            ->fillForm(['templateEditor.active' => 'simple'])
            ->assertSchemaStateSet(['templateEditor.drafts.simple.body.content.0.content.0.text' => 'Modal body'])
            ->fillForm(['templateEditor.drafts.simple.body' => $this->richText('Edited in modal')])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $manager->mountAction(TestAction::make('edit')->table($article))
            ->assertSchemaStateSet(['templateEditor.active' => 'simple', 'templateEditor.drafts.simple.body.content.0.content.0.text' => 'Edited in modal'])
            ->fillForm(['templateEditor.active' => 'hero'])
            ->assertSchemaStateSet(['templateEditor.drafts.hero.headline' => 'Modal headline']);
        $this->assertSame('simple', $article->fresh()->template);

        $manager->unmountAction()
            ->callAction(TestAction::make('delete')->table($article))
            ->assertHasNoActionErrors();
        $this->assertModelMissing($article);
    }

    private function richText(string $text): array
    {
        return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
    }
}
