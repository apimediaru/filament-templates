<?php

namespace ApiMedia\Templates;

use ApiMedia\Templates\Console\MakePageTemplate;
use ApiMedia\Templates\Console\MakeTemplateStorage;
use ApiMedia\Templates\Filament\TemplateEditor;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

final class TemplatesServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package->name('filament-templates')
            ->hasConsoleCommands(MakePageTemplate::class, MakeTemplateStorage::class);
    }

    public function packageRegistered(): void
    {
        $this->app->singletonIf(TemplateRegistry::class, static fn (): TemplateRegistry => new TemplateRegistry);
    }

    public function packageBooted(): void
    {
        TemplateEditor::registerLivewireHooks();
    }
}
