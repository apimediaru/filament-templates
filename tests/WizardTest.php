<?php

namespace ApiMedia\Templates\Tests;

use ApiMedia\Templates\TemplateOwner;
use ApiMedia\Templates\TemplateRegistry;
use ApiMedia\Templates\TemplatesServiceProvider;
use App\Templates\FeatureStoryTemplate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\LaravelData\LaravelDataServiceProvider;

final class WizardTest extends TestCase
{
    private string $consumer;

    protected function getPackageProviders($app): array
    {
        return [TemplatesServiceProvider::class, LaravelDataServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->consumer = sys_get_temp_dir().'/template-consumer-'.Str::uuid();
        File::ensureDirectoryExists($this->consumer.'/app');
        File::put($this->consumer.'/composer.json', json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/']]], JSON_THROW_ON_ERROR));
        $this->app->setBasePath($this->consumer)->useAppPath($this->consumer.'/app');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->consumer);

        parent::tearDown();
    }

    #[Test]
    public function a_clean_consumer_can_generate_a_template_and_get_registration_instructions(): void
    {
        $this->assertSame([], app(TemplateRegistry::class)->all());

        $this->artisan('make:page-template', ['name' => 'FeatureStory', '--no-interaction' => true])
            ->expectsOutputToContain('App\\Templates\\FeatureStoryTemplate::definition()')
            ->expectsOutputToContain('singleton(\\ApiMedia\\Templates\\TemplateRegistry::class')
            ->assertSuccessful();

        require app_path('Data/FeatureStoryData.php');
        require app_path('Templates/FeatureStoryTemplate.php');
        $template = FeatureStoryTemplate::definition();

        $this->assertSame('feature-story', $template->key);
        $this->assertSame('Feature Story', $template->label);
        $this->assertSame('headline', $template->schema()[0]->getName());
        $this->assertSame(['headline' => 'Hello'], $template->dataClass::from(['headline' => 'Hello'])->toArray());
        $this->assertSame([], app(TemplateRegistry::class)->all());
    }

    #[Test]
    public function the_interactive_wizard_does_not_generate_half_a_template_when_a_file_is_taken(): void
    {
        File::ensureDirectoryExists(app_path('Data'));
        File::put(app_path('Data/InterviewData.php'), '<?php // Custom DTO');

        $this->artisan('make:page-template')
            ->expectsQuestion('Template name', 'Interview')
            ->expectsOutputToContain('File already exists')
            ->assertFailed();
        $this->assertFileDoesNotExist(app_path('Templates/InterviewTemplate.php'));
        $this->assertSame('<?php // Custom DTO', File::get(app_path('Data/InterviewData.php')));

        File::ensureDirectoryExists(app_path('Templates'));
        File::put(app_path('Templates/ReviewTemplate.php'), '<?php // Custom definition');

        $this->artisan('make:page-template', ['name' => 'Review', '--no-interaction' => true])->assertFailed();
        $this->assertFileDoesNotExist(app_path('Data/ReviewData.php'));
        $this->assertSame('<?php // Custom definition', File::get(app_path('Templates/ReviewTemplate.php')));
    }

    #[Test]
    public function the_storage_wizard_preserves_a_migration_with_an_older_timestamp(): void
    {
        $directory = database_path('migrations');
        File::ensureDirectoryExists($directory);
        $path = $directory.'/2026_01_01_000000_create_news_template_data_table.php';
        File::put($path, '<?php // Custom migration');

        $this->artisan('make:template-storage', ['model' => News::class, '--no-interaction' => true])
            ->expectsOutputToContain('already exists')
            ->assertFailed();

        $this->assertSame([$path], File::glob($directory.'/*.php'));
        $this->assertSame('<?php // Custom migration', File::get($path));
    }

    #[Test]
    public function the_storage_wizard_recognizes_the_workbench_migration_naming_convention(): void
    {
        $directory = database_path('migrations');
        File::ensureDirectoryExists($directory);
        $path = $directory.'/2026_01_01_000000_create_news_template_data.php';
        File::put($path, '<?php // Existing migration');

        $this->artisan('make:template-storage', ['model' => News::class, '--no-interaction' => true])
            ->expectsOutputToContain('already exists')
            ->assertFailed();
        $this->assertSame([$path], File::glob($directory.'/*.php'));
    }

    #[Test]
    public function a_storage_migration_runs_after_the_pending_owner_migration(): void
    {
        $directory = database_path('migrations');
        File::ensureDirectoryExists($directory);
        $ownerTimestamp = now()->addMinute()->format('Y_m_d_His');
        File::put($directory."/{$ownerTimestamp}_create_news_table.php", <<<'MIGRATION'
            <?php

            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration
            {
                public function up(): void
                {
                    Schema::create('news', fn (Blueprint $table) => $table->id());
                }
            };
            MIGRATION);

        $this->artisan('make:template-storage', ['model' => News::class, '--no-interaction' => true])
            ->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasColumn('news', 'template'));
        $this->assertTrue(Schema::hasTable('news_template_data'));
    }

