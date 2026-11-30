<?php

namespace Workbench\App\Providers;

use ApiMedia\Templates\Storage\TemplateStorage;
use ApiMedia\Templates\TemplateDefinition;
use ApiMedia\Templates\TemplateRegistry;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Illuminate\Console\Command;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Spatie\LaravelData\Support\TypeScriptTransformer\DataTypeScriptTransformer;
use Workbench\App\Data\ArticleData;
use Workbench\App\Data\GalleryData;
use Workbench\App\Data\HeroData;
use Workbench\App\Data\SimpleData;
use Workbench\App\Models\Article;
use Workbench\App\Models\LandingPage;
use Workbench\App\Models\News;

final class WorkbenchServiceProvider extends ServiceProvider
{
    public const MODELS = [
        Article::class => 'Статья',
        LandingPage::class => 'Посадочная страница',
        News::class => 'Новости',
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/templates-workbench.php', 'workbench');

        $this->app['config']->set([
            'typescript-transformer.auto_discover_types' => [dirname(__DIR__)],
            'typescript-transformer.output_file' => dirname(__DIR__, 3).'/.phpunit.cache/templates-types/article.d.ts',
            'typescript-transformer.transformers' => [DataTypeScriptTransformer::class],
        ]);

        $this->app->singleton(TemplateRegistry::class, static function (): TemplateRegistry {
            $simple = new TemplateDefinition(
                key: 'simple',
                label: 'Обычный текст',
                icon: Heroicon::OutlinedDocumentText,
                color: 'info',
                dataClass: SimpleData::class,
                schema: static fn (): array => [RichEditor::make('body')->label('Текст')->live()->toolbarButtons([['bold', 'italic']])],
            );
            $hero = new TemplateDefinition(
                key: 'hero',
                label: 'Главный экран',
                icon: Heroicon::OutlinedStar,
                color: 'success',
                dataClass: HeroData::class,
                schema: static fn (): array => [TextInput::make('headline')->label('Заголовок')->required()],
            );

            $definitions = [$simple, $hero];
            if (config('workbench.gallery_template')) {
                $definitions[] = new TemplateDefinition(
                    key: 'gallery',
                    label: 'Галерея',
                    icon: Heroicon::OutlinedPhoto,
                    color: 'warning',
                    dataClass: GalleryData::class,
                    schema: static fn (): array => [TextInput::make('imageCount')->label('Число изображений')->integer()->required()],
                );
            }

            return new TemplateRegistry(
                definitions: $definitions,
                defaults: array_map(static fn (TemplateDefinition $template): string => $template->key, $definitions),
                overrides: [
                    LandingPage::class => [$hero->key],
                    News::class => [$simple->key],
                ],
            );
        });
    }

    public function boot(): void
    {
        $templateKeys = self::templateKeys(...);
        Route::get('/api/templates', $templateKeys);
        Route::get('/api/articles/{article}', static fn (Article $article, TemplateStorage $storage): ArticleData => new ArticleData(
            $article->getKey(),
            $article->title,
            ...$storage->published($article),
        ))->middleware(SubstituteBindings::class);

        Route::get('/api/news/{news}', static fn (News $news, TemplateStorage $storage): array => [
            'id' => $news->getKey(),
            'title' => $news->title,
            ...$storage->published($news),
        ])->middleware(SubstituteBindings::class);

        if ($this->app->runningInConsole()) {
            Artisan::command('workbench:templates', function (TemplateRegistry $registry) use ($templateKeys): void {
                /** @var Command $this */
                $this->line(json_encode($templateKeys($registry), JSON_THROW_ON_ERROR));
            })->purpose('Show the template keys available to each Workbench model');
        }
    }

    /** @return array<string, list<string>> */
    private static function templateKeys(TemplateRegistry $registry): array
    {
        $sets = [];
        foreach (array_keys(self::MODELS) as $model) {
            $sets[class_basename($model)] = array_values(array_map(
                static fn (TemplateDefinition $template): string => $template->key,
                $registry->forModel($model),
            ));
        }

        return $sets;
    }
}
