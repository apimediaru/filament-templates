<?php

namespace Workbench\App\Filament\LandingPageResource;

use ApiMedia\Templates\TemplateEditor;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Workbench\App\Filament\ArticleResource;
use Workbench\App\Models\Article;

final class ArticlesRelationManager extends RelationManager
{
    protected static string $relationship = 'articles';

    protected static ?string $title = 'Статьи';

    public function form(Schema $schema): Schema
    {
        return ArticleResource::form($schema);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel('статья')
            ->pluralModelLabel('статьи')
            ->recordTitleAttribute('title')
            ->columns([TextColumn::make('title')->label('Название статьи')])
            ->headerActions([
                CreateAction::make()->createAnother(false)->using(
                    fn (array $data): Article => TemplateEditor::save($this->getOwnerRecord()->articles()->make(), $data),
                ),
            ])
            ->recordActions([
                EditAction::make()->using(static fn (Article $record, array $data): Article => TemplateEditor::save($record, $data)),
                DeleteAction::make(),
            ]);
    }
}
