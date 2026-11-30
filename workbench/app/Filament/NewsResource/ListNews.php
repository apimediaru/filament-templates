<?php

namespace Workbench\App\Filament\NewsResource;

use ApiMedia\Templates\Filament\TemplateEditor;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Workbench\App\Filament\NewsResource;
use Workbench\App\Models\News;

final class ListNews extends ListRecords
{
    protected static string $resource = NewsResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Создать новость')
                ->createAnother(false)
                ->using(static fn (array $data): News => TemplateEditor::save(new News, $data)),
        ];
    }
}
