<?php

namespace ApiMedia\Templates\Tests;

use ApiMedia\Templates\Storage\TemplateStorage;
use ApiMedia\Templates\TemplateDefinition;
use ApiMedia\Templates\TemplateRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Workbench\App\Data\SimpleData;
use Workbench\App\Models\Article;
use Workbench\App\Models\LandingPage;
use Workbench\App\Models\News;

final class OwnerStorageTest extends TestCase
{
    use RefreshDatabase;
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    protected function beforeRefreshingDatabase(): void
    {
        $database = DB::connection()->getDatabaseName();

        if ($database !== ':memory:' && ! str_ends_with($database, '_test')) {
            throw new RuntimeException('Owner storage tests require a dedicated database ending in _test.');
        }
    }

    #[Test]
    public function news_can_be_published_from_code_only_with_its_registered_templates(): void
    {
        $storage = app(TemplateStorage::class);
        $news = $storage->save(new News(['title' => 'Объявление']), 'simple', [
            'simple' => ['body' => 'Текст новости'],
        ]);

        $this->getJson('/api/news/'.$news->getKey())->assertOk()->assertExactJson([
            'id' => $news->getKey(),
            'title' => 'Объявление',
            'template' => 'simple',
            'data' => ['body' => 'Текст новости', 'template' => 'simple'],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $storage->save($news, 'hero', ['hero' => ['headline' => 'Заголовок']]);
    }

    #[Test]
    public function migrations_enforce_owner_key_uniqueness_and_cascade_direct_deletes(): void
    {
        DB::table('articles')->insert(['id' => 1, 'title' => 'Article']);
        DB::table('landing_pages')->insert([
            ['id' => 1, 'title' => 'Parent', 'parent_id' => null],
            ['id' => 2, 'title' => 'Child', 'parent_id' => 1],
        ]);

        $row = ['owner_id' => 1, 'template_key' => 'hero', 'data' => '{}'];
        DB::table('article_template_data')->insert($row);
        DB::table('landing_page_template_data')->insert([$row, [...$row, 'owner_id' => 2]]);

        foreach (['article_template_data', 'landing_page_template_data'] as $table) {
            try {
                DB::transaction(fn () => DB::table($table)->insert($row));
                $this->fail('The database accepted a duplicate owner and template pair.');
            } catch (QueryException $exception) {
                $this->assertSame(DB::getDriverName() === 'pgsql' ? '23505' : '23000', $exception->errorInfo[0]);
            }

            try {
                DB::transaction(fn () => DB::table($table)->insert([...$row, 'owner_id' => 999]));
                $this->fail('The database accepted a template without an owner.');
            } catch (QueryException $exception) {
                $this->assertSame(DB::getDriverName() === 'pgsql' ? '23503' : '23000', $exception->errorInfo[0]);
            }
        }

        DB::delete('delete from landing_pages where id = ?', [1]);
        $this->assertDatabaseCount('landing_pages', 0);
        $this->assertDatabaseCount('landing_page_template_data', 0);
        $this->assertDatabaseCount('article_template_data', 1);

        DB::delete('delete from articles where id = ?', [1]);
        $this->assertDatabaseCount('article_template_data', 0);
    }

    #[Test]
    public function it_saves_changed_data_for_one_owner_and_can_clear_and_restore_the_active_key(): void
    {
        $storage = $this->app->make(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Article']), 'simple', [
            'simple' => ['body' => 'Text'],
            'hero' => ['headline' => 'Draft'],
        ]);
        $landing = $storage->save((new LandingPage(['title' => 'Landing']))->forceFill(['id' => $article->id]), 'hero', [
            'hero' => ['headline' => 'Landing only'],
        ]);

        $article = $storage->save($article->fill(['title' => 'Revised article']), 'hero', [
            'hero' => ['headline' => 'Published'],
        ]);
        $this->assertSame('Revised article', $article->fresh()->title);
        $this->assertSame('hero', $article->fresh()->template);
        $this->assertSame(['body' => 'Text'], $storage->read($article, 'simple'));
        $this->assertSame(['headline' => 'Published'], $storage->read($article, 'hero'));
        $this->assertSame(['headline' => 'Landing only'], $storage->read($landing, 'hero'));

        $article = $storage->save($article, null);
        $this->assertNull($article->fresh()->template);
        $article = $storage->save($article, 'hero');
        $this->assertSame('hero', $article->fresh()->template);
        $this->assertSame(['headline' => 'Published'], $storage->read($article, 'hero'));
    }

    #[Test]
    public function rolling_back_one_storage_migration_preserves_the_other_owner_and_its_data(): void
    {
        $storage = $this->app->make(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Article']), 'simple', ['simple' => ['body' => 'Keep']]);
        $landing = $storage->save(new LandingPage(['title' => 'Landing']), 'hero', ['hero' => ['headline' => 'Discard']]);

        $migration = 'workbench/database/migrations/2026_11_30_000003_create_landing_page_template_data.php';
        $this->artisan('migrate:rollback', ['--path' => dirname(__DIR__).'/'.$migration, '--realpath' => true])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('landing_page_template_data'));
        $this->assertSame('hero', $landing->fresh()->template);
        $this->assertSame(['body' => 'Keep'], $storage->read($article, 'simple'));

        $this->artisan('migrate', ['--path' => dirname(__DIR__).'/'.$migration, '--realpath' => true])->assertSuccessful();
        $this->assertNull($storage->read($landing, 'hero'));
        $this->assertSame(['body' => 'Keep'], $storage->read($article, 'simple'));
    }

    #[Test]
    public function the_indexed_article_relation_can_be_rolled_back_and_reapplied(): void
    {
        $migration = dirname(__DIR__).'/workbench/database/migrations/2026_11_30_000004_link_articles_to_landing_pages.php';
        $options = ['--path' => $migration, '--realpath' => true];

        $this->artisan('migrate:rollback', $options)->assertSuccessful();
        $this->assertFalse(Schema::hasColumn('articles', 'landing_page_id'));

        $this->artisan('migrate', $options)->assertSuccessful();
        $this->assertTrue(Schema::hasIndex('articles', ['landing_page_id']));
    }

    #[Test]
    public function a_database_write_failure_rolls_back_the_owner_and_all_changed_data(): void
    {
        $storage = $this->app->make(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Original']), 'simple', [
            'simple' => ['body' => 'Original body'],
            'hero' => ['headline' => 'Original headline'],
        ]);
        DB::statement("alter table article_template_data add column write_guard integer check (cast(data as text) not like '%blocked%')");

        try {
            $storage->save($article->fill(['title' => 'Edited']), 'hero', [
                'simple' => ['body' => 'Edited body'],
                'hero' => ['headline' => 'blocked'],
            ]);
            $this->fail('The database accepted the rejected payload.');
        } catch (QueryException $exception) {
            $this->assertSame(DB::getDriverName() === 'pgsql' ? '23514' : '23000', $exception->errorInfo[0]);
        }

        $this->assertSame('Original', $article->fresh()->title);
        $this->assertSame('simple', $article->fresh()->template);
        $this->assertSame(['body' => 'Original body'], $storage->read($article, 'simple'));
        $this->assertSame(['headline' => 'Original headline'], $storage->read($article, 'hero'));

        $article = $storage->save($article, 'hero', ['hero' => ['headline' => 'Allowed']]);
        $this->assertSame('Edited', $article->fresh()->title);
        $this->assertSame('hero', $article->fresh()->template);
        $this->assertSame(['headline' => 'Allowed'], $storage->read($article, 'hero'));
    }

