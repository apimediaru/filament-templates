<?php

namespace Workbench\App\Pages;

use ApiMedia\Templates\TemplateRegistry;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Workbench\App\Filament\TemplateBadgeColumn;
use Workbench\App\Providers\WorkbenchServiceProvider;

final class TemplateCatalog extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'templates';

    protected static ?string $title = 'Шаблоны моделей';

    protected ?string $subheading = 'Доступные шаблоны задаются в коде проекта. Откройте модель, чтобы выбрать шаблон для конкретной записи или оставить её без шаблона.';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(static function (TemplateRegistry $registry): array {
                $rows = [];
                foreach (WorkbenchServiceProvider::MODELS as $model => $label) {
                    $resource = Filament::getModelResource($model);
                    $rows[class_basename($model)] = [
                        'label' => $label,
                        'url' => $resource ? $resource::getUrl() : null,
                        'templates' => array_keys($registry->forModel($model)),
                    ];
                }

                return $rows;
            })
            ->columns([
                TextColumn::make('label')->label('Модель')->color('primary')->url(static fn (array $record): ?string => $record['url']),
                TemplateBadgeColumn::make('templates')->label('Доступные шаблоны')->placeholder('Нет доступных шаблонов'),
            ])
            ->paginated(false);
    }
}
