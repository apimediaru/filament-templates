<?php

namespace Workbench\App\Filament\LandingPageResource;

use ApiMedia\Templates\Filament\TemplateEditor;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Workbench\App\Filament\LandingPageResource;
use Workbench\App\Models\LandingPage;

final class EditLandingPage extends EditRecord
{
    protected static string $resource = LandingPageResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var LandingPage $record */
        return TemplateEditor::save($record, $data);
    }
}
