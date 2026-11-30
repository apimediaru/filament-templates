<?php

namespace ApiMedia\Templates;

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

        $dtoTransformer = new DataTypeScriptTransformer($this->config);
        $variants = ['{ template: null; data: null }'];
        foreach (app(TemplateRegistry::class)->all() as $definition) {
            $key = json_encode($definition->key, JSON_THROW_ON_ERROR);
            $dto = $dtoTransformer->transform(new ReflectionClass($definition->dataClass), $definition->dataClass);
            foreach ($dto->missingSymbols->all() as $symbol) {
                $response->missingSymbols->add($symbol);
            }

            // The registered key replaces any legacy discriminator on the DTO.
            $variants[] = "{ template: {$key}; data: Omit<{$dto->transformed}, 'template'> & { template: {$key} } }";
        }

        $response->transformed .= ' & ('.implode(' | ', $variants).')';

        return $response;
    }

    protected function resolveProperties(ReflectionClass $class): array
    {
        return array_filter(
            parent::resolveProperties($class),
            static fn (ReflectionProperty $property): bool => ! in_array($property->getName(), ['template', 'data'], true),
        );
    }
}
