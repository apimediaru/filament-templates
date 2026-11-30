<?php

namespace ApiMedia\Templates;

use Closure;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Support\Enums\IconSize;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Js;
use Livewire\Livewire;

use function Filament\Support\generate_icon_html;
use function Livewire\store;

final class TemplateEditor extends Group
{
    private const string BASELINES = 'templateEditorBaselines';

    private const string STATE = 'templateEditor';

    private string|Closure|null $defaultTemplate = null;

    private bool $hasInlineSelector = true;

    public function defaultTemplate(string|Closure|null $key): static
    {
        $this->defaultTemplate = $key;

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->statePath(self::STATE)
            ->columnSpanFull()
            ->schema(fn (): array => $this->editorSchema())
            ->afterStateHydrated(function (): void {
                $this->setBaseline([]);
                $this->rawState(['active' => $this->initialKey()]);
                $this->loadDraft($this->activeKey());
            })
            ->mutateDehydratedStateUsing(fn (array $state): array => $this->submission($state));
    }

    private function submission(array $state): array
    {
        $baseline = $this->baseline();
        $rawDrafts = $this->getRawState()['drafts'] ?? [];
        $drafts = [];
        foreach ($state['drafts'] ?? [] as $slot => $data) {
            if (! isset($baseline[$slot], $rawDrafts[$slot])) {
                continue;
            }

            $key = rawurldecode((string) $slot);
            $stored = $this->storedDraft($key);
            $digest = self::digest($rawDrafts[$slot]);
            $data ??= [];

            if ($stored !== $data && ($digest !== $baseline[$slot] || ($stored === null && $key === $state['active']))) {
                $drafts[$key] = $data;
            }

            if (isset($drafts[$key]) || $stored === $data) {
                $baseline[$slot] = $digest;
            }
        }

        return [
            'active' => $state['active'],
            'drafts' => $drafts,
            'path' => $this->getStatePath(),
            'baseline' => $baseline,
        ];
    }

    public function toEmbeddedHtml(): string
    {
        $this->loadDraft($this->activeKey());

        $state = $this->getRawState();
        $state['drafts'] = array_intersect_key($state['drafts'] ?? [], $this->baseline());
        $this->rawState($state);

        return parent::toEmbeddedHtml();
    }

    /** Place the returned field in another section of the same form, alongside this editor. */
    public function separateSelector(): Select
    {
        $this->hasInlineSelector = false;
        $this->visibleJs('$state?.active');

        return $this->selector($this->getStatePath(isAbsolute: false).'.active')
            // The editor initializes the shared state for both new and existing records.
            ->default(static fn (Select $component): mixed => $component->getRawState());
    }

    private function selector(string $path): Select
    {
        return Select::make($path)
            ->label('Шаблон')
            ->native(false)
            ->allowHtml()
            ->options(fn (): array => $this->selectorOptions())
            ->placeholder('Без шаблона')
            ->live()
            ->afterStateUpdated(fn (mixed $state) => $this->loadDraft($state));
    }

    private function selectorOptions(): array
    {
        [$templates, $unavailable] = $this->editorTemplates();

        $options = array_map(static function (TemplateDefinition $template): string {
            $icon = generate_icon_html($template->icon, size: IconSize::Small);

            return '<span style="display:inline-flex;align-items:center;gap:.5rem">'.$icon?->toHtml().e($template->label).'</span>';
        }, $templates);
        if ($unavailable !== null && ! isset($options[$unavailable])) {
            $options[$unavailable] = e($unavailable);
        }

        return ['' => 'Без шаблона'] + $options;
    }

    private function editorTemplates(): array
    {
        $registry = app(TemplateRegistry::class);
        $templates = $registry->forModel($this->getModel());

        $unavailable = null;
        if (($original = $this->originalKey()) !== null && ! isset($templates[$original])) {
            $unavailable = $original;
            $definition = $registry->all()[$original] ?? null;
            if ($definition !== null) {
                $templates[$original] = $definition;
            }
        }

        return [$templates, $unavailable];
    }

