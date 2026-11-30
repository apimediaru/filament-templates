<?php

namespace ApiMedia\Templates;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

final readonly class TemplateRegistry
{
    /** @var array<array-key, TemplateDefinition> */
    private array $definitions;

    /** @var array<array-key, TemplateDefinition> */
    private array $defaults;

    /** @var array<class-string<Model>, array<array-key, TemplateDefinition>> */
    private array $overrides;

    /**
     * @param  list<TemplateDefinition>  $definitions
     * @param  list<string>  $defaults
     * @param  array<class-string<Model>, list<string>>  $overrides
     */
    public function __construct(
        array $definitions = [],
        array $defaults = [],
        array $overrides = [],
    ) {
        $indexed = [];
        foreach ($definitions as $definition) {
            if (blank($definition->key)) {
                throw new InvalidArgumentException('Template keys must not be blank.');
            }

            if (isset($indexed[$definition->key])) {
                throw new InvalidArgumentException("Duplicate template key [{$definition->key}].");
            }

            $indexed[$definition->key] = $definition;
        }

        $this->definitions = $indexed;
        $this->defaults = $this->resolveSet($defaults, 'the default set');

        $resolvedOverrides = [];
        foreach ($overrides as $model => $keys) {
            $resolvedOverrides[$model] = $this->resolveSet($keys, "the set for [{$model}]");
        }
        $this->overrides = $resolvedOverrides;
    }

    /** @return array<array-key, TemplateDefinition> */
    public function all(): array
    {
        return $this->definitions;
    }

    /**
     * @param  class-string<Model>  $model
     * @return array<array-key, TemplateDefinition>
     */
    public function forModel(string $model): array
    {
        return $this->overrides[$model] ?? $this->defaults;
    }

    /**
     * @param  list<string>  $keys
     * @return array<array-key, TemplateDefinition>
     */
    private function resolveSet(array $keys, string $context): array
    {
        $available = [];
        foreach ($keys as $key) {
            $available[$key] = $this->definitions[$key]
                ?? throw new InvalidArgumentException("Unknown template key [{$key}] in {$context}.");
        }

        return $available;
    }
}