    #[Test]
    public function a_failed_sqlite_migration_leaves_the_owner_unchanged(): void
    {
        Schema::create('news', fn (Blueprint $table) => $table->id());
        Schema::create('news_template_data', fn (Blueprint $table) => $table->id());
        $this->artisan('make:template-storage', ['model' => News::class, '--no-interaction' => true])->assertSuccessful();

        try {
            $this->artisan('migrate')->run();
            $this->fail('Expected a conflict with the existing storage table.');
        } catch (QueryException) {
            $this->assertFalse(Schema::hasColumn('news', 'template'));
            $this->assertTrue(Schema::hasColumn('news_template_data', 'id'));
        }
    }

    #[Test]
    public function a_failed_sqlite_rollback_preserves_the_active_key_and_payload(): void
    {
        Schema::create('news', fn (Blueprint $table) => $table->id());
        $this->artisan('make:template-storage', ['model' => News::class, '--no-interaction' => true])->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();

        Schema::table('news', fn (Blueprint $table) => $table->index('template'));
        DB::table('news')->insert(['id' => 1, 'template' => 'simple']);
        $payload = ['owner_id' => 1, 'template_key' => 'simple', 'data' => '{"body":"Keep"}'];
        DB::table('news_template_data')->insert($payload);

        try {
            $this->artisan('migrate:rollback')->run();
            $this->fail('Expected SQLite to reject dropping a column used by an index.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('news_template_index', $exception->getMessage());
            $this->assertTrue(Schema::hasColumn('news', 'template'));
            $this->assertTrue(Schema::hasIndex('news', ['template']));
            $this->assertSame('simple', DB::table('news')->value('template'));
            $this->assertTrue(Schema::hasTable('news_template_data'));
            $this->assertDatabaseHas('news_template_data', $payload);
        }
    }

    #[Test]
    public function both_generated_migrations_roll_back_only_the_structure_they_created(): void
    {
        Schema::create('legacy_articles', function (Blueprint $table): void {
            $table->id('article_id');
            $table->string('template')->nullable();
        });
        Schema::create('news', fn (Blueprint $table) => $table->id());
        DB::table('legacy_articles')->insert(['article_id' => 1, 'template' => 'retained']);

        $this->artisan('make:template-storage')
            ->expectsQuestion('Owner model', LegacyArticle::class)
            ->expectsConfirmation('Does [legacy_articles.template] already exist as a nullable column?', 'yes')
            ->assertSuccessful();
        $this->artisan('make:template-storage', ['model' => News::class, '--no-interaction' => true])
            ->assertSuccessful();

        $this->artisan('migrate', ['--step' => true])->assertSuccessful();
        $this->assertTrue(Schema::hasColumn('news', 'template'));
        $this->assertTrue(Schema::hasTable('news_template_data'));
        $this->assertTrue(Schema::hasIndex('legacy_article_fields', ['owner_id', 'template_key'], 'unique'));
        DB::table('legacy_article_fields')->insert(['owner_id' => 1, 'template_key' => 'retained', 'data' => '{}']);
        $this->assertSame('retained', DB::table('legacy_articles')->value('template'));

        $this->artisan('migrate:rollback', ['--step' => 2])->assertSuccessful();
        $this->assertFalse(Schema::hasColumn('news', 'template'));
        $this->assertFalse(Schema::hasTable('news_template_data'));
        $this->assertFalse(Schema::hasTable('legacy_article_fields'));
        $this->assertSame('retained', DB::table('legacy_articles')->value('template'));

        $this->artisan('migrate')->assertSuccessful();
        DB::table('legacy_article_fields')->insert(['owner_id' => 1, 'template_key' => 'retained', 'data' => '{}']);
        DB::table('legacy_articles')->where('article_id', 1)->delete();
        $this->assertSame(0, DB::table('legacy_article_fields')->count());
    }
}

final class LegacyArticle extends Model implements TemplateOwner
{
    protected $table = 'legacy_articles';

    protected $primaryKey = 'article_id';

    public function templateStorageTable(): string
    {
        return 'legacy_article_fields';
    }
}

final class News extends Model
{
    protected $table = 'news';
}
