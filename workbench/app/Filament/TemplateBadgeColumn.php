<?php

namespace Workbench\App\Filament;

use ApiMedia\Templates\Storage\TemplateStorageSchema;
use ApiMedia\Templates\TemplateRegistry;
use BackedEnum;
use Filament\Tables\Columns\TextColumn;

final class TemplateBadgeColumn
{
    public static function make(string $name = TemplateStorageSchema::ACTIVE_KEY): TextColumn
    {
        $templates = app(TemplateRegistry::class)->all();

        return TextColumn::make($name)
            ->label('Шаблон')
            ->badge()
            ->formatStateUsing(static fn (string $state): string => $templates[$state]->label ?? $state)
            ->icon(static fn (string $state): string|BackedEnum|null => $templates[$state]->icon ?? null)
            ->color(static fn (string $state): string => $templates[$state]->color ?? 'gray')
            ->placeholder('Без шаблона');
    }
}
