<?php

namespace ApiMedia\Templates\Tests;

use ApiMedia\Templates\TemplateDefinition;
use ApiMedia\Templates\TemplateRegistry;
use ApiMedia\Templates\TemplateResponseTransformer;
use ApiMedia\Templates\TemplateStorage;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use RuntimeException;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\TypeScriptTransformerConfig;
use Workbench\App\Data\ArticleData;
use Workbench\App\Data\GalleryData;
use Workbench\App\Data\HeroData;
use Workbench\App\Filament\ArticleResource\CreateArticle;
use Workbench\App\Filament\ArticleResource\EditArticle;
use Workbench\App\Models\Article;

final class TemplateResponseTest extends TestCase
{
    use RefreshDatabase;
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    protected function beforeRefreshingDatabase(): void
    {
        $database = DB::connection()->getDatabaseName();
        if ($database !== ':memory:' && ! str_ends_with($database, '_test')) {
            throw new RuntimeException('Template response tests require a dedicated database ending in _test.');
        }
    }

    #[Test]
    public function a_definition_can_publish_and_validate_fields_resolved_from_the_owner(): void
    {
        $definition = new TemplateDefinition(
            'external',
            'External',
            'star',
            'info',
            HeroData::class,
            static fn (): array => [],
            resolvePayload: static fn (Article $owner, array $stored): array => [
                'headline' => $owner->title,
                ...$stored,
            ],
        );
        $this->app->instance(TemplateRegistry::class, new TemplateRegistry([$definition], ['external']));
        $storage = app(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'External headline']), 'external');

        $this->assertNull($storage->read($article, 'external'));
        $this->getJson('/api/articles/'.$article->getKey())->assertOk()
            ->assertJsonPath('data', ['headline' => 'External headline', 'template' => 'external']);

        $this->expectException(ValidationException::class);
        $storage->save($article, 'external', ['external' => ['headline' => null]]);
    }

    #[Test]
    public function changing_owner_fields_revalidates_an_active_owner_derived_payload_without_a_json_write(): void
    {
        $definition = new TemplateDefinition(
            'external',
            'External',
            'star',
            'info',
            HeroData::class,
            static fn (): array => [],
            resolvePayload: static fn (Article $owner): array => ['headline' => $owner->title],
        );
        $this->app->instance(TemplateRegistry::class, new TemplateRegistry([$definition], ['external']));
        $storage = app(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Original']), 'external');
        $article = $storage->save($article->fill(['title' => 'Updated']), 'external');

        try {
            $storage->save($article->fill(['title' => '']), 'external');
            $this->fail('An invalid owner-derived headline became public.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('headline', $exception->errors());
        }

        $this->assertNull($storage->read($article, 'external'));
        $this->getJson('/api/articles/'.$article->getKey())->assertOk()
            ->assertJsonPath('title', 'Updated')
            ->assertJsonPath('data.headline', 'Updated');

        $this->app->instance(TemplateRegistry::class, new TemplateRegistry([$definition]));
        $saved = app(TemplateStorage::class)->save($article, 'external');

        $this->assertSame('external', $saved->template);
        $this->assertSame('', $saved->fresh()->title);
    }

    #[Test]
    public function an_incomplete_saved_draft_cannot_be_published_by_direct_storage_calls(): void
    {
        $storage = app(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Original']), 'simple', ['hero' => []]);

        try {
            $storage->save($article->fill(['title' => 'Changed']), 'hero');
            $this->fail('An incomplete draft became public.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('headline', $exception->errors());
        }

        $this->getJson('/api/articles/'.$article->getKey())->assertOk()
            ->assertJsonPath('title', 'Original')->assertJsonPath('template', 'simple');
    }

    #[Test]
    public function registered_data_retains_its_class_level_typescript_contract(): void
    {
        $variant = new TemplateDefinition('status', 'Status', 'star', 'info', StatusData::class, static fn (): array => []);
        $this->app->instance(TemplateRegistry::class, new TemplateRegistry([$variant]));
        $transformer = new TemplateResponseTransformer(app(TypeScriptTransformerConfig::class));
        $response = $transformer->transform(new ReflectionClass(ArticleData::class), 'ArticleData');

        $this->assertStringContainsString("'ready'", $response->transformed);
    }

    #[Test]
    public function the_workbench_endpoint_publishes_only_the_template_saved_through_filament(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('workbench'));
        $body = [
            'type' => 'doc',
            'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Published body']]]],
        ];
        Livewire::test(CreateArticle::class)
            ->set('data.title', 'Article')
            ->set('data.templateEditor.active', 'hero')
            ->set('data.templateEditor.drafts.hero.headline', '')
            ->set('data.templateEditor.active', 'simple')
            ->set('data.templateEditor.drafts.simple.body', $body)
            ->call('create')
            ->assertHasNoFormErrors();

        $article = Article::query()->sole();
        $url = '/api/articles/'.$article->getRouteKey();
        $this->getJson($url)->assertOk()->assertExactJson([
            'id' => $article->getKey(),
            'title' => 'Article',
            'template' => 'simple',
            'data' => ['template' => 'simple', 'body' => '<p>Published body</p>'],
        ]);

        $page = Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->set('data.templateEditor.active', 'hero')
            ->call('save')
            ->assertHasFormErrors(['templateEditor.drafts.hero.headline' => 'required']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.body', '<p>Published body</p>');

        $page->set('data.templateEditor.drafts.hero.headline', 'Published headline')
            ->call('save')
            ->assertHasNoFormErrors();
        $this->getJson($url)->assertOk()->assertExactJson([
            'id' => $article->getKey(),
            'title' => 'Article',
            'template' => 'hero',
            'data' => ['template' => 'hero', 'headline' => 'Published headline'],
        ]);

        $page->set('data.templateEditor.active', null)
            ->call('save')
            ->assertHasNoFormErrors();
        $this->getJson($url)->assertOk()->assertExactJson([
            'id' => $article->getKey(),
            'title' => 'Article',
            'template' => null,
            'data' => null,
        ]);
    }

    #[Test]
    public function a_new_registration_publishes_its_concrete_dto_and_mapped_fields(): void
    {
        config(['workbench.gallery_template' => true]);
        Filament::setCurrentPanel(Filament::getPanel('workbench'));

        Livewire::test(CreateArticle::class)
            ->set('data.title', 'Gallery')
            ->set('data.templateEditor.active', 'gallery')
            ->set('data.templateEditor.drafts.gallery.imageCount', 3)
            ->call('create')
            ->assertHasNoFormErrors();

        $article = Article::query()->sole();
        $storage = app(TemplateStorage::class);
        $this->assertInstanceOf(GalleryData::class, $storage->published($article)['data']);

        $this->getJson('/api/articles/'.$article->getRouteKey())->assertOk()->assertExactJson([
            'id' => $article->getKey(),
            'title' => 'Gallery',
            'template' => 'gallery',
            'data' => ['template' => 'gallery', 'image_count' => 3],
        ]);
    }

    #[Test]
    public function a_registered_but_unselectable_template_still_uses_its_current_dto(): void
    {
        $article = app(TemplateStorage::class)->save(new Article(['title' => 'Archived']), 'hero', [
            'hero' => ['headline' => 'Keep', 'body' => 'Old field', 'template' => 'old-key'],
        ]);
        $this->app->instance(TemplateRegistry::class, new TemplateRegistry(
            array_values(app(TemplateRegistry::class)->all()),
        ));

        $this->getJson('/api/articles/'.$article->getRouteKey())->assertOk()->assertExactJson([
            'id' => $article->getKey(),
            'title' => 'Archived',
            'template' => 'hero',
            'data' => ['template' => 'hero', 'headline' => 'Keep'],
        ]);
    }
}

#[LiteralTypeScriptType(['status' => "'ready'"])]
final class StatusData extends Data
{
    public string $status = 'ready';
}
