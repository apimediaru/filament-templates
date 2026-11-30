<?php

namespace ApiMedia\Templates;

use ApiMedia\Templates\Contracts\TemplateOwner;
use BackedEnum;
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
     * @param  (Closure(): list<Component>)|null  $activeSchema  Independently persisted Livewire or display components. Do not include relationship fields.
     */
    public function __construct(
        public string $key,
        public string $label,
        public string|BackedEnum $icon,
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

    public function hasPayloadResolver(): bool
    {
        return $this->resolvePayload !== null;
    }

    /**
     * @param  array<array-key, mixed>  $stored
     * @return array<array-key, mixed>
     */
    public function payload(Model&TemplateOwner $owner, array $stored): array
    {
        $payload = $this->resolvePayload === null ? $stored : ($this->resolvePayload)($owner, $stored);

        return [...$payload, 'template' => $this->key];
    }
}