    private function editorSchema(): array
    {
        [$templates, $unavailable] = $this->editorTemplates();
        $fields = $this->hasInlineSelector ? [$this->selector('active')] : [];

        foreach ($templates as $template) {
            $key = $template->key;
            $slot = self::slot($key);

            if ($schema = $template->schema()) {
                $fields[] = Fieldset::make()
                    ->hiddenLabel()
                    ->contained(false)
                    ->columns(1)
                    ->key('template-'.$slot)
                    ->statePath('drafts.'.$slot)
                    ->schema(TemplateDraftSchema::make()
                        ->components($schema)
                        ->active(function () use ($key): bool {
                            if ($this->activeKey() !== $key) {
                                return false;
                            }

                            // A Livewire update of the whole form can submit before the select hook or render.
                            $this->loadDraft($key);

                            return true;
                        }))
                    ->hidden(fn (): bool => $this->activeKey() !== $key && ! isset($this->baseline()[$slot]))
                    ->visibleJs("\$get('active') === ".Js::from($key))
                    ->disabled($key === $unavailable)
                    ->validatedWhenNotDehydrated(false)
                    // A disabled HTML fieldset excludes inactive inputs from native form validation.
                    ->extraAttributes(fn (): array => $this->activeKey() === $key ? ['style' => 'padding-top: 0'] : ['disabled' => true]);
            }

            if ($activeSchema = $template->activeSchema()) {
                $fields[] = Group::make($activeSchema)
                    ->key('active-template-'.$slot)
                    ->columnSpanFull()
                    ->dehydrated(false)
                    ->validatedWhenNotDehydrated(false)
                    ->visible(fn (): bool => $this->activeKey() === $key);
            }
        }

        return $fields;
    }

    private function activeKey(): mixed
    {
        return $this->getRawState()['active'] ?? null;
    }

    private function initialKey(): ?string
    {
        if ($this->getRecord()?->exists) {
            return $this->originalKey();
        }

        $key = $this->evaluate($this->defaultTemplate);

        return $key !== null && isset(app(TemplateRegistry::class)->forModel($this->getModel())[$key]) ? $key : null;
    }

    private function originalKey(): ?string
    {
        return $this->getRecord()?->getRawOriginal(TemplateStorageSchema::ACTIVE_KEY);
    }

    private function loadDraft(mixed $key): void
    {
        if (! is_string($key)) {
            return;
        }

        $slot = self::slot($key);
        $baseline = $this->baseline();
        if (isset($baseline[$slot]) || ! ($draft = $this->draft($key))) {
            return;
        }

        $entered = $draft->getRawState();
        $draft->load($this->storedDraft($key));
        $loaded = $draft->getRawState();
        $baseline[$slot] = self::digest($loaded);
        $this->setBaseline($baseline);
        if (! $draft->isDisabled()) {
            $draft->restoreInput($entered);
        }
    }

    private function baseline(): array
    {
        return store($this->getLivewire())->find(self::BASELINES, $this->getStatePath(), []);
    }

    private function setBaseline(array $baseline): void
    {
        store($this->getLivewire())->push(self::BASELINES, $baseline, $this->getStatePath());
    }

    /** @internal */
    public static function registerLivewireHooks(): void
    {
        // Livewire verifies the snapshot checksum before hydration and applies client property updates afterward.
        Livewire::listen('hydrate', static function ($component, array $memo): void {
            if (isset($memo[self::BASELINES])) {
                store($component)->set(self::BASELINES, $memo[self::BASELINES]);
            }
        });

        Livewire::listen('dehydrate', static function ($component, $context): void {
            if ($baselines = store($component)->get(self::BASELINES)) {
                $context->addMemo(self::BASELINES, $baselines);
            }
        });
    }

    private function draft(string $key): ?TemplateDraftSchema
    {
        $schema = $this->getChildSchema()->getComponent('template-'.self::slot($key), withHidden: true)?->getChildSchema();

        return $schema instanceof TemplateDraftSchema ? $schema : null;
    }

    private function storedDraft(string $key): ?array
    {
        $record = $this->getRecord();

        return $record instanceof TemplateOwner ? app(TemplateStorage::class)->read($record, $key) : null;
    }

    private static function digest(array $state): string
    {
        return hash('sha256', serialize($state));
    }

    private static function slot(string $key): string
    {
        return str_replace('.', '%2E', rawurlencode($key));
    }

    /**
     * Save a validated, dehydrated form together with its template drafts.
     * Without editor state, keep the original template and save only the owner fields.
     *
     * @template TOwner of Model&TemplateOwner
     *
     * @param  TOwner  $owner
     * @param  array<string, mixed>  $data
     * @return TOwner
     */
    public static function save(Model&TemplateOwner $owner, array $data): Model&TemplateOwner
    {
        $editor = Arr::pull($data, self::STATE);
        $activeKey = $editor === null ? $owner->getRawOriginal(TemplateStorageSchema::ACTIVE_KEY) : $editor['active'];
        $saved = app(TemplateStorage::class)->save($owner->fill($data), $activeKey, $editor['drafts'] ?? []);

        if (($component = Livewire::current()) && isset($editor['path'], $editor['baseline'])) {
            store($component)->push(self::BASELINES, $editor['baseline'], $editor['path']);
        }

        if ($owner->exists) {
            $owner->setRawAttributes($saved->getAttributes())->syncChanges()->syncOriginal();
            $owner->wasRecentlyCreated = $saved->wasRecentlyCreated;

            return $owner;
        }

        return $saved;
    }
}