    #[Test]
    public function a_new_template_can_use_an_existing_owner_table(): void
    {
        $registry = $this->app->make(TemplateRegistry::class);
        $storage = $this->app->make(TemplateStorage::class);
        $article = $storage->save(new Article(['title' => 'Article']), 'simple', ['simple' => ['body' => 'Keep']]);
        $extra = new TemplateDefinition('extra', 'Extra', 'heroicon-o-star', 'info', SimpleData::class, static fn (): array => []);
        $this->app->instance(TemplateRegistry::class, new TemplateRegistry(
            [...array_values($registry->all()), $extra],
            [...array_keys($registry->forModel(Article::class)), $extra->key],
            [LandingPage::class => array_keys($registry->forModel(LandingPage::class))],
        ));

        $storage = $this->app->make(TemplateStorage::class);
        $article = $storage->save($article, $extra->key, [$extra->key => ['body' => 'Extra']]);
        $this->assertSame('extra', $article->fresh()->template);
        $this->assertSame(['body' => 'Extra'], $storage->read($article, $extra->key));
        $article = $storage->save($article, 'hero', ['hero' => ['headline' => 'New headline']]);
        $this->assertSame(['body' => 'Keep'], $storage->read($article, 'simple'));
        $this->assertSame(['body' => 'Extra'], $storage->read($article, $extra->key));
    }

    #[Test]
    public function a_model_cannot_activate_a_template_outside_its_registered_set(): void
    {
        $storage = $this->app->make(TemplateStorage::class);
        $landing = $storage->save(new LandingPage(['title' => 'Landing']), 'hero', ['hero' => ['headline' => 'Landing']]);
        $this->expectException(InvalidArgumentException::class);
        $storage->save($landing, 'simple');
    }
}
