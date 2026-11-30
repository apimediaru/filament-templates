<?php

namespace ApiMedia\Templates\Tests;

use ApiMedia\Templates\Filament\TemplateEditor;
use ApiMedia\Templates\Storage\TemplateStorage;
use ApiMedia\Templates\TemplateDefinition;
use ApiMedia\Templates\TemplateRegistry;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Text;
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
use Workbench\App\Filament\NewsResource\ListNews;
use Workbench\App\Models\Article;
use Workbench\App\Models\LandingPage;
use Workbench\App\Models\News;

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
    public function independently_saved_components_mount_only_for_the_active_template(): void
    {
        $templates = app(TemplateRegistry::class)->all();
        $templates['simple'] = new TemplateDefinition(
            'simple',
            'Simple',
            'heroicon-o-star',
            'info',
            $templates['simple']->dataClass,
            $templates['simple']->schema(...),
            activeSchema: static fn (): array => [Text::make('Separate editor')],
        );
        $this->app->instance(TemplateRegistry::class, new TemplateRegistry(array_values($templates), ['simple', 'hero']));

        Livewire::test(CreateArticle::class)
            ->set('data.templateEditor.active', 'simple')
            ->assertSee('Separate editor')
            ->set('data.templateEditor.drafts.simple.body', $this->richText('Keep draft'))
            ->set('data.templateEditor.active', 'hero')
            ->assertDontSee('Separate editor')
            ->set('data.templateEditor.active', 'simple')
            ->assertSee('Separate editor')
            ->assertSet('data.templateEditor.drafts.simple.body.content.0.content.0.text', 'Keep draft');
    }

    #[Test]
    public function a_template_without_form_fields_can_be_selected_without_storing_an_empty_payload(): void
    {
        $this->replaceTemplateSchema(static fn (): array => []);

        Livewire::test(CreateArticle::class)
            ->set('data.title', 'Article')
            ->set('data.templateEditor.active', 'simple')
            ->call('create')
            ->assertHasNoFormErrors();

        $article = Article::query()->sole();
        $this->assertSame('simple', $article->template);
        $this->assertNull(app(TemplateStorage::class)->read($article, 'simple'));
    }

    #[Test]
    public function a_default_applies_only_to_new_owners_and_only_when_available(): void
    {
        $article = Article::create(['title' => 'Without a template']);

        TemplateEditor::configureUsing(
            static fn (TemplateEditor $editor) => $editor->defaultTemplate('simple'),
            function () use ($article): void {
                Livewire::test(CreateArticle::class)->assertSet('data.templateEditor.active', 'simple');
                Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
                    ->assertSet('data.templateEditor.active', null);
            },
        );

        TemplateEditor::configureUsing(
            static fn (TemplateEditor $editor) => $editor->defaultTemplate('unregistered'),
            static fn () => Livewire::test(CreateArticle::class)->assertSet('data.templateEditor.active', null),
        );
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
            ->assertSeeHtml('id="form.templateEditor.template-hero.headline"')
            ->assertDontSeeHtml('id="form.templateEditor.template-simple.body"')
            ->set('data.templateEditor.drafts.hero.headline', 'Hero title')
            ->set('data.templateEditor.active', 'simple')
            ->assertSeeHtml('id="form.templateEditor.template-simple.body"')
            ->assertDontSeeHtml('id="form.templateEditor.template-hero.headline"')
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
            ->set('data.templateEditor.active', '')
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull($article->fresh()->template);
        $this->assertSame(['body' => '<p>Unsaved revision</p>'], $storage->read($article, 'simple'));
        $this->assertSame(['headline' => null], $storage->read($article, 'hero'));
    }

    #[Test]
    public function a_bundled_first_selection_loads_saved_content_before_saving(): void
    {
        $storage = app(TemplateStorage::class);
        $simple = ['body' => '<p>Saved Simple</p>', 'legacy' => 'Keep'];
        $article = $storage->save(new Article(['title' => 'Article']), 'hero', [
            'hero' => ['headline' => 'Hero'],
            'simple' => $simple,
        ]);

        $page = Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()]);
        $data = $page->get('data');
        $data['templateEditor']['active'] = 'simple';

        $page->update([['method' => 'save', 'params' => []]], ['data' => $data])
            ->assertHasNoFormErrors()
            ->assertSet('data.templateEditor.drafts.simple.body.content.0.content.0.text', 'Saved Simple');

        $this->assertSame('simple', $article->fresh()->template);
        $this->assertSame($simple, $storage->read($article, 'simple'));

        $page = Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()]);
        $data = $page->get('data');
        $data['templateEditor']['active'] = 'hero';

        $page->update([['method' => 'save', 'params' => []]], ['data' => $data])
            ->assertHasNoFormErrors()
            ->assertSet('data.templateEditor.drafts.hero.headline', 'Hero');

        $this->assertSame('hero', $article->fresh()->template);
        $this->assertSame(['headline' => 'Hero'], $storage->read($article, 'hero'));
    }

    #[Test]
    public function a_bundled_first_selection_validates_and_saves_input_already_in_the_update(): void
    {
        $storage = app(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Article']), 'simple', [
            'simple' => ['body' => '<p>Saved Simple</p>'],
        ]);

        $page = Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()]);
        $data = $page->get('data');
        $data['templateEditor']['active'] = 'hero';
        $data['templateEditor']['drafts']['hero']['headline'] = 'Bundled Hero';

        $page->update([['method' => 'save', 'params' => []]], ['data' => $data])
            ->assertHasNoFormErrors();

        $this->assertSame('hero', $article->fresh()->template);
        $this->assertSame(['headline' => 'Bundled Hero'], $storage->read($article, 'hero'));

        Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->assertSet('data.templateEditor.drafts.hero.headline', 'Bundled Hero');
    }

    #[Test]
    public function a_bundled_first_selection_preserves_an_unsubmitted_nested_sibling(): void
    {
        $this->replaceTemplateSchema(static fn (): array => [
            TextInput::make('meta.title'),
            TextInput::make('meta.description'),
        ]);
        $storage = app(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Article']), 'hero', [
            'hero' => ['headline' => 'Hero'],
            'simple' => ['meta' => ['title' => 'Original', 'description' => 'Keep']],
        ]);

        $page = Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()]);
        $data = $page->get('data');
        $data['templateEditor']['active'] = 'simple';
        $data['templateEditor']['drafts']['simple'] = ['meta' => ['title' => 'Edited']];

        $page->update([['method' => 'save', 'params' => []]], ['data' => $data])
            ->assertHasNoFormErrors();

        $this->assertSame('simple', $article->fresh()->template);
        $this->assertSame(['meta' => ['title' => 'Edited', 'description' => 'Keep']], $storage->read($article, 'simple'));
    }

    #[Test]
    public function a_bundled_first_selection_merges_nested_fields_and_replaces_whole_values(): void
    {
        $this->replaceTemplateSchema(static fn (): array => [
            Group::make([
                TextInput::make('title'),
                TextInput::make('description'),
                TextInput::make('subtitle'),
            ])->statePath('meta'),
            TextInput::make('meta.summary'),
            RichEditor::make('body'),
            KeyValue::make('attributes'),
            TagsInput::make('tags'),
        ]);
        $storage = app(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Article']), 'hero', [
            'hero' => ['headline' => 'Hero'],
            'simple' => [
                'meta' => ['title' => 'Original', 'description' => 'Keep', 'subtitle' => 'Clear', 'summary' => 'Erase'],
                'body' => '<p>Original</p><p>Remove</p>',
                'attributes' => ['keep' => 'Before', 'remove' => 'Remove'],
                'tags' => ['Before', 'Remove'],
            ],
        ]);

        $page = Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()]);
        $data = $page->get('data');
        $data['templateEditor']['active'] = 'simple';
        $data['templateEditor']['drafts']['simple'] = [
            'meta' => ['title' => 'Edited', 'subtitle' => null, 'summary' => ''],
            'body' => $this->richText('Edited body'),
            'attributes' => [],
            'tags' => ['After'],
        ];

        $page->update([['method' => 'save', 'params' => []]], ['data' => $data])
            ->assertHasNoFormErrors();

        $this->assertSame('simple', $article->fresh()->template);
        $saved = $storage->read($article, 'simple');
        $this->assertSame(['title' => 'Edited', 'description' => 'Keep', 'subtitle' => null, 'summary' => null], $saved['meta']);
        $this->assertSame('<p>Edited body</p>', $saved['body']);
        $this->assertSame([], $saved['attributes']);
        $this->assertSame(['After'], $saved['tags']);
    }

    #[Test]
    public function an_unchecked_consent_only_blocks_saving_when_its_template_is_active(): void
    {
        $this->replaceTemplateSchema(static fn (): array => [
            TextInput::make('headline')->required(),
            Checkbox::make('consent')->rules(['accepted']),
        ], key: 'hero');

        Livewire::test(CreateArticle::class)
            ->set('data.title', 'Article')
            ->set('data.templateEditor.active', 'hero')
            ->assertSet('data.templateEditor.drafts.hero.consent', false)
            ->set('data.templateEditor.active', 'simple')
            ->call('create')
            ->assertHasNoFormErrors();

        $article = Article::query()->sole();
        $this->assertSame('simple', $article->template);

        $page = Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->set('data.templateEditor.active', 'hero')
            ->set('data.templateEditor.drafts.hero.headline', 'Hero')
            ->call('save')
            ->assertHasFormErrors(['templateEditor.drafts.hero.consent' => 'accepted']);
        $this->assertSame('simple', $article->fresh()->template);

        $page->set('data.templateEditor.drafts.hero.consent', true)
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('hero', $article->fresh()->template);
        $this->assertSame(['headline' => 'Hero', 'consent' => true], app(TemplateStorage::class)->read($article, 'hero'));
    }

    #[Test]
    public function inactive_drafts_allow_empty_required_rich_text_but_validate_supplied_arrays(): void
    {
        $this->replaceTemplateSchema(static fn (): array => [
            RichEditor::make('body')->required(),
            KeyValue::make('meta')->rules(['required_array_keys:title']),
            TextInput::make('approval')->rules(['accepted']),
            TagsInput::make('confirmations')->nestedRecursiveRules(['accepted']),
        ]);
        $emptyDocument = ['type' => 'doc', 'content' => [['type' => 'paragraph']]];
        $page = Livewire::test(CreateArticle::class)
            ->set('data.title', 'Article')
            ->set('data.templateEditor.active', 'simple')
            ->set('data.templateEditor.drafts.simple.body', $emptyDocument)
            ->set('data.templateEditor.drafts.simple.meta', ['description' => 'Missing title'])
            ->set('data.templateEditor.drafts.simple.approval', 'no')
            ->set('data.templateEditor.drafts.simple.confirmations', ['', 'no'])
            ->set('data.templateEditor.active', 'hero')
            ->set('data.templateEditor.drafts.hero.headline', 'Hero');

        $page->call('create')
            ->assertHasFormErrors([
                'templateEditor.drafts.simple.meta' => 'required_array_keys',
                'templateEditor.drafts.simple.approval' => 'accepted',
                'templateEditor.drafts.simple.confirmations.1' => 'accepted',
            ])
            ->assertHasNoFormErrors(['templateEditor.drafts.simple.body', 'templateEditor.drafts.simple.confirmations.0']);

        $page->set('data.templateEditor.drafts.simple.meta', ['title' => 'Title'])
            ->set('data.templateEditor.drafts.simple.approval', '')
            ->set('data.templateEditor.drafts.simple.confirmations', ['yes'])
            ->set('data.templateEditor.active', 'simple')
            ->call('create')
            ->assertHasFormErrors(['templateEditor.drafts.simple.body']);

        $page->set('data.templateEditor.active', 'hero')
            ->call('create')
            ->assertHasNoFormErrors();

        $article = Article::query()->sole();
        $this->assertSame('hero', $article->template);
        $this->assertSame([
            'body' => '<p></p>',
            'meta' => ['title' => 'Title'],
            'approval' => null,
            'confirmations' => ['yes'],
        ], app(TemplateStorage::class)->read($article, 'simple'));
    }

    #[Test]
    public function an_unavailable_original_template_does_not_validate_or_replace_its_payload(): void
    {
        $storage = app(TemplateStorage::class);
        $original = ['legacy' => 'Keep'];
        $article = $storage->save(new Article(['title' => 'Article']), 'simple', ['simple' => $original]);
        $this->replaceTemplateSchema(static fn (): array => [RichEditor::make('body')->required()], available: false);

        Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->assertSet('data.templateEditor.active', 'simple')
            ->assertFormFieldIsDisabled('templateEditor.template-simple.body')
            ->set('data.title', 'Renamed')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Renamed', $article->fresh()->title);
        $this->assertSame('simple', $article->fresh()->template);
        $this->assertSame($original, $storage->read($article, 'simple'));
    }

    #[Test]
    public function client_form_data_cannot_mark_an_unopened_draft_as_visited(): void
    {
        $storage = app(TemplateStorage::class);
        $simple = ['body' => '<p>Saved Simple</p>', 'legacy' => 'Keep'];
        $article = $storage->save(new Article(['title' => 'Article']), 'hero', [
            'hero' => ['headline' => 'Hero', 'legacy' => 'Keep Hero'],
            'simple' => $simple,
        ]);

        $page = Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()]);
        $data = $page->get('data');
        $data['title'] = 'Renamed';
        $data['templateEditor']['baseline'] = ['hero' => 'invalid', 'simple' => 'invalid'];
        $data['templateEditor']['drafts']['simple']['body'] = $this->richText('Unvisited');

        $page->update([['method' => 'save', 'params' => []]], ['data' => $data])
            ->assertHasNoFormErrors();

        $this->assertSame('Renamed', $article->fresh()->title);
        $this->assertSame(['headline' => 'Hero', 'legacy' => 'Keep Hero'], $storage->read($article, 'hero'));
        $this->assertSame($simple, $storage->read($article, 'simple'));

        $page->set('data.templateEditor.active', 'simple')
            ->assertSet('data.templateEditor.drafts.simple.body.content.0.content.0.text', 'Saved Simple');
    }

    #[Test]
    public function edit_formats_stored_fields_once_and_preserves_an_unchanged_payload(): void
    {
        $this->replaceTemplateSchema(static fn (): array => [
            TextInput::make('price')
                ->formatStateUsing(static fn (int $state): string => (string) ($state / 100))
                ->dehydrateStateUsing(static fn ($state): int => (int) ($state * 100)),
        ]);
        $storage = app(TemplateStorage::class);
        $original = ['price' => 12300, 'legacy' => 'Keep'];
        $article = $storage->save(new Article(['title' => 'Article']), 'simple', ['simple' => $original]);

        Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->assertSet('data.templateEditor.drafts.simple.price', '123')
            ->set('data.title', 'Renamed')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($original, $storage->read($article, 'simple'));
        $this->assertSame('Renamed', $article->fresh()->title);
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
    public function a_stale_but_unchanged_draft_does_not_replace_a_newer_payload(): void
    {
        $storage = app(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Article']), 'hero', [
            'hero' => ['headline' => 'Original'],
        ]);
        $page = Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()]);
        $newer = ['headline' => 'Newer', 'legacy' => 'Keep'];
        $storage->save($article, 'hero', ['hero' => $newer]);

        $page->set('data.title', 'Renamed')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Renamed', $article->fresh()->title);
        $this->assertSame($newer, $storage->read($article, 'hero'));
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
    public function news_is_reachable_and_uses_its_registered_templates_in_both_actions(): void
    {
        $this->get('/admin/articles')->assertOk()->assertSee('/admin/news');
        $this->get('/admin/news')->assertOk()->assertSee('Создать новость');

        $page = Livewire::test(ListNews::class);
        $page->mountAction('create')
            ->assertFormFieldExists('templateEditor.active', static fn (Select $field): bool => array_keys($field->getOptions()) === ['', 'simple'])
            ->fillForm(['title' => 'Новость', 'templateEditor.active' => 'simple'])
            ->fillForm(['templateEditor.drafts.simple.body' => $this->richText('Событие')])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $news = News::query()->sole();
        $this->getJson('/api/news/'.$news->getKey())->assertOk()
            ->assertJsonPath('data.body', '<p>Событие</p>');

        $page->mountAction(TestAction::make('edit')->table($news))
            ->assertSchemaStateSet(['templateEditor.active' => 'simple'])
            ->fillForm(['templateEditor.active' => ''])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->getJson('/api/news/'.$news->getKey())->assertOk()
            ->assertJsonPath('template', null)->assertJsonPath('data', null);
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

    private function replaceTemplateSchema(callable $schema, bool $available = true, string $key = 'simple'): void
    {
        $templates = app(TemplateRegistry::class)->all();
        $original = $templates[$key];
        $templates[$key] = new TemplateDefinition(
            $original->key,
            $original->label,
            $original->icon,
            $original->color,
            $original->dataClass,
            $schema,
        );
        $this->app->instance(TemplateRegistry::class, new TemplateRegistry(
            array_values($templates),
            $available ? ['simple', 'hero'] : ['hero'],
        ));
    }

    private function richText(string $text): array
    {
        return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
    }
}
