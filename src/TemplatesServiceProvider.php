<?php

namespace ApiMedia\Templates;

use Illuminate\Support\ServiceProvider;

final class TemplatesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        TemplateEditor::registerLivewireHooks();
    }

    public function register(): void
    {
        $this->app->singletonIf(TemplateRegistry::class, static fn (): TemplateRegistry => new TemplateRegistry);
    }
}
