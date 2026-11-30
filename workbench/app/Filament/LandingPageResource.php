<?php

namespace Workbench\App\Filament;

use ApiMedia\Templates\Filament\TemplateEditor;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Workbench\App\Filament\LandingPageResource\ArticlesRelationManager;
use Workbench\App\Filament\LandingPageResource\EditLandingPage;
use Workbench\App\Filament\LandingPageResource\ListLandingPages;
use Workbench\App\Models\LandingPage;

final class LandingPageResource extends Resource
{
    protected static ?string $model = LandingPage::class;

    protected static ?string $modelLabel = 'Посадочная страница';

    protected static ?string $pluralModelLabel = 'Посадочные страницы';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Название страницы')->required()->maxLength(255),
            TemplateEditor::make(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([TextColumn::make('title')->label('Название страницы')])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [ArticlesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLandingPages::route('/'),
            'edit' => EditLandingPage::route('/{record}/edit'),
        ];
    }
}
