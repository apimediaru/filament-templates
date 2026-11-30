<?php

namespace ApiMedia\Templates\Filament;

use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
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

    public function restoreInput(array $entered): void
    {
        $state = $this->getRawState();
        $prefix = strlen($this->getStatePath().'.');

        // Each field owns its complete value, including arrays and explicit clears.
        foreach ($this->getFlatFields(withHidden: true) as $field) {
            $path = substr($field->getStatePath(), $prefix);

            if (Arr::has($entered, $path)) {
                Arr::set($state, $path, Arr::get($entered, $path));
            }
        }

        $this->rawState($state);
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

            if (($field instanceof Checkbox || $field instanceof Toggle) && $field->getRawState() === false && isset($rules[$path])) {
                $rules[$path] = [];

                continue;
            }

            // Filament puts RichEditor's own document-required closure first.
            if ($field instanceof RichEditor && ($rules[$path][0] ?? null) instanceof Closure) {
                unset($rules[$path][0]);
            }
        }

        // Inactive drafts can omit publication fields. Keep validation of supplied values.
        foreach ($rules as $path => $fieldRules) {
            $optionalRules = [
                'nullable',
                ...array_filter($fieldRules, static fn (mixed $rule): bool => ! ($rule instanceof RequiredIf)
                    && (! is_string($rule) || str_starts_with($rule, 'required_array_keys') || ! preg_match('/^required(?:_|:|$)/', $rule))),
            ];

            // Laravel still runs implicit rules such as accepted on nullable values.
            $rules[$path] = str_contains($path, '*')
                ? Rule::forEach(static fn (mixed $value): array => blank($value) ? ['nullable'] : $optionalRules)
                : (blank(data_get($this->getLivewire(), $path)) ? ['nullable'] : $optionalRules);
        }

        return $rules;
    }
}
