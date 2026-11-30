<?php

namespace ApiMedia\Templates;

use Closure;
use Filament\Schemas\Components\Component;
use Spatie\LaravelData\Data;

final readonly class TemplateDefinition
{
    /**
     * @param  class-string<Data>  $dataClass
     * @param  Closure(): list<Component>  $schema
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public string $color,
        public string $dataClass,
        private Closure $schema,
    ) {}

    /** @return list<Component> */
    public function schema(): array
    {
        return ($this->schema)();
    }
}
