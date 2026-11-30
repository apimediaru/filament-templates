<?php

namespace ApiMedia\Templates;

use Closure;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\RequiredIf;

/** @internal */
final class TemplateDraftSchema extends Schema
{
    private Closure $isActive;

    public function active(Closure $condition): static
    {
        $this->isActive = $condition;

        return $this;
    }

    public function getValidationRules(): array
    {
        $rules = parent::getValidationRules();

        if (($this->isActive)()) {
            return $rules;
        }

        // Inactive drafts can omit publication fields. Keep validation of supplied values.
        return array_map(static function (array $rules): array {
            return [
                'nullable',
                ...array_filter($rules, static fn (mixed $rule): bool => ! ($rule instanceof RequiredIf)
                    && (! is_string($rule) || ! preg_match('/^required(?:_|:|$)/', $rule))),
            ];
        }, $rules);
    }
}
