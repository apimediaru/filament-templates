<?php

namespace ApiMedia\Templates;

use ApiMedia\Templates\Console\MakePageTemplate;
use ApiMedia\Templates\Console\MakeTemplateStorage;
use Illuminate\Support\ServiceProvider;

final class TemplatesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        TemplateEditor::registerLivewireHooks();

        if ($this->app->runningInConsole()) {
            $this->commands([MakePageTemplate::class, MakeTemplateStorage::class]);
        }
    }

    public function register(): void
    {
        $this->app->singletonIf(TemplateRegistry::class, static fn (): TemplateRegistry => new TemplateRegistry);
    }
}
