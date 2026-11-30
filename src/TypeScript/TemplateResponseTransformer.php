<?php

namespace ApiMedia\Templates\TypeScript;

use ApiMedia\Templates\TemplateDefinition;
use ApiMedia\Templates\TemplateRegistry;
use ReflectionClass;
use ReflectionProperty;
use Spatie\LaravelData\Support\TypeScriptTransformer\DataTypeScriptTransformer;
use Spatie\TypeScriptTransformer\Structures\TransformedType;

final class TemplateResponseTransformer extends DataTypeScriptTransformer
{
    public function transform(ReflectionClass $class, string $name): ?TransformedType
    {
        $response = parent::transform($class, $name);
        if ($response === null) {
            return null;
        }

        $variants = ['{ template: null; data: null }'];
        foreach (app(TemplateRegistry::class)->all() as $definition) {
            $key = json_encode($definition->key, JSON_THROW_ON_ERROR);
            $dto = $this->transformDefinition($definition);
            foreach ($dto->missingSymbols->all() as $symbol) {
                $response->missingSymbols->add($symbol);
            }

            // The registered key replaces any legacy discriminator on the DTO.
            // Distribute Omit over DTO unions to retain each member's own fields.
            $payload = "({$dto->transformed}) extends infer P ? P extends unknown ? Omit<P, 'template'> & { template: {$key} } : never : never";
            $variants[] = "{ template: {$key}; data: {$payload} }";
        }

        $response->transformed .= ' & ('.implode(' | ', $variants).')';

        return $response;
    }

    private function transformDefinition(TemplateDefinition $definition): TransformedType
    {
        $class = new ReflectionClass($definition->dataClass);
        foreach ($this->config->getCollectors() as $collector) {
            $type = $collector->getTransformedType($class);
            if ($type !== null) {
                return $type;
            }
        }

        // Registration also exposes plain Data classes without a TypeScript attribute.
        return (new DataTypeScriptTransformer($this->config))->transform($class, $class->getShortName());
    }

    protected function resolveProperties(ReflectionClass $class): array
    {
        return array_filter(
            parent::resolveProperties($class),
            static fn (ReflectionProperty $property): bool => ! in_array($property->getName(), ['template', 'data'], true),
        );
    }
}
