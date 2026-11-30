<?php

namespace Workbench\App\Filament\ArticleResource;

use ApiMedia\Templates\Filament\TemplateEditor;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Workbench\App\Filament\ArticleResource;
use Workbench\App\Models\Article;

final class CreateArticle extends CreateRecord
{
    protected static string $resource = ArticleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return TemplateEditor::save(new Article, $data);
    }
}
