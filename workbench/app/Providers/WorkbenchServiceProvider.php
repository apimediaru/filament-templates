<?php

namespace Workbench\App\Providers;

use ApiMedia\Templates\TemplateDefinition;
use ApiMedia\Templates\TemplateRegistry;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Workbench\App\Data\HeroData;
use Workbench\App\Data\SimpleData;
use Workbench\App\Models\Article;
use Workbench\App\Models\LandingPage;

final class WorkbenchServiceProvider extends ServiceProvider
{
    public const MODELS = [
        Article::class => 'Статья',
        LandingPage::class => 'Посадочная страница',
    ];

    public function register(): void
    {
        $this->app->singleton(TemplateRegistry::class, static function (): TemplateRegistry {
            $simple = new TemplateDefinition(
                key: 'simple',
                label: 'Обычный текст',
                icon: 'heroicon-o-document-text',
                color: 'info',
                dataClass: SimpleData::class,
                schema: static fn (): array => [RichEditor::make('body')->label('Текст')->live()->toolbarButtons([['bold', 'italic']])],
            );
            $hero = new TemplateDefinition(
                key: 'hero',
                label: 'Главный экран',
                icon: 'heroicon-o-star',
                color: 'success',
                dataClass: HeroData::class,
                schema: static fn (): array => [TextInput::make('headline')->label('Заголовок')->required()],
            );

            return new TemplateRegistry(
                definitions: [$simple, $hero],
                defaults: [$simple->key, $hero->key],
                overrides: [LandingPage::class => [$hero->key]],
            );
        });
    }

    public function boot(): void
    {
        $templateKeys = self::templateKeys(...);
        Route::get('/api/templates', $templateKeys);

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
