<?php

namespace Workbench\App\Filament;

use ApiMedia\Templates\Filament\TemplateEditor;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Workbench\App\Filament\NewsResource\ListNews;
use Workbench\App\Models\News;

final class NewsResource extends Resource
{
    protected static ?string $model = News::class;

    protected static ?string $modelLabel = 'Новость';

    protected static ?string $pluralModelLabel = 'Новости';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Название новости')->required()->maxLength(255),
            TemplateEditor::make(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Название новости'),
                TemplateBadgeColumn::make(),
            ])
            ->recordActions([
                EditAction::make()->using(static fn (News $record, array $data): News => TemplateEditor::save($record, $data)),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListNews::route('/')];
    }
}
