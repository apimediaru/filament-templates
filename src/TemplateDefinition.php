<?php

namespace ApiMedia\Templates;

use Closure;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Model;
use Spatie\LaravelData\Data;

final readonly class TemplateDefinition
{
    /**
     * @param  class-string<Data>  $dataClass
     * @param  Closure(): list<Component>  $schema
     * @param  (Closure(Model&TemplateOwner, array<array-key, mixed>): array<array-key, mixed>)|null  $resolvePayload
     * @param  (Closure(): list<Component>)|null  $activeSchema
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public string $color,
        public string $dataClass,
        private Closure $schema,
        private ?Closure $resolvePayload = null,
        private ?Closure $activeSchema = null,
    ) {}

    /** @return list<Component> */
    public function schema(): array
    {
        return ($this->schema)();
    }

    /** @return list<Component> */
    public function activeSchema(): array
    {
        return $this->activeSchema === null ? [] : ($this->activeSchema)();
    }

    /**
     * @param  array<array-key, mixed>  $stored
     * @return array<array-key, mixed>
     */
    public function payload(Model&TemplateOwner $owner, array $stored): array
    {
        return $this->resolvePayload === null ? $stored : ($this->resolvePayload)($owner, $stored);
    }
}
