<?php

namespace Workbench\App\Filament\ArticleResource;

use ApiMedia\Templates\TemplateEditor;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Workbench\App\Filament\ArticleResource;

final class EditArticle extends EditRecord
{
    protected static string $resource = ArticleResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return TemplateEditor::save($record, $data);
    }
}
