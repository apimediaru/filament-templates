<?php

namespace ApiMedia\Templates;

use Closure;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\RequiredIf;

/** @internal */
final class TemplateDraftSchema extends Schema
{
    private Closure $isActive;

    private bool $isLoading = false;

    public function load(?array $stored): void
    {
        $this->isLoading = true;

        try {
            $this->rawState([]);
            $this->fill($stored);
        } finally {
            $this->isLoading = false;
        }
    }

    public function hydrateState(?array &$hydratedDefaultState, bool $shouldCallHydrationHooks = true, bool $shouldApplyStateCasts = true, array &$appliedStateCastPaths = []): void
    {
        // Each draft is hydrated from its own payload when opened.
        if ($this->isLoading) {
            parent::hydrateState($hydratedDefaultState, $shouldCallHydrationHooks, $shouldApplyStateCasts, $appliedStateCastPaths);
        }
    }

    public function fillStateWithNull(): void
    {
        if ($this->isLoading) {
            parent::fillStateWithNull();
        }
    }

    public function active(Closure $condition): static
    {
        $this->isActive = $condition;

        return $this;
    }

    public function getValidationRules(): array
    {
        $active = ($this->isActive)();
        $rules = parent::getValidationRules();

        if ($active) {
            return $rules;
        }

        foreach ($this->getFlatFields(withHidden: true) as $field) {
            $path = $field->getStatePath();

            // Filament puts RichEditor's own document-required closure first.
            if ($field instanceof RichEditor && ($rules[$path][0] ?? null) instanceof Closure) {
                unset($rules[$path][0]);
            }
        }

        // Inactive drafts can omit publication fields. Keep validation of supplied values.
        return array_map(static function (array $rules): array {
            return [
                'nullable',
                ...array_filter($rules, static fn (mixed $rule): bool => ! ($rule instanceof RequiredIf)
                    && (! is_string($rule) || str_starts_with($rule, 'required_array_keys') || ! preg_match('/^required(?:_|:|$)/', $rule))),
            ];
        }, $rules);
    }
}
