<?php

namespace Workbench\App\Filament;

use ApiMedia\Templates\TemplateEditor;
use ApiMedia\Templates\TemplateRegistry;
use ApiMedia\Templates\TemplateStorageSchema;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Workbench\App\Filament\ArticleResource\CreateArticle;
use Workbench\App\Filament\ArticleResource\EditArticle;
use Workbench\App\Filament\ArticleResource\ListArticles;
use Workbench\App\Filament\ArticleResource\ViewArticle;
use Workbench\App\Models\Article;

final class ArticleResource extends Resource
{
    protected static ?string $model = Article::class;

    protected static ?string $modelLabel = 'Статья';

    protected static ?string $pluralModelLabel = 'Статьи';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Название статьи')->required()->maxLength(255),
            TemplateEditor::make(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $templates = app(TemplateRegistry::class)->all();

        return $table
            ->columns([
                TextColumn::make('title')->label('Название статьи'),
                TextColumn::make(TemplateStorageSchema::ACTIVE_KEY)
                    ->label('Шаблон')
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => $templates[$state]->label ?? $state)
                    ->icon(static fn (string $state): string|BackedEnum|null => $templates[$state]->icon ?? null)
                    ->color(static fn (string $state): string => $templates[$state]->color ?? 'gray')
                    ->placeholder('Без шаблона'),
            ])
            ->recordActions([ViewAction::make(), EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArticles::route('/'),
            'create' => CreateArticle::route('/create'),
            'edit' => EditArticle::route('/{record}/edit'),
            'view' => ViewArticle::route('/{record}'),
        ];
    }
}
