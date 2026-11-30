<?php

namespace Workbench\App\Providers;

use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Workbench\App\Filament\ArticleResource;
use Workbench\App\Filament\LandingPageResource;
use Workbench\App\Filament\NewsResource;
use Workbench\App\Pages\TemplateCatalog;

final class WorkbenchPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('workbench')
            ->path('admin')
            ->brandName('Filament Templates Workbench')
            ->pages([TemplateCatalog::class])
            ->resources([ArticleResource::class, LandingPageResource::class, NewsResource::class])
            ->middleware(['web', DispatchServingFilamentEvent::class]);
    }
}
