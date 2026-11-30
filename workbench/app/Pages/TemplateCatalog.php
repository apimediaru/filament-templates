<?php

namespace Workbench\App\Pages;

use ApiMedia\Templates\TemplateDefinition;
use ApiMedia\Templates\TemplateRegistry;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Workbench\App\Providers\WorkbenchServiceProvider;

final class TemplateCatalog extends Page
{
    protected static ?string $slug = 'templates';

    protected static ?string $title = 'Шаблоны моделей';

    public array $selection = [];

    public function content(Schema $schema): Schema
    {
        $registry = app(TemplateRegistry::class);
        $sections = [];
        foreach (WorkbenchServiceProvider::MODELS as $model => $label) {
            $templates = $registry->forModel($model);
            $options = array_map(static fn (TemplateDefinition $template): string => $template->label, $templates);
            $badges = array_map(
                static fn (TemplateDefinition $template): Text => Text::make($template->label)
                    ->badge()
                    ->icon($template->icon)
                    ->color($template->color),
                $templates,
            );

            $sections[] = Section::make($label)->schema([
                Select::make(Str::snake(class_basename($model)))
                    ->label('Шаблон')
                    ->placeholder('Выберите шаблон')
                    ->options($options),
                Flex::make(array_values($badges)),
            ]);
        }

        return $schema->statePath('selection')->components($sections);
    }
}
