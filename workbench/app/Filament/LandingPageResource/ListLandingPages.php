<?php

namespace Workbench\App\Filament\LandingPageResource;

use ApiMedia\Templates\Filament\TemplateEditor;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Workbench\App\Filament\LandingPageResource;
use Workbench\App\Models\LandingPage;

final class ListLandingPages extends ListRecords
{
    protected static string $resource = LandingPageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->createAnother(false)
                ->using(static fn (array $data): LandingPage => TemplateEditor::save(new LandingPage, $data)),
        ];
    }
}
