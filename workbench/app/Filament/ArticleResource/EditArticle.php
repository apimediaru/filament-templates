<?php

namespace Workbench\App\Filament\ArticleResource;

use ApiMedia\Templates\Filament\TemplateEditor;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Workbench\App\Filament\ArticleResource;
use Workbench\App\Models\Article;

final class EditArticle extends EditRecord
{
    protected static string $resource = ArticleResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Article $record */
        return TemplateEditor::save($record, $data);
    }
}
